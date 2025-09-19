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

// Only admins can manage roles
if (!security()->checkPermission('admin_full_access')) {
    http_response_code(403);
    echo json_encode(['error' => 'Access denied']);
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
    // Get specific role if ID is provided
    if (isset($_GET['id'])) {
        $roleId = (int)$_GET['id'];
        $role = getRoleById($roleId);
        
        if (!$role) {
            http_response_code(404);
            echo json_encode(['error' => 'Role not found']);
            return;
        }
        
        // Decode permissions
        $role['permissions_array'] = json_decode($role['permissions'], true) ?? [];
        
        echo json_encode([
            'success' => true,
            'role' => $role
        ]);
        return;
    }
    
    // Get all roles
    $roles = getRoles();
    
    // Get user count for each role
    $db = db();
    foreach ($roles as &$role) {
        $userCount = $db->fetch("SELECT COUNT(*) as count FROM Users WHERE role_id = ? AND is_active = 1", 
                              [$role['role_id']])['count'];
        $role['user_count'] = $userCount;
        $role['permissions_array'] = json_decode($role['permissions'], true) ?? [];
    }
    
    echo json_encode([
        'success' => true,
        'roles' => $roles,
        'total' => count($roles)
    ]);
}

function handlePostRequest() {
    // Get JSON data
    $json = file_get_contents('php://input');
    $data = json_decode($json, true);
    
    if (!$data) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid JSON data']);
        return;
    }
    
    // Validate required fields
    $required = ['role_name', 'hierarchy_level'];
    $errors = [];
    
    foreach ($required as $field) {
        if (empty($data[$field])) {
            $errors[$field] = ucfirst(str_replace('_', ' ', $field)) . ' is required';
        }
    }
    
    // Validate role name format
    if (!empty($data['role_name']) && !preg_match('/^[a-zA-Z\s]+$/', $data['role_name'])) {
        $errors['role_name'] = 'Role name can only contain letters and spaces';
    }
    
    // Validate hierarchy level
    if (!empty($data['hierarchy_level'])) {
        $hierarchyLevel = (int)$data['hierarchy_level'];
        if ($hierarchyLevel < 1 || $hierarchyLevel > 10) {
            $errors['hierarchy_level'] = 'Hierarchy level must be between 1 and 10';
        }
    }
    
    // Check if role name already exists
    $db = db();
    $existingRole = $db->fetch("SELECT role_id FROM Roles WHERE role_name = ?", [$data['role_name']]);
    if ($existingRole) {
        $errors['role_name'] = 'Role name already exists';
    }
    
    // Validate permissions
    if (!empty($data['permissions'])) {
        if (!is_array($data['permissions'])) {
            $errors['permissions'] = 'Permissions must be an array';
        } else {
            // Validate permission format
            $validPermissions = [
                'admin_full_access', 'user_view', 'user_create', 'user_edit', 'user_delete',
                'role_view', 'role_create', 'role_edit', 'role_delete',
                'branch_view', 'branch_create', 'branch_edit', 'branch_delete',
                'menu_view', 'menu_create', 'menu_edit', 'menu_delete',
                'order_view', 'order_create', 'order_edit', 'order_delete',
                'table_view', 'table_create', 'table_edit', 'table_delete',
                'promotion_view', 'promotion_create', 'promotion_edit', 'promotion_delete',
                'report_view', 'report_create', 'report_edit', 'report_delete',
                'notification_view', 'notification_create', 'notification_edit', 'notification_delete',
                'feedback_view', 'feedback_create', 'feedback_edit', 'feedback_delete',
                'service_request_view', 'service_request_create', 'service_request_edit', 'service_request_delete',
                'inventory_view', 'inventory_create', 'inventory_edit', 'inventory_delete',
                'dashboard_view', 'settings_view', 'settings_edit'
            ];
            
            foreach ($data['permissions'] as $permission) {
                if (!in_array($permission, $validPermissions)) {
                    $errors['permissions'] = "Invalid permission: $permission";
                    break;
                }
            }
        }
    }
    
    if (!empty($errors)) {
        http_response_code(422);
        echo json_encode(['error' => 'Validation failed', 'errors' => $errors]);
        return;
    }
    
    try {
        // Create role
        $roleData = [
            'role_name' => trim($data['role_name']),
            'description' => $data['description'] ?? '',
            'hierarchy_level' => (int)$data['hierarchy_level'],
            'permissions' => json_encode($data['permissions'] ?? [])
        ];
        
        $roleId = createRole($roleData);
        
        echo json_encode([
            'success' => true,
            'role_id' => $roleId,
            'message' => 'Role created successfully'
        ]);
        
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode([
            'error' => 'Failed to create role',
            'message' => $e->getMessage()
        ]);
    }
}

function handlePutRequest() {
    // Get JSON data
    $json = file_get_contents('php://input');
    $data = json_decode($json, true);
    
    if (!$data) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid JSON data']);
        return;
    }
    
    if (!isset($data['role_id'])) {
        http_response_code(400);
        echo json_encode(['error' => 'Role ID is required']);
        return;
    }
    
    $roleId = (int)$data['role_id'];
    
    // Get existing role
    $existingRole = getRoleById($roleId);
    if (!$existingRole) {
        http_response_code(404);
        echo json_encode(['error' => 'Role not found']);
        return;
    }
    
    // Cannot modify admin role
    if ($existingRole['role_name'] === 'Admin') {
        http_response_code(403);
        echo json_encode(['error' => 'Cannot modify Admin role']);
        return;
    }
    
    // Validate data
    $errors = [];
    
    // Validate role name format if changing
    if (!empty($data['role_name']) && $data['role_name'] !== $existingRole['role_name']) {
        if (!preg_match('/^[a-zA-Z\s]+$/', $data['role_name'])) {
            $errors['role_name'] = 'Role name can only contain letters and spaces';
        }
        
        // Check if role name already exists
        $db = db();
        $existingRoleName = $db->fetch("SELECT role_id FROM Roles WHERE role_name = ? AND role_id != ?", 
                                       [$data['role_name'], $roleId]);
        if ($existingRoleName) {
            $errors['role_name'] = 'Role name already exists';
        }
    }
    
    // Validate hierarchy level if changing
    if (!empty($data['hierarchy_level'])) {
        $hierarchyLevel = (int)$data['hierarchy_level'];
        if ($hierarchyLevel < 1 || $hierarchyLevel > 10) {
            $errors['hierarchy_level'] = 'Hierarchy level must be between 1 and 10';
        }
    }
    
    // Validate permissions if changing
    if (isset($data['permissions'])) {
        if (!is_array($data['permissions'])) {
            $errors['permissions'] = 'Permissions must be an array';
        } else {
            // Validate permission format
            $validPermissions = [
                'admin_full_access', 'user_view', 'user_create', 'user_edit', 'user_delete',
                'role_view', 'role_create', 'role_edit', 'role_delete',
                'branch_view', 'branch_create', 'branch_edit', 'branch_delete',
                'menu_view', 'menu_create', 'menu_edit', 'menu_delete',
                'order_view', 'order_create', 'order_edit', 'order_delete',
                'table_view', 'table_create', 'table_edit', 'table_delete',
                'promotion_view', 'promotion_create', 'promotion_edit', 'promotion_delete',
                'report_view', 'report_create', 'report_edit', 'report_delete',
                'notification_view', 'notification_create', 'notification_edit', 'notification_delete',
                'feedback_view', 'feedback_create', 'feedback_edit', 'feedback_delete',
                'service_request_view', 'service_request_create', 'service_request_edit', 'service_request_delete',
                'inventory_view', 'inventory_create', 'inventory_edit', 'inventory_delete',
                'dashboard_view', 'settings_view', 'settings_edit'
            ];
            
            foreach ($data['permissions'] as $permission) {
                if (!in_array($permission, $validPermissions)) {
                    $errors['permissions'] = "Invalid permission: $permission";
                    break;
                }
            }
        }
    }
    
    if (!empty($errors)) {
        http_response_code(422);
        echo json_encode(['error' => 'Validation failed', 'errors' => $errors]);
        return;
    }
    
    try {
        // Update role
        $updateData = array_intersect_key($data, [
            'role_name' => '', 'description' => '', 'hierarchy_level' => 0, 'permissions' => []
        ]);
        
        // Ensure permissions is JSON encoded
        if (isset($updateData['permissions'])) {
            $updateData['permissions'] = json_encode($updateData['permissions']);
        }
        
        $affected = updateRole($roleId, $updateData);
        
        if ($affected > 0) {
            echo json_encode([
                'success' => true,
                'message' => 'Role updated successfully'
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
            'error' => 'Failed to update role',
            'message' => $e->getMessage()
        ]);
    }
}

function handleDeleteRequest() {
    $roleId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
    
    if ($roleId === 0) {
        http_response_code(400);
        echo json_encode(['error' => 'Role ID required']);
        return;
    }
    
    // Get existing role
    $existingRole = getRoleById($roleId);
    if (!$existingRole) {
        http_response_code(404);
        echo json_encode(['error' => 'Role not found']);
        return;
    }
    
    // Cannot delete admin role
    if ($existingRole['role_name'] === 'Admin') {
        http_response_code(403);
        echo json_encode(['error' => 'Cannot delete Admin role']);
        return;
    }
    
    // Check if role has users assigned
    $db = db();
    $userCount = $db->fetch("SELECT COUNT(*) as count FROM Users WHERE role_id = ? AND is_active = 1", 
                            [$roleId])['count'];
    
    if ($userCount > 0) {
        http_response_code(409);
        echo json_encode([
            'error' => 'Cannot delete role',
            'message' => "This role has $userCount active user(s) assigned to it. Please reassign users first."
        ]);
        return;
    }
    
    try {
        // Delete role
        $affected = $db->delete('Roles', 'role_id = ?', [$roleId]);
        
        if ($affected > 0) {
            logActivity('ROLE_DELETED', "Deleted role: {$existingRole['role_name']}", [
                'role_id' => $roleId,
                'role_name' => $existingRole['role_name']
            ]);
            
            echo json_encode([
                'success' => true,
                'message' => 'Role deleted successfully'
            ]);
        } else {
            http_response_code(404);
            echo json_encode(['error' => 'Role not found']);
        }
        
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode([
            'error' => 'Failed to delete role',
            'message' => $e->getMessage()
        ]);
    }
}
?>