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
if (!security()->checkPermission('dashboard_view') && !security()->checkPermission('admin_full_access')) {
    http_response_code(403);
    echo json_encode(['error' => 'Access denied']);
    exit();
}

// Get branch filter
$branchId = $currentUser['branch_id'];
if (security()->checkPermission('admin_full_access') && isset($_GET['branch_id'])) {
    $branchId = (int)$_GET['branch_id'];
}

try {
    // Get dashboard statistics
    $stats = getDashboardStats($branchId);
    
    // Get additional statistics
    $db = db();
    
    // Today's statistics
    $today = date('Y-m-d');
    $branchFilter = $branchId ? "AND branch_id = $branchId" : "";
    
    // Average order value today
    $avgOrderValue = $db->fetch("SELECT AVG(final_amount) as avg FROM Orders 
                                  WHERE DATE(created_at) = ? $branchFilter 
                                  AND status NOT IN ('cancelled')", [$today]);
    $stats['avg_order_value'] = $avgOrderValue['avg'] ?? 0;
    
    // Peak hours today
    $peakHours = $db->fetchAll("SELECT strftime('%H', created_at) as hour, COUNT(*) as orders 
                                 FROM Orders 
                                 WHERE DATE(created_at) = ? $branchFilter 
                                 AND status NOT IN ('cancelled') 
                                 GROUP BY hour 
                                 ORDER BY orders DESC 
                                 LIMIT 3", [$today]);
    $stats['peak_hours'] = $peakHours;
    
    // Top selling items today
    $topItems = $db->fetchAll("SELECT mi.name_translation_key, COUNT(oi.order_item_id) as count 
                                FROM OrderItems oi 
                                JOIN BranchMenu bm ON oi.branch_menu_id = bm.branch_menu_id 
                                JOIN MenuItems_Global mi ON bm.item_id = mi.item_id 
                                JOIN Orders o ON oi.order_id = o.order_id 
                                WHERE DATE(o.created_at) = ? $branchFilter 
                                AND o.status NOT IN ('cancelled') 
                                GROUP BY mi.item_id 
                                ORDER BY count DESC 
                                LIMIT 5", [$today]);
    $stats['top_items'] = $topItems;
    
    // Revenue by order type today
    $revenueByType = $db->fetchAll("SELECT order_type, SUM(final_amount) as revenue, COUNT(*) as orders 
                                    FROM Orders 
                                    WHERE DATE(created_at) = ? $branchFilter 
                                    AND status NOT IN ('cancelled') 
                                    GROUP BY order_type", [$today]);
    $stats['revenue_by_type'] = $revenueByType;
    
    // Week comparison
    $thisWeekStart = date('Y-m-d', strtotime('monday this week'));
    $lastWeekStart = date('Y-m-d', strtotime('monday last week'));
    $lastWeekEnd = date('Y-m-d', strtotime('sunday last week'));
    
    $thisWeekRevenue = $db->fetch("SELECT SUM(final_amount) as total FROM Orders 
                                    WHERE DATE(created_at) >= ? $branchFilter 
                                    AND status NOT IN ('cancelled')", [$thisWeekStart])['total'] ?? 0;
    
    $lastWeekRevenue = $db->fetch("SELECT SUM(final_amount) as total FROM Orders 
                                    WHERE DATE(created_at) BETWEEN ? AND ? $branchFilter 
                                    AND status NOT IN ('cancelled')", [$lastWeekStart, $lastWeekEnd])['total'] ?? 0;
    
    $weekGrowth = $lastWeekRevenue > 0 ? (($thisWeekRevenue - $lastWeekRevenue) / $lastWeekRevenue) * 100 : 0;
    $stats['week_growth'] = round($weekGrowth, 2);
    
    // Active alerts count
    $activeAlerts = 0;
    
    // Low stock alerts
    $lowStockCount = $db->fetch("SELECT COUNT(*) as count FROM BranchMenu bm 
                                 WHERE bm.inventory_count > 0 AND bm.inventory_count <= 10 
                                 " . ($branchId ? "AND bm.branch_id = $branchId" : ""))['count'];
    $activeAlerts += $lowStockCount;
    
    // Pending service requests
    $pendingRequests = $db->fetch("SELECT COUNT(*) as count FROM ServiceRequests 
                                   WHERE status = 'PENDING' 
                                   " . ($branchId ? "AND branch_id = $branchId" : ""))['count'];
    $activeAlerts += $pendingRequests;
    
    // Pending feedback
    $pendingFeedback = $db->fetch("SELECT COUNT(*) as count FROM Feedback 
                                   WHERE status = 'PENDING' 
                                   " . ($branchId ? "AND branch_id = $branchId" : ""))['count'];
    $activeAlerts += $pendingFeedback;
    
    $stats['active_alerts'] = $activeAlerts;
    
    // Format currency values
    $stats['revenue_today_formatted'] = formatCurrency($stats['revenue_today']);
    $stats['avg_order_value_formatted'] = formatCurrency($stats['avg_order_value']);
    
    // Return success response
    echo json_encode([
        'success' => true,
        'stats' => $stats,
        'timestamp' => date('Y-m-d H:i:s')
    ]);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'error' => 'Database error occurred',
        'message' => $e->getMessage()
    ]);
}
?>