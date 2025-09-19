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
    if (!security()->checkPermission('table_view') && !security()->checkPermission('admin_full_access')) {
        http_response_code(403);
        echo json_encode(['error' => 'Access denied']);
        return;
    }
    
    // Get specific table if ID is provided
    if (isset($_GET['id'])) {
        $tableId = (int)$_GET['id'];
        $table = getTableById($tableId);
        
        if (!$table) {
            http_response_code(404);
            echo json_encode(['error' => 'Table not found']);
            return;
        }
        
        // Check branch access
        if (!security()->checkBranchAccess($table['branch_id'])) {
            http_response_code(403);
            echo json_encode(['error' => 'Access denied']);
            return;
        }
        
        // Generate QR code URL
        $table['qr_code_url'] = generateTableQRCode($tableId);
        
        echo json_encode([
            'success' => true,
            'table' => $table
        ]);
        return;
    }
    
    // Get filter parameters
    $filters = [
        'branch_id' => $currentUser['branch_id'],
        'active' => $_GET['active'] ?? '',
        'search' => $_GET['search'] ?? ''
    ];
    
    // Get tables list
    $tables = getTables($filters);
    
    // Format table data
    foreach ($tables as &$table) {
        $table['qr_code_url'] = generateTableQRCode($table['table_id']);
        $table['created_at_formatted'] = formatDateTime($table['created_at']);
    }
    
    echo json_encode([
        'success' => true,
        'tables' => $tables,
        'total' => count($tables)
    ]);
}

function handlePostRequest() {
    global $currentUser;
    
    // Check permissions
    if (!security()->checkPermission('table_create') && !security()->checkPermission('admin_full_access')) {
        http_response_code(403);
        echo json_encode(['error' => 'Access denied']);
        return;
    }
    
    // Get form data
    $data = $_POST;
    
    // Validate required fields
    $required = ['branch_id', 'table_identifier', 'capacity'];
    $errors = [];
    
    foreach ($required as $field) {
        if (empty($data[$field])) {
            $errors[$field] = ucfirst(str_replace('_', ' ', $field)) . ' is required';
        }
    }
    
    // Check branch access
    if (!security()->checkBranchAccess($data['branch_id'])) {
        $errors['branch_id'] = 'You cannot create tables for this branch';
    }
    
    // Validate table identifier format
    if (!empty($data['table_identifier'])) {
        if (!preg_match('/^[a-zA-Z0-9\\s-]+$/', $data['table_identifier'])) {
            $errors['table_identifier'] = 'Table identifier can only contain letters, numbers, spaces, and hyphens';
        }
        
        // Check if table identifier already exists in the same branch
        $db = db();
        $existingTable = $db->fetch("SELECT table_id FROM Tables WHERE table_identifier = ? AND branch_id = ?", 
                                      [$data['table_identifier'], $data['branch_id']]);
        if ($existingTable) {
            $errors['table_identifier'] = 'Table identifier already exists in this branch';
        }
    }
    
    // Validate capacity
    if (!empty($data['capacity'])) {
        $capacity = (int)$data['capacity'];
        if ($capacity < 1 || $capacity > 20) {
            $errors['capacity'] = 'Capacity must be between 1 and 20';
        }
    }
    
    // Validate table type
    $validTableTypes = ['table', 'booth', 'bar'];
    if (!empty($data['table_type']) && !in_array($data['table_type'], $validTableTypes)) {
        $errors['table_type'] = 'Invalid table type';
    }
    
    if (!empty($errors)) {
        http_response_code(422);
        echo json_encode(['error' => 'Validation failed', 'errors' => $errors]);
        return;
    }
    
    try {
        $db = db();
        
        // Generate unique QR code hash
        $qrHash = generateQRHash();
        
        // Create table
        $tableData = [
            'branch_id' => $data['branch_id'],
            'table_identifier' => trim($data['table_identifier']),
            'qr_code_hash' => $qrHash,
            'capacity' => (int)$data['capacity'],
            'table_type' => $data['table_type'] ?? 'table',
            'location_description' => $data['location_description'] ?? '',
            'is_active' => $data['is_active'] ?? true,
            'created_by' => $currentUser['user_id'],
            'updated_by' => $currentUser['user_id']
        ];
        
        $tableId = $db->insert('Tables', $tableData);
        
        logActivity('TABLE_CREATED', "Created table: {$data['table_identifier']}", [
            'table_id' => $tableId,
            'table_identifier' => $data['table_identifier'],
            'branch_id' => $data['branch_id'],
            'capacity' => $data['capacity']
        ]);
        
        echo json_encode([
            'success' => true,
            'table_id' => $tableId,
            'qr_code_url' => generateTableQRCode($tableId),
            'message' => 'Table created successfully'
        ]);
        
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode([
            'error' => 'Failed to create table',
            'message' => $e->getMessage()
        ]);
    }
}

function handlePutRequest() {
    global $currentUser;
    
    // Check permissions
    if (!security()->checkPermission('table_edit') && !security()->checkPermission('admin_full_access')) {
        http_response_code(403);
        echo json_encode(['error' => 'Access denied']);
        return;
    }
    
    // Get form data
    $data = $_POST;
    
    if (!isset($data['table_id'])) {
        http_response_code(400);
        echo json_encode(['error' => 'Table ID is required']);
        return;
    }
    
    $tableId = (int)$data['table_id'];
    
    // Get existing table
    $existingTable = getTableById($tableId);
    if (!$existingTable) {
        http_response_code(404);
        echo json_encode(['error' => 'Table not found']);
        return;
    }
    
    // Check branch access
    if (!security()->checkBranchAccess($existingTable['branch_id'])) {
        http_response_code(403);
        echo json_encode(['error' => 'Access denied']);
        return;
    }
    
    // Validate data
    $errors = [];
    
    // Validate table identifier format if changing
    if (!empty($data['table_identifier']) && $data['table_identifier'] !== $existingTable['table_identifier']) {
        if (!preg_match('/^[a-zA-Z0-9\\s-]+$/', $data['table_identifier'])) {
            $errors['table_identifier'] = 'Table identifier can only contain letters, numbers, spaces, and hyphens';
        }
        
        // Check if table identifier already exists in the same branch
        $db = db();
        $existingTableId = $db->fetch("SELECT table_id FROM Tables WHERE table_identifier = ? AND branch_id = ? AND table_id != ?", 
                                          [$data['table_identifier'], $existingTable['branch_id'], $tableId]);
        if ($existingTableId) {
            $errors['table_identifier'] = 'Table identifier already exists in this branch';
        }
    }
    
    // Validate capacity if changing
    if (!empty($data['capacity'])) {
        $capacity = (int)$data['capacity'];
        if ($capacity < 1 || $capacity > 20) {
            $errors['capacity'] = 'Capacity must be between 1 and 20';
        }
    }
    
    // Validate table type if changing
    if (!empty($data['table_type'])) {
        $validTableTypes = ['table', 'booth', 'bar'];
        if (!in_array($data['table_type'], $validTableTypes)) {
            $errors['table_type'] = 'Invalid table type';
        }
    }
    
    if (!empty($errors)) {
        http_response_code(422);
        echo json_encode(['error' => 'Validation failed', 'errors' => $errors]);
        return;
    }
    
    try {
        // Update table
        $updateData = array_intersect_key($data, [
            'table_identifier' => '', 'capacity' => 0, 'table_type' => '', 
            'location_description' => '', 'is_active' => true
        ]);
        
        // Trim table identifier
        if (isset($updateData['table_identifier'])) {
            $updateData['table_identifier'] = trim($updateData['table_identifier']);
        }
        
        $updateData['updated_by'] = $currentUser['user_id'];
        $updateData['updated_at'] = date('Y-m-d H:i:s');
        
        $affected = $db->update('Tables', $updateData, 'table_id = ?', [$tableId]);
        
        if ($affected > 0) {
            logActivity('TABLE_UPDATED', "Updated table: {$existingTable['table_identifier']}", [
                'table_id' => $tableId,
                'updated_fields' => array_keys($updateData)
            ]);
            
            echo json_encode([
                'success' => true,
                'message' => 'Table updated successfully'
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
            'error' => 'Failed to update table',
            'message' => $e->getMessage()
        ]);
    }
}

function handleDeleteRequest() {
    global $currentUser;
    
    // Check permissions
    if (!security()->checkPermission('table_delete') && !security()->checkPermission('admin_full_access')) {
        http_response_code(403);
        echo json_encode(['error' => 'Access denied']);
        return;
    }
    
    $tableId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
    
    if ($tableId === 0) {
        http_response_code(400);
        echo json_encode(['error' => 'Table ID required']);
        return;
    }
    
    // Get existing table
    $existingTable = getTableById($tableId);
    if (!$existingTable) {
        http_response_code(404);
        echo json_encode(['error' => 'Table not found']);
        return;
    }
    
    // Check branch access
    if (!security()->checkBranchAccess($existingTable['branch_id'])) {
        http_response_code(403);
        echo json_encode(['error' => 'Access denied']);
        return;
    }
    
    // Check if table has active orders
    $db = db();
    $activeOrders = $db->fetch("SELECT COUNT(*) as count FROM Orders 
                                  WHERE table_id = ? AND status IN ('pending', 'confirmed', 'preparing')", 
                                  [$tableId])['count'];
    
    if ($activeOrders > 0) {
        http_response_code(409);
        echo json_encode([
            'error' => 'Cannot delete table',
            'message' => "This table has $activeOrders active order(s). Please complete or cancel the orders first."
        ]);
        return;
    }
    
    try {
        // Soft delete table (deactivate)
        $affected = $db->update('Tables', [
            'is_active' => false,
            'updated_by' => $currentUser['user_id'],
            'updated_at' => date('Y-m-d H:i:s')
        ], 'table_id = ?', [$tableId]);
        
        if ($affected > 0) {
            logActivity('TABLE_DELETED', "Deleted table: {$existingTable['table_identifier']}", [
                'table_id' => $tableId,
                'table_identifier' => $existingTable['table_identifier'],
                'branch_id' => $existingTable['branch_id']
            ]);
            
            echo json_encode([
                'success' => true,
                'message' => 'Table deleted successfully'
            ]);
        } else {
            http_response_code(404);
            echo json_encode(['error' => 'Table not found']);
        }
        
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode([
            'error' => 'Failed to delete table',
            'message' => $e->getMessage()
        ]);
    }
}

function generateQRHash() {
    return bin2hex(random_bytes(16));
}

function generateTableQRCode($tableId) {
    // Get table data
    $table = getTableById($tableId);
    if (!$table) {
        return '';
    }
    
    // Create QR code data
    $qrData = [
        'table_id' => $tableId,
        'branch_id' => $table['branch_id'],
        'hash' => $table['qr_code_hash'],
        'identifier' => $table['table_identifier'],
        'timestamp' => time()
    ];
    
    // Use the specified QR code API
    return "https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=" . urlencode(json_encode($qrData));
}
?>