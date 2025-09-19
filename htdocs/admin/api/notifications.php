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

// Check permissions
if (!security()->checkPermission('notification_view') && !security()->checkPermission('admin_full_access')) {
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
    global $currentUser;
    
    $db = db();
    $branchId = $currentUser['branch_id'];
    
    // Get query parameters
    $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 20;
    $offset = isset($_GET['offset']) ? (int)$_GET['offset'] : 0;
    $unreadOnly = isset($_GET['unread_only']) && $_GET['unread_only'] === 'true';
    
    // Build query
    $sql = "SELECT n.*, u.full_name as user_name 
            FROM Notifications n 
            LEFT JOIN Users u ON n.user_id = u.user_id 
            WHERE n.user_id = ?";
    
    $params = [$currentUser['user_id']];
    
    if ($unreadOnly) {
        $sql .= " AND n.is_read = 0";
    }
    
    $sql .= " ORDER BY n.created_at DESC LIMIT ? OFFSET ?";
    $params[] = $limit;
    $params[] = $offset;
    
    $notifications = $db->fetchAll($sql, $params);
    
    // Get unread count
    $unreadCount = $db->fetch("SELECT COUNT(*) as count FROM Notifications 
                                WHERE user_id = ? AND is_read = 0", 
                                [$currentUser['user_id']])['count'];
    
    // Format notifications
    foreach ($notifications as &$notification) {
        $notification['created_at_formatted'] = formatDateTime($notification['created_at']);
        $notification['time_ago'] = formatTimeAgo($notification['created_at']);
        $notification['data'] = json_decode($notification['data'], true);
    }
    
    echo json_encode([
        'success' => true,
        'notifications' => $notifications,
        'unread_count' => $unreadCount,
        'total' => count($notifications)
    ]);
}

function handlePostRequest() {
    global $currentUser;
    
    // Get JSON data
    $json = file_get_contents('php://input');
    $data = json_decode($json, true);
    
    if (!$data) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid JSON data']);
        return;
    }
    
    $action = $data['action'] ?? '';
    
    switch ($action) {
        case 'mark_read':
            markNotificationsRead($data);
            break;
        case 'mark_all_read':
            markAllNotificationsRead();
            break;
        case 'create':
            createNotification($data);
            break;
        default:
            http_response_code(400);
            echo json_encode(['error' => 'Invalid action']);
            break;
    }
}

function handlePutRequest() {
    global $currentUser;
    
    // Get JSON data
    $json = file_get_contents('php://input');
    $data = json_decode($json, true);
    
    if (!$data || !isset($data['notification_id'])) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid request data']);
        return;
    }
    
    $notificationId = (int)$data['notification_id'];
    
    // Update notification
    $db = db();
    $affected = $db->update('Notifications', [
        'is_read' => $data['is_read'] ?? true,
        'updated_at' => date('Y-m-d H:i:s')
    ], 'notification_id = ? AND user_id = ?', [$notificationId, $currentUser['user_id']]);
    
    if ($affected > 0) {
        logActivity('NOTIFICATION_UPDATED', "Updated notification ID: $notificationId");
        echo json_encode(['success' => true]);
    } else {
        http_response_code(404);
        echo json_encode(['error' => 'Notification not found']);
    }
}

function handleDeleteRequest() {
    global $currentUser;
    
    $notificationId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
    
    if ($notificationId === 0) {
        http_response_code(400);
        echo json_encode(['error' => 'Notification ID required']);
        return;
    }
    
    // Delete notification
    $db = db();
    $affected = $db->delete('Notifications', 'notification_id = ? AND user_id = ?', 
                            [$notificationId, $currentUser['user_id']]);
    
    if ($affected > 0) {
        logActivity('NOTIFICATION_DELETED', "Deleted notification ID: $notificationId");
        echo json_encode(['success' => true]);
    } else {
        http_response_code(404);
        echo json_encode(['error' => 'Notification not found']);
    }
}

function markNotificationsRead($data) {
    global $currentUser;
    
    if (!isset($data['notification_id'])) {
        http_response_code(400);
        echo json_encode(['error' => 'Notification ID required']);
        return;
    }
    
    $notificationId = (int)$data['notification_id'];
    $db = db();
    
    $affected = $db->update('Notifications', [
        'is_read' => true,
        'updated_at' => date('Y-m-d H:i:s')
    ], 'notification_id = ? AND user_id = ?', [$notificationId, $currentUser['user_id']]);
    
    if ($affected > 0) {
        logActivity('NOTIFICATION_READ', "Marked notification as read: $notificationId");
        echo json_encode(['success' => true]);
    } else {
        http_response_code(404);
        echo json_encode(['error' => 'Notification not found']);
    }
}

function markAllNotificationsRead() {
    global $currentUser;
    
    $db = db();
    $affected = $db->update('Notifications', [
        'is_read' => true,
        'updated_at' => date('Y-m-d H:i:s')
    ], 'user_id = ? AND is_read = 0', [$currentUser['user_id']]);
    
    logActivity('NOTIFICATIONS_MARKED_ALL_READ', "Marked all notifications as read");
    echo json_encode(['success' => true, 'affected' => $affected]);
}

function createNotification($data) {
    global $currentUser;
    
    // Only admins can create notifications
    if (!security()->checkPermission('admin_full_access')) {
        http_response_code(403);
        echo json_encode(['error' => 'Access denied']);
        return;
    }
    
    // Validate required fields
    $required = ['user_id', 'title', 'message'];
    foreach ($required as $field) {
        if (empty($data[$field])) {
            http_response_code(400);
            echo json_encode(['error' => "$field is required"]);
            return;
        }
    }
    
    $db = db();
    
    $notificationData = [
        'user_id' => (int)$data['user_id'],
        'title' => sanitize($data['title']),
        'message' => sanitize($data['message']),
        'data' => json_encode($data['data'] ?? []),
        'created_at' => date('Y-m-d H:i:s'),
        'is_read' => false
    ];
    
    $notificationId = $db->insert('Notifications', $notificationData);
    
    logActivity('NOTIFICATION_CREATED', "Created notification for user {$data['user_id']}: {$data['title']}", [
        'notification_id' => $notificationId,
        'user_id' => $data['user_id'],
        'title' => $data['title']
    ]);
    
    echo json_encode([
        'success' => true,
        'notification_id' => $notificationId
    ]);
}
?>