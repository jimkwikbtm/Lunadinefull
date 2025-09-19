<?php
require_once 'database.php';
require_once 'security.php';

// General utility functions
function getFlashMessage($key) {
    if (isset($_SESSION[$key])) {
        $message = $_SESSION[$key];
        unset($_SESSION[$key]);
        return $message;
    }
    return null;
}

function setFlashMessage($key, $message) {
    $_SESSION[$key] = $message;
}

function redirect($url, $message = null, $type = 'success') {
    if ($message) {
        setFlashMessage('flash_message', $message);
        setFlashMessage('flash_type', $type);
    }
    header("Location: $url");
    exit();
}

function getFlashMessages() {
    $messages = [];
    
    if (isset($_SESSION['flash_message'])) {
        $messages[] = [
            'message' => $_SESSION['flash_message'],
            'type' => $_SESSION['flash_type'] ?? 'success'
        ];
        unset($_SESSION['flash_message']);
        unset($_SESSION['flash_type']);
    }
    
    return $messages;
}

// User management functions
function getUsers($filters = []) {
    $db = db();
    $sql = "SELECT u.*, r.role_name, b.internal_name as branch_name 
            FROM Users u 
            LEFT JOIN Roles r ON u.role_id = r.role_id 
            LEFT JOIN Branches b ON u.branch_id = b.branch_id 
            WHERE 1=1";
    
    $params = [];
    
    if (!empty($filters['role'])) {
        $sql .= " AND r.role_name = ?";
        $params[] = $filters['role'];
    }
    
    if (!empty($filters['branch'])) {
        $sql .= " AND u.branch_id = ?";
        $params[] = $filters['branch'];
    }
    
    if (!empty($filters['search'])) {
        $sql .= " AND (u.username LIKE ? OR u.full_name LIKE ? OR u.email LIKE ?)";
        $search = "%{$filters['search']}%";
        $params = array_merge($params, [$search, $search, $search]);
    }
    
    if (!empty($filters['active'])) {
        $sql .= " AND u.is_active = ?";
        $params[] = $filters['active'];
    }
    
    $sql .= " ORDER BY u.created_at DESC";
    
    return $db->fetchAll($sql, $params);
}

function getUserById($userId) {
    $db = db();
    return $db->fetch("SELECT u.*, r.role_name, r.permissions, b.internal_name as branch_name 
                      FROM Users u 
                      LEFT JOIN Roles r ON u.role_id = r.role_id 
                      LEFT JOIN Branches b ON u.branch_id = b.branch_id 
                      WHERE u.user_id = ?", [$userId]);
}

function createUser($data) {
    $db = db();
    
    // Hash password
    $data['password_hash'] = password_hash($data['password'], PASSWORD_DEFAULT);
    unset($data['password']);
    
    // Set default values
    $data['created_at'] = date('Y-m-d H:i:s');
    $data['is_active'] = $data['is_active'] ?? true;
    
    $userId = $db->insert('Users', $data);
    
    logActivity('USER_CREATED', "Created user: {$data['username']}", [
        'user_id' => $userId,
        'username' => $data['username']
    ]);
    
    return $userId;
}

function updateUser($userId, $data) {
    $db = db();
    
    // Hash password if provided
    if (!empty($data['password'])) {
        $data['password_hash'] = password_hash($data['password'], PASSWORD_DEFAULT);
        unset($data['password']);
    }
    
    $data['updated_at'] = date('Y-m-d H:i:s');
    
    $affected = $db->update('Users', $data, 'user_id = ?', [$userId]);
    
    if ($affected > 0) {
        logActivity('USER_UPDATED', "Updated user ID: $userId", [
            'user_id' => $userId,
            'updated_fields' => array_keys($data)
        ]);
    }
    
    return $affected;
}

function deleteUser($userId) {
    $db = db();
    
    // Get user info before deletion
    $user = getUserById($userId);
    
    // Soft delete by setting is_active = false
    $affected = $db->update('Users', [
        'is_active' => false,
        'updated_at' => date('Y-m-d H:i:s')
    ], 'user_id = ?', [$userId]);
    
    if ($affected > 0) {
        logActivity('USER_DELETED', "Deleted user: {$user['username']}", [
            'user_id' => $userId,
            'username' => $user['username']
        ]);
    }
    
    return $affected;
}

// Role management functions
function getRoles() {
    $db = db();
    return $db->fetchAll("SELECT * FROM Roles ORDER BY hierarchy_level DESC");
}

function getRoleById($roleId) {
    $db = db();
    return $db->fetch("SELECT * FROM Roles WHERE role_id = ?", [$roleId]);
}

function createRole($data) {
    $db = db();
    
    $data['created_at'] = date('Y-m-d H:i:s');
    $data['updated_at'] = date('Y-m-d H:i:s');
    
    $roleId = $db->insert('Roles', $data);
    
    logActivity('ROLE_CREATED', "Created role: {$data['role_name']}", [
        'role_id' => $roleId,
        'role_name' => $data['role_name']
    ]);
    
    return $roleId;
}

function updateRole($roleId, $data) {
    $db = db();
    
    $data['updated_at'] = date('Y-m-d H:i:s');
    
    $affected = $db->update('Roles', $data, 'role_id = ?', [$roleId]);
    
    if ($affected > 0) {
        logActivity('ROLE_UPDATED', "Updated role ID: $roleId", [
            'role_id' => $roleId,
            'updated_fields' => array_keys($data)
        ]);
    }
    
    return $affected;
}

// Branch management functions
function getBranches($filters = []) {
    $db = db();
    $sql = "SELECT b.*, bs.display_name_translation_key, 
                   (SELECT COUNT(*) FROM Users u WHERE u.branch_id = b.branch_id AND u.is_active = 1) as staff_count,
                   (SELECT COUNT(*) FROM Tables t WHERE t.branch_id = b.branch_id AND t.is_active = 1) as table_count
            FROM Branches b 
            LEFT JOIN BranchSettings bs ON b.branch_id = bs.branch_id 
            WHERE 1=1";
    
    $params = [];
    
    if (!empty($filters['active'])) {
        $sql .= " AND b.is_active = ?";
        $params[] = $filters['active'];
    }
    
    if (!empty($filters['search'])) {
        $sql .= " AND (b.internal_name LIKE ? OR b.address LIKE ?)";
        $search = "%{$filters['search']}%";
        $params = array_merge($params, [$search, $search]);
    }
    
    $sql .= " ORDER BY b.created_at DESC";
    
    return $db->fetchAll($sql, $params);
}

function getBranchById($branchId) {
    $db = db();
    return $db->fetch("SELECT b.*, bs.* 
                      FROM Branches b 
                      LEFT JOIN BranchSettings bs ON b.branch_id = bs.branch_id 
                      WHERE b.branch_id = ?", [$branchId]);
}

// Order management functions
function getOrders($filters = []) {
    $db = db();
    $sql = "SELECT o.*, b.internal_name as branch_name, 
                   t.table_identifier, u.full_name as staff_name,
                   (SELECT COUNT(*) FROM OrderItems oi WHERE oi.order_id = o.order_id) as item_count
            FROM Orders o 
            LEFT JOIN Branches b ON o.branch_id = b.branch_id 
            LEFT JOIN Tables t ON o.table_id = t.table_id 
            LEFT JOIN Users u ON o.staff_id = u.user_id 
            WHERE 1=1";
    
    $params = [];
    
    if (!empty($filters['branch_id'])) {
        $sql .= " AND o.branch_id = ?";
        $params[] = $filters['branch_id'];
    }
    
    if (!empty($filters['status'])) {
        $sql .= " AND o.status = ?";
        $params[] = $filters['status'];
    }
    
    if (!empty($filters['order_type'])) {
        $sql .= " AND o.order_type = ?";
        $params[] = $filters['order_type'];
    }
    
    if (!empty($filters['date_from'])) {
        $sql .= " AND o.created_at >= ?";
        $params[] = $filters['date_from'] . ' 00:00:00';
    }
    
    if (!empty($filters['date_to'])) {
        $sql .= " AND o.created_at <= ?";
        $params[] = $filters['date_to'] . ' 23:59:59';
    }
    
    $sql .= " ORDER BY o.created_at DESC";
    
    return $db->fetchAll($sql, $params);
}

function getOrderById($orderId) {
    $db = db();
    return $db->fetch("SELECT o.*, b.internal_name as branch_name, 
                             t.table_identifier, u.full_name as staff_name,
                             p.code as promo_code
                      FROM Orders o 
                      LEFT JOIN Branches b ON o.branch_id = b.branch_id 
                      LEFT JOIN Tables t ON o.table_id = t.table_id 
                      LEFT JOIN Users u ON o.staff_id = u.user_id 
                      LEFT JOIN Promotions p ON o.promo_id = p.promo_id 
                      WHERE o.order_id = ?", [$orderId]);
}

function getOrderItems($orderId) {
    $db = db();
    return $db->fetchAll("SELECT oi.*, mi.name_translation_key, mi.image_url,
                                 bm.price as item_price
                          FROM OrderItems oi 
                          LEFT JOIN BranchMenu bm ON oi.branch_menu_id = bm.branch_menu_id 
                          LEFT JOIN MenuItems_Global mi ON bm.item_id = mi.item_id 
                          WHERE oi.order_id = ?", [$orderId]);
}

function updateOrderStatus($orderId, $status, $staffId = null) {
    $db = db();
    
    $data = [
        'status' => $status,
        'updated_at' => date('Y-m-d H:i:s')
    ];
    
    if ($staffId) {
        $data['staff_id'] = $staffId;
    }
    
    $affected = $db->update('Orders', $data, 'order_id = ?', [$orderId]);
    
    if ($affected > 0) {
        logActivity('ORDER_STATUS_UPDATED', "Updated order $orderId status to $status", [
            'order_id' => $orderId,
            'status' => $status,
            'staff_id' => $staffId
        ]);
    }
    
    return $affected;
}

// Menu management functions
function getMenuCategories($filters = []) {
    $db = db();
    $sql = "SELECT mc.*, 
                   (SELECT COUNT(*) FROM MenuItems_Global mi WHERE mi.category_id = mc.category_id) as item_count
            FROM MenuCategories mc 
            WHERE 1=1";
    
    $params = [];
    
    if (!empty($filters['active'])) {
        $sql .= " AND mc.is_active = ?";
        $params[] = $filters['active'];
    }
    
    if (!empty($filters['parent_id'])) {
        $sql .= " AND mc.parent_category_id = ?";
        $params[] = $filters['parent_id'];
    }
    
    $sql .= " ORDER BY mc.display_order ASC, mc.created_at DESC";
    
    return $db->fetchAll($sql, $params);
}

function getMenuItems($filters = []) {
    $db = db();
    $sql = "SELECT mi.*, mc.name_translation_key as category_name 
            FROM MenuItems_Global mi 
            LEFT JOIN MenuCategories mc ON mi.category_id = mc.category_id 
            WHERE 1=1";
    
    $params = [];
    
    if (!empty($filters['category_id'])) {
        $sql .= " AND mi.category_id = ?";
        $params[] = $filters['category_id'];
    }
    
    if (!empty($filters['active'])) {
        $sql .= " AND mi.is_active = ?";
        $params[] = $filters['active'];
    }
    
    if (!empty($filters['search'])) {
        $sql .= " AND mi.sku LIKE ? OR mi.name_translation_key LIKE ?";
        $search = "%{$filters['search']}%";
        $params = array_merge($params, [$search, $search]);
    }
    
    $sql .= " ORDER BY mi.created_at DESC";
    
    return $db->fetchAll($sql, $params);
}

function getBranchMenu($branchId, $filters = []) {
    $db = db();
    $sql = "SELECT bm.*, mi.name_translation_key, mi.description_translation_key, 
                   mi.image_url, mi.sku, mc.name_translation_key as category_name
            FROM BranchMenu bm 
            LEFT JOIN MenuItems_Global mi ON bm.item_id = mi.item_id 
            LEFT JOIN MenuCategories mc ON mi.category_id = mc.category_id 
            WHERE bm.branch_id = ?";
    
    $params = [$branchId];
    
    if (!empty($filters['available'])) {
        $sql .= " AND bm.is_available = ?";
        $params[] = $filters['available'];
    }
    
    if (!empty($filters['category_id'])) {
        $sql .= " AND mi.category_id = ?";
        $params[] = $filters['category_id'];
    }
    
    $sql .= " ORDER BY mc.display_order ASC, bm.display_order ASC";
    
    return $db->fetchAll($sql, $params);
}

// Table management functions
function getTables($filters = []) {
    $db = db();
    $sql = "SELECT t.*, b.internal_name as branch_name,
                   (SELECT COUNT(*) FROM Orders o WHERE o.table_id = t.table_id 
                    AND o.status NOT IN ('completed', 'cancelled')) as active_orders
            FROM Tables t 
            LEFT JOIN Branches b ON t.branch_id = b.branch_id 
            WHERE 1=1";
    
    $params = [];
    
    if (!empty($filters['branch_id'])) {
        $sql .= " AND t.branch_id = ?";
        $params[] = $filters['branch_id'];
    }
    
    if (!empty($filters['active'])) {
        $sql .= " AND t.is_active = ?";
        $params[] = $filters['active'];
    }
    
    if (!empty($filters['search'])) {
        $sql .= " AND t.table_identifier LIKE ?";
        $search = "%{$filters['search']}%";
        $params[] = $search;
    }
    
    $sql .= " ORDER BY t.created_at DESC";
    
    return $db->fetchAll($sql, $params);
}

function generateTableQRCode($tableId) {
    $table = getTableById($tableId);
    if (!$table) {
        return false;
    }
    
    $qrData = json_encode([
        'table_id' => $tableId,
        'branch_id' => $table['branch_id'],
        'hash' => $table['qr_code_hash']
    ]);
    
    $qrUrl = "https://api.qrserver.com/v1/create-qr-code/?size=150x150&data=" . urlencode($qrData);
    
    return $qrUrl;
}

function getTableById($tableId) {
    $db = db();
    return $db->fetch("SELECT t.*, b.internal_name as branch_name 
                      FROM Tables t 
                      LEFT JOIN Branches b ON t.branch_id = b.branch_id 
                      WHERE t.table_id = ?", [$tableId]);
}

// Analytics functions
function getDashboardStats($branchId = null) {
    $db = db();
    $stats = [];
    
    // Today's stats
    $today = date('Y-m-d');
    $branchFilter = $branchId ? "AND branch_id = $branchId" : "";
    
    // Total orders today
    $stats['orders_today'] = $db->fetch("SELECT COUNT(*) as count FROM Orders 
                                        WHERE DATE(created_at) = ? $branchFilter 
                                        AND status NOT IN ('cancelled')", [$today])['count'];
    
    // Total revenue today
    $stats['revenue_today'] = $db->fetch("SELECT SUM(final_amount) as total FROM Orders 
                                         WHERE DATE(created_at) = ? $branchFilter 
                                         AND status NOT IN ('cancelled')", [$today])['total'] ?? 0;
    
    // Active orders
    $stats['active_orders'] = $db->fetch("SELECT COUNT(*) as count FROM Orders 
                                         WHERE status IN ('pending', 'confirmed', 'preparing') $branchFilter")['count'];
    
    // Total customers served today
    $stats['customers_today'] = $db->fetch("SELECT COUNT(DISTINCT order_uid) as count FROM Orders 
                                          WHERE DATE(created_at) = ? $branchFilter 
                                          AND status NOT IN ('cancelled')", [$today])['count'];
    
    // This week's stats
    $weekStart = date('Y-m-d', strtotime('monday this week'));
    $stats['orders_week'] = $db->fetch("SELECT COUNT(*) as count FROM Orders 
                                       WHERE DATE(created_at) >= ? $branchFilter 
                                       AND status NOT IN ('cancelled')", [$weekStart])['count'];
    
    $stats['revenue_week'] = $db->fetch("SELECT SUM(final_amount) as total FROM Orders 
                                        WHERE DATE(created_at) >= ? $branchFilter 
                                        AND status NOT IN ('cancelled')", [$weekStart])['total'] ?? 0;
    
    // Popular items
    $stats['popular_items'] = $db->fetchAll("SELECT mi.name_translation_key, COUNT(*) as count 
                                            FROM OrderItems oi 
                                            JOIN BranchMenu bm ON oi.branch_menu_id = bm.branch_menu_id 
                                            JOIN MenuItems_Global mi ON bm.item_id = mi.item_id 
                                            JOIN Orders o ON oi.order_id = o.order_id 
                                            WHERE DATE(o.created_at) = ? $branchFilter 
                                            GROUP BY mi.item_id 
                                            ORDER BY count DESC 
                                            LIMIT 5", [$today]);
    
    // Order status distribution
    $stats['order_status'] = $db->fetchAll("SELECT status, COUNT(*) as count 
                                          FROM Orders 
                                          WHERE DATE(created_at) = ? $branchFilter 
                                          GROUP BY status", [$today]);
    
    return $stats;
}

function getSalesReport($startDate, $endDate, $branchId = null) {
    $db = db();
    $branchFilter = $branchId ? "AND branch_id = $branchId" : "";
    
    $sql = "SELECT DATE(created_at) as date, 
                   COUNT(*) as orders, 
                   SUM(final_amount) as revenue, 
                   AVG(final_amount) as avg_order_value
            FROM Orders 
            WHERE DATE(created_at) BETWEEN ? AND ? 
            AND status NOT IN ('cancelled') $branchFilter
            GROUP BY DATE(created_at)
            ORDER BY date ASC";
    
    return $db->fetchAll($sql, [$startDate, $endDate]);
}

// Notification functions
function sendPushNotification($userId, $title, $message, $data = []) {
    // This would integrate with Firebase Cloud Messaging
    // For now, we'll just log the notification
    logActivity('NOTIFICATION_SENT', "Push notification sent to user $userId", [
        'user_id' => $userId,
        'title' => $title,
        'message' => $message,
        'data' => $data
    ]);
    
    // Store notification in database
    $db = db();
    return $db->insert('Notifications', [
        'user_id' => $userId,
        'title' => $title,
        'message' => $message,
        'data' => json_encode($data),
        'created_at' => date('Y-m-d H:i:s'),
        'is_read' => false
    ]);
}

// Export functions
function exportToCSV($data, $filename) {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename=' . $filename);
    
    $output = fopen('php://output', 'w');
    
    if (!empty($data)) {
        fputcsv($output, array_keys($data[0]));
        foreach ($data as $row) {
            fputcsv($output, $row);
        }
    }
    
    fclose($output);
    exit();
}

function exportToJSON($data, $filename) {
    header('Content-Type: application/json');
    header('Content-Disposition: attachment; filename=' . $filename);
    
    echo json_encode($data, JSON_PRETTY_PRINT);
    exit();
}

// Format functions
function formatCurrency($amount, $currency = 'BDT') {
    return number_format($amount, 2) . ' ' . $currency;
}

function formatDateTime($datetime) {
    return date('M j, Y g:i A', strtotime($datetime));
}

function formatTimeAgo($datetime) {
    $timestamp = strtotime($datetime);
    $now = time();
    $diff = $now - $timestamp;
    
    if ($diff < 60) {
        return 'just now';
    } elseif ($diff < 3600) {
        return floor($diff / 60) . ' minutes ago';
    } elseif ($diff < 86400) {
        return floor($diff / 3600) . ' hours ago';
    } elseif ($diff < 604800) {
        return floor($diff / 86400) . ' days ago';
    } else {
        return formatDateTime($datetime);
    }
}

function getStatusBadge($status, $type = 'order') {
    $badges = [
        'order' => [
            'pending' => 'warning',
            'confirmed' => 'info',
            'preparing' => 'primary',
            'ready' => 'success',
            'completed' => 'success',
            'cancelled' => 'danger'
        ],
        'user' => [
            'active' => 'success',
            'inactive' => 'danger'
        ],
        'table' => [
            'available' => 'success',
            'occupied' => 'danger',
            'reserved' => 'warning'
        ]
    ];
    
    $badgeType = $badges[$type][$status] ?? 'secondary';
    
    return '<span class="badge badge-' . $badgeType . '">' . ucfirst($status) . '</span>';
}
?>