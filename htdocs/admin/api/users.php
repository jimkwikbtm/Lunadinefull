<?php
require_once '../includes/security.php';
require_once '../includes/functions.php';

// Set content type
header('Content-Type: application/json');

// Check authentication
try {
    $currentUser = security()->checkAuthentication();
} catch (Exception $e) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

// Handle different request methods
$method = $_SERVER['REQUEST_METHOD'];

try {
    switch ($method) {
        case 'GET':
            handleGetRequest();
            break;
        case 'POST':
            handlePostRequest();
            break;
        case 'PUT':
            handlePutRequest();
            break;
        case 'DELETE':
            handleDeleteRequest();
            break;
        default:
            http_response_code(405);
            echo json_encode(['error' => 'Method not allowed']);
            break;
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'error' => 'Server error',
        'message' => $e->getMessage()
    ]);
}

function handleGetRequest() {
    global $currentUser;
    
    // Check permissions
    if (!security()->checkPermission('user_view') && !security()->checkPermission('admin_full_access')) {
        http_response_code(403);
        echo json_encode(['error' => 'Access denied']);
        return;
    }
    
    // Handle export requests
    if (isset($_GET['export'])) {
        handleExportRequest();
        return;
    }
    
    // Get filter parameters
    $filters = [
        'role' => $_GET['role'] ?? '',
        'branch' => $_GET['branch'] ?? '',
        'search' => $_GET['search'] ?? '',
        'active' => $_GET['active'] ?? ''
    ];
    
    // Get specific user if ID is provided
    if (isset($_GET['id'])) {
        $userId = (int)$_GET['id'];
        $user = getUserById($userId);
        
        if (!$user) {
            http_response_code(404);
            echo json_encode(['error' => 'User not found']);
            return;
        }
        
        // Check branch access
        if (!security()->checkBranchAccess($user['branch_id'])) {
            http_response_code(403);
            echo json_encode(['error' => 'Access denied']);
            return;
        }
        
        echo json_encode([
            'success' => true,
            'user' => $user
        ]);
        return;
    }
    
    // Get users list
    $users = getUsers($filters);
    
    // Format user data
    foreach ($users as &$user) {
        $user['last_login_formatted'] = $user['last_login'] ? formatDateTime($user['last_login']) : 'Never';
        $user['last_login_ago'] = $user['last_login'] ? formatTimeAgo($user['last_login']) : 'Never';
        $user['created_at_formatted'] = formatDateTime($user['created_at']);
    }
    
    echo json_encode([
        'success' => true,
        'users' => $users,
        'total' => count($users)
    ]);
}

function handlePostRequest() {
    global $currentUser;
    
    // Check permissions
    if (!security()->checkPermission('user_create') && !security()->checkPermission('admin_full_access')) {
        http_response_code(403);
        echo json_encode(['error' => 'Access denied']);
        return;
    }
    
    // Get JSON data
    $json = file_get_contents('php://input');
    $data = json_decode($json, true);
    
    if (!$data) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid JSON data']);
        return;
    }
    
    // Validate required fields
    $required = ['full_name', 'username', 'password', 'email', 'role_id'];
    $errors = [];
    
    foreach ($required as $field) {
        if (empty($data[$field])) {
            $errors[$field] = ucfirst(str_replace('_', ' ', $field)) . ' is required';
        }
    }
    
    // Validate email format
    if (!empty($data['email']) && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Please enter a valid email address';
    }
    
    // Validate password strength
    if (!empty($data['password']) && strlen($data['password']) < 6) {
        $errors['password'] = 'Password must be at least 6 characters long';
    }
    
    // Check if username already exists
    $db = db();
    $existingUser = $db->fetch("SELECT user_id FROM Users WHERE username = ?", [$data['username']]);
    if ($existingUser) {
        $errors['username'] = 'Username already exists';
    }
    
    // Check if email already exists
    if (!empty($data['email'])) {
        $existingEmail = $db->fetch("SELECT user_id FROM Users WHERE email = ?", [$data['email']]);
        if ($existingEmail) {
            $errors['email'] = 'Email already exists';
        }
    }
    
    // Check role access
    $role = getRoleById($data['role_id']);
    if (!$role) {
        $errors['role_id'] = 'Invalid role selected';
    } elseif (!security()->checkRoleAccess($role['role_name'])) {
        $errors['role_id'] = 'You cannot assign this role';
    }
    
    // Check branch access
    if (!empty($data['branch_id'])) {
        if (!security()->checkBranchAccess($data['branch_id'])) {
            $errors['branch_id'] = 'You cannot assign this branch';
        }
    }
    
    if (!empty($errors)) {
        http_response_code(422);
        echo json_encode(['error' => 'Validation failed', 'errors' => $errors]);
        return;
    }
    
    try {
        // Create user
        $userId = createUser($data);
        
        echo json_encode([
            'success' => true,
            'user_id' => $userId,
            'message' => 'User created successfully'
        ]);
        
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode([
            'error' => 'Failed to create user',
            'message' => $e->getMessage()
        ]);
    }
}

function handlePutRequest() {
    global $currentUser;
    
    // Check permissions
    if (!security()->checkPermission('user_edit') && !security()->checkPermission('admin_full_access')) {
        http_response_code(403);
        echo json_encode(['error' => 'Access denied']);
        return;
    }
    
    // Get JSON data
    $json = file_get_contents('php://input');
    $data = json_decode($json, true);
    
    if (!$data) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid JSON data']);
        return;
    }
    
    if (!isset($data['user_id'])) {
        http_response_code(400);
        echo json_encode(['error' => 'User ID is required']);
        return;
    }
    
    $userId = (int)$data['user_id'];
    
    // Get existing user
    $existingUser = getUserById($userId);
    if (!$existingUser) {
        http_response_code(404);
        echo json_encode(['error' => 'User not found']);
        return;
    }
    
    // Check branch access
    if (!security()->checkBranchAccess($existingUser['branch_id'])) {
        http_response_code(403);
        echo json_encode(['error' => 'Access denied']);
        return;
    }
    
    // Users cannot edit themselves unless they're admin
    if ($userId === $currentUser['user_id'] && !security()->checkPermission('admin_full_access')) {
        http_response_code(403);
        echo json_encode(['error' => 'You cannot edit your own account']);
        return;
    }
    
    // Validate data
    $errors = [];
    
    // Validate email format if provided
    if (!empty($data['email']) && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Please enter a valid email address';
    }
    
    // Check if username already exists (excluding current user)
    if (!empty($data['username']) && $data['username'] !== $existingUser['username']) {
        $db = db();
        $existingUsername = $db->fetch("SELECT user_id FROM Users WHERE username = ? AND user_id != ?", 
                                    [$data['username'], $userId]);
        if ($existingUsername) {
            $errors['username'] = 'Username already exists';
        }
    }
    
    // Check if email already exists (excluding current user)
    if (!empty($data['email']) && $data['email'] !== $existingUser['email']) {
        $db = db();
        $existingEmail = $db->fetch("SELECT user_id FROM Users WHERE email = ? AND user_id != ?", 
                                    [$data['email'], $userId]);
        if ($existingEmail) {
            $errors['email'] = 'Email already exists';
        }
    }
    
    // Validate password strength if provided
    if (!empty($data['password']) && strlen($data['password']) < 6) {
        $errors['password'] = 'Password must be at least 6 characters long';
    }
    
    // Check role access if changing role
    if (!empty($data['role_id']) && $data['role_id'] != $existingUser['role_id']) {
        $role = getRoleById($data['role_id']);
        if (!$role) {
            $errors['role_id'] = 'Invalid role selected';
        } elseif (!security()->checkRoleAccess($role['role_name'])) {
            $errors['role_id'] = 'You cannot assign this role';
        }
    }
    
    // Check branch access if changing branch
    if (!empty($data['branch_id']) && $data['branch_id'] != $existingUser['branch_id']) {
        if (!security()->checkBranchAccess($data['branch_id'])) {
            $errors['branch_id'] = 'You cannot assign this branch';
        }
    }
    
    if (!empty($errors)) {
        http_response_code(422);
        echo json_encode(['error' => 'Validation failed', 'errors' => $errors]);
        return;
    }
    
    try {
        // Update user
        $updateData = array_intersect_key($data, [
            'full_name' => '', 'username' => '', 'email' => '', 'password' => '',
            'role_id' => 0, 'branch_id' => null, 'is_active' => true
        ]);
        
        $affected = updateUser($userId, $updateData);
        
        if ($affected > 0) {
            echo json_encode([
                'success' => true,
                'message' => 'User updated successfully'
            ]);
        } else {
            echo json_encode([
                'success' => true,
                'message' => 'No changes made'
            ]);
        }
        
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode([
            'error' => 'Failed to update user',
            'message' => $e->getMessage()
        ]);
    }
}

function handleDeleteRequest() {
    global $currentUser;
    
    // Check permissions
    if (!security()->checkPermission('user_delete') && !security()->checkPermission('admin_full_access')) {
        http_response_code(403);
        echo json_encode(['error' => 'Access denied']);
        return;
    }
    
    $userId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
    
    if ($userId === 0) {
        http_response_code(400);
        echo json_encode(['error' => 'User ID required']);
        return;
    }
    
    // Users cannot delete themselves
    if ($userId === $currentUser['user_id']) {
        http_response_code(403);
        echo json_encode(['error' => 'You cannot delete your own account']);
        return;
    }
    
    // Get existing user
    $existingUser = getUserById($userId);
    if (!$existingUser) {
        http_response_code(404);
        echo json_encode(['error' => 'User not found']);
        return;
    }
    
    // Check branch access
    if (!security()->checkBranchAccess($existingUser['branch_id'])) {
        http_response_code(403);
        echo json_encode(['error' => 'Access denied']);
        return;
    }
    
    try {
        // Soft delete user (deactivate)
        $affected = deleteUser($userId);
        
        if ($affected > 0) {
            echo json_encode([
                'success' => true,
                'message' => 'User deleted successfully'
            ]);
        } else {
            http_response_code(404);
            echo json_encode(['error' => 'User not found']);
        }
        
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode([
            'error' => 'Failed to delete user',
            'message' => $e->getMessage()
        ]);
    }
}

function handleExportRequest() {
    global $currentUser;
    
    // Check permissions
    if (!security()->checkPermission('user_view') && !security()->checkPermission('admin_full_access')) {
        http_response_code(403);
        echo json_encode(['error' => 'Access denied']);
        return;
    }
    
    $format = $_GET['export'];
    
    // Get filter parameters
    $filters = [
        'role' => $_GET['role'] ?? '',
        'branch' => $_GET['branch'] ?? '',
        'search' => $_GET['search'] ?? '',
        'active' => $_GET['active'] ?? ''
    ];
    
    $users = getUsers($filters);
    
    if ($format === 'csv') {
        exportToCSV($users, 'users_' . date('Y-m-d') . '.csv');
    } elseif ($format === 'json') {
        exportToJSON($users, 'users_' . date('Y-m-d') . '.json');
    } else {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid export format']);
    }
}
?>