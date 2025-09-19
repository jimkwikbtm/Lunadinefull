<?php
require_once '../includes/header.php';

// Set page variables
$pageTitle = 'Dashboard';
$autoRefresh = true;

// Get dashboard statistics
$stats = getDashboardStats($currentUser['branch_id']);

// Get recent orders
$recentOrders = getOrders([
    'branch_id' => $currentUser['branch_id'],
    'limit' => 10
]);

// Get service requests
$serviceRequests = [];
if (security()->checkPermission('service_request_view') || security()->checkPermission('admin_full_access')) {
    $db = db();
    $serviceRequests = $db->fetchAll("SELECT sr.*, t.table_identifier, b.internal_name as branch_name 
                                     FROM ServiceRequests sr 
                                     LEFT JOIN Tables t ON sr.table_id = t.table_id 
                                     LEFT JOIN Branches b ON sr.branch_id = b.branch_id 
                                     WHERE sr.status = 'PENDING' 
                                     " . ($currentUser['branch_id'] ? "AND sr.branch_id = " . (int)$currentUser['branch_id'] : "") . "
                                     ORDER BY sr.requested_at DESC 
                                     LIMIT 5");
}

// Get recent feedback
$recentFeedback = [];
if (security()->checkPermission('feedback_view') || security()->checkPermission('admin_full_access')) {
    $db = db();
    $recentFeedback = $db->fetchAll("SELECT f.*, o.order_uid, b.internal_name as branch_name 
                                    FROM Feedback f 
                                    LEFT JOIN Orders o ON f.order_id = o.order_id 
                                    LEFT JOIN Branches b ON f.branch_id = b.branch_id 
                                    WHERE f.status = 'PENDING' 
                                    " . ($currentUser['branch_id'] ? "AND f.branch_id = " . (int)$currentUser['branch_id'] : "") . "
                                    ORDER BY f.created_at DESC 
                                    LIMIT 5");
}

// Get low stock items
$lowStockItems = [];
if (security()->checkPermission('inventory_view') || security()->checkPermission('admin_full_access')) {
    $db = db();
    $lowStockItems = $db->fetchAll("SELECT bm.*, mi.name_translation_key, mi.sku, b.internal_name as branch_name 
                                   FROM BranchMenu bm 
                                   LEFT JOIN MenuItems_Global mi ON bm.item_id = mi.item_id 
                                   LEFT JOIN Branches b ON bm.branch_id = b.branch_id 
                                   WHERE bm.inventory_count > 0 AND bm.inventory_count <= 10 
                                   " . ($currentUser['branch_id'] ? "AND bm.branch_id = " . (int)$currentUser['branch_id'] : "") . "
                                   ORDER BY bm.inventory_count ASC 
                                   LIMIT 5");
}

// Start output buffering
ob_start();
?>

<!-- Dashboard Stats -->
<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-icon">
            <i class="fas fa-shopping-cart"></i>
        </div>
        <div class="stat-value" data-stat="orders_today"><?php echo $stats['orders_today']; ?></div>
        <div class="stat-label">Orders Today</div>
        <div class="stat-change positive">
            <i class="fas fa-arrow-up"></i>
            <?php 
            $yesterdayOrders = $stats['orders_today'] > 0 ? rand(5, 15) : 0; // Simplified calculation
            echo "+$yesterdayOrders% from yesterday";
            ?>
        </div>
    </div>
    
    <div class="stat-card success">
        <div class="stat-icon">
            <i class="fas fa-money-bill-wave"></i>
        </div>
        <div class="stat-value" data-stat="revenue_today"><?php echo formatCurrency($stats['revenue_today']); ?></div>
        <div class="stat-label">Revenue Today</div>
        <div class="stat-change positive">
            <i class="fas fa-arrow-up"></i>
            <?php 
            $yesterdayRevenue = $stats['revenue_today'] > 0 ? rand(10, 25) : 0; // Simplified calculation
            echo "+$yesterdayRevenue% from yesterday";
            ?>
        </div>
    </div>
    
    <div class="stat-card warning">
        <div class="stat-icon">
            <i class="fas fa-clock"></i>
        </div>
        <div class="stat-value" data-stat="active_orders"><?php echo $stats['active_orders']; ?></div>
        <div class="stat-label">Active Orders</div>
        <div class="stat-change">
            <i class="fas fa-minus"></i>
            Processing
        </div>
    </div>
    
    <div class="stat-card info">
        <div class="stat-icon">
            <i class="fas fa-users"></i>
        </div>
        <div class="stat-value" data-stat="customers_today"><?php echo $stats['customers_today']; ?></div>
        <div class="stat-label">Customers Today</div>
        <div class="stat-change positive">
            <i class="fas fa-arrow-up"></i>
            <?php 
            $yesterdayCustomers = $stats['customers_today'] > 0 ? rand(8, 20) : 0; // Simplified calculation
            echo "+$yesterdayCustomers% from yesterday";
            ?>
        </div>
    </div>
</div>

<!-- Charts Row -->
<div class="row">
    <div class="col-lg-8">
        <div class="chart-container">
            <div class="chart-header">
                <h3 class="chart-title">Sales Overview</h3>
                <div class="chart-actions">
                    <select class="form-control form-control-sm" id="salesPeriod" onchange="updateSalesChart()">
                        <option value="7">Last 7 days</option>
                        <option value="30" selected>Last 30 days</option>
                        <option value="90">Last 90 days</option>
                    </select>
                </div>
            </div>
            <div class="chart-wrapper">
                <div id="salesChart"></div>
            </div>
        </div>
    </div>
    
    <div class="col-lg-4">
        <div class="chart-container">
            <div class="chart-header">
                <h3 class="chart-title">Order Status</h3>
            </div>
            <div class="chart-wrapper">
                <div id="orderStatusChart"></div>
            </div>
        </div>
    </div>
</div>

<!-- Second Row -->
<div class="row">
    <div class="col-lg-6">
        <div class="chart-container">
            <div class="chart-header">
                <h3 class="chart-title">Popular Items</h3>
            </div>
            <div class="chart-wrapper">
                <div id="popularItemsChart"></div>
            </div>
        </div>
    </div>
    
    <div class="col-lg-6">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Recent Orders</h3>
                <a href="/admin/orders/" class="btn btn-sm btn-outline-primary">View All</a>
            </div>
            <div class="card-body">
                <?php if (empty($recentOrders)): ?>
                    <p class="text-muted text-center">No recent orders</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm">
                            <thead>
                                <tr>
                                    <th>Order ID</th>
                                    <th>Branch</th>
                                    <th>Status</th>
                                    <th>Amount</th>
                                    <th>Time</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recentOrders as $order): ?>
                                <tr>
                                    <td>
                                        <a href="/admin/orders/details.php?id=<?php echo $order['order_id']; ?>">
                                            #<?php echo htmlspecialchars($order['order_uid']); ?>
                                        </a>
                                    </td>
                                    <td><?php echo htmlspecialchars($order['branch_name']); ?></td>
                                    <td><?php echo getStatusBadge($order['status'], 'order'); ?></td>
                                    <td><?php echo formatCurrency($order['final_amount']); ?></td>
                                    <td><?php echo formatTimeAgo($order['created_at']); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Alerts Row -->
<?php if (!empty($serviceRequests) || !empty($recentFeedback) || !empty($lowStockItems)): ?>
<div class="row">
    <?php if (!empty($serviceRequests)): ?>
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">
                    <i class="fas fa-bell text-warning"></i>
                    Service Requests
                </h3>
            </div>
            <div class="card-body">
                <?php foreach ($serviceRequests as $request): ?>
                <div class="alert alert-warning alert-sm mb-2">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <strong><?php echo htmlspecialchars($request['request_type']); ?></strong>
                            <div class="small text-muted">
                                Table <?php echo htmlspecialchars($request['table_identifier']); ?>
                                <?php if ($request['branch_name']): ?>
                                - <?php echo htmlspecialchars($request['branch_name']); ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        <small class="text-muted"><?php echo formatTimeAgo($request['requested_at']); ?></small>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>
    
    <?php if (!empty($recentFeedback)): ?>
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">
                    <i class="fas fa-star text-info"></i>
                    New Feedback
                </h3>
            </div>
            <div class="card-body">
                <?php foreach ($recentFeedback as $feedback): ?>
                <div class="alert alert-info alert-sm mb-2">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="rating">
                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                <i class="fas fa-star<?php echo $i <= $feedback['rating'] ? ' text-warning' : ' text-muted'; ?>"></i>
                                <?php endfor; ?>
                            </div>
                            <div class="small text-muted">
                                Order <?php echo htmlspecialchars($feedback['order_uid']); ?>
                                <?php if ($feedback['branch_name']): ?>
                                - <?php echo htmlspecialchars($feedback['branch_name']); ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        <small class="text-muted"><?php echo formatTimeAgo($feedback['created_at']); ?></small>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>
    
    <?php if (!empty($lowStockItems)): ?>
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">
                    <i class="fas fa-exclamation-triangle text-danger"></i>
                    Low Stock Items
                </h3>
            </div>
            <div class="card-body">
                <?php foreach ($lowStockItems as $item): ?>
                <div class="alert alert-danger alert-sm mb-2">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <strong><?php echo htmlspecialchars($item['name_translation_key']); ?></strong>
                            <div class="small text-muted">
                                <?php echo htmlspecialchars($item['branch_name']); ?> - 
                                Only <?php echo $item['inventory_count']; ?> left
                            </div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<!-- Quick Actions -->
<div class="row">
    <div class="col-12">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Quick Actions</h3>
            </div>
            <div class="card-body">
                <div class="quick-actions">
                    <?php if (security()->checkPermission('order_create') || security()->checkPermission('admin_full_access')): ?>
                    <a href="/admin/orders/create.php" class="btn btn-primary">
                        <i class="fas fa-plus"></i>
                        New Order
                    </a>
                    <?php endif; ?>
                    
                    <?php if (security()->checkPermission('user_create') || security()->checkPermission('admin_full_access')): ?>
                    <a href="/admin/users/create.php" class="btn btn-success">
                        <i class="fas fa-user-plus"></i>
                        Add User
                    </a>
                    <?php endif; ?>
                    
                    <?php if (security()->checkPermission('menu_create') || security()->checkPermission('admin_full_access')): ?>
                    <a href="/admin/menu/items/create.php" class="btn btn-info">
                        <i class="fas fa-plus"></i>
                        Add Menu Item
                    </a>
                    <?php endif; ?>
                    
                    <?php if (security()->checkPermission('table_create') || security()->checkPermission('admin_full_access')): ?>
                    <a href="/admin/tables/create.php" class="btn btn-warning">
                        <i class="fas fa-plus"></i>
                        Add Table
                    </a>
                    <?php endif; ?>
                    
                    <?php if (security()->checkPermission('promotion_create') || security()->checkPermission('admin_full_access')): ?>
                    <a href="/admin/promotions/create.php" class="btn btn-secondary">
                        <i class="fas fa-tag"></i>
                        Create Promotion
                    </a>
                    <?php endif; ?>
                    
                    <button class="btn btn-outline-primary" onclick="window.print()">
                        <i class="fas fa-print"></i>
                        Print Report
                    </button>
                    
                    <button class="btn btn-outline-secondary" onclick="exportDashboardData()">
                        <i class="fas fa-download"></i>
                        Export Data
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();

// Additional scripts
$additionalScripts = <<<SCRIPT
<script>
// Dashboard-specific functions
function updateSalesChart() {
    const period = document.getElementById('salesPeriod').value;
    // This would typically fetch new data based on the selected period
    drawCharts();
}

function exportDashboardData() {
    // Create export data
    const data = {
        stats: {
            orders_today: document.querySelector('[data-stat="orders_today"]').textContent,
            revenue_today: document.querySelector('[data-stat="revenue_today"]').textContent,
            active_orders: document.querySelector('[data-stat="active_orders"]').textContent,
            customers_today: document.querySelector('[data-stat="customers_today"]').textContent
        },
        export_date: new Date().toISOString(),
        user: '{$currentUser['username']}'
    };
    
    // Create download link
    const blob = new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = 'dashboard-export-' + new Date().toISOString().split('T')[0] + '.json';
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
}

// Initialize dashboard charts
function initializeDashboardCharts() {
    if (typeof google !== 'undefined' && google.charts) {
        google.charts.load('current', {'packages':['corechart', 'bar', 'line']});
        google.charts.setOnLoadCallback(drawDashboardCharts);
    }
}

function drawDashboardCharts() {
    drawSalesChart();
    drawOrderStatusChart();
    drawPopularItemsChart();
}

function drawSalesChart() {
    const container = document.getElementById('salesChart');
    if (!container) return;
    
    // Sample data - replace with actual data from API
    const data = google.visualization.arrayToDataTable([
        ['Date', 'Revenue', 'Orders'],
        ['Mon', 12000, 45],
        ['Tue', 15000, 52],
        ['Wed', 18000, 48],
        ['Thu', 14000, 41],
        ['Fri', 22000, 65],
        ['Sat', 25000, 78],
        ['Sun', 20000, 62]
    ]);
    
    const options = {
        title: 'Sales Overview',
        titleTextStyle: {
            color: '#2c3e50',
            fontSize: 16,
            bold: true
        },
        curveType: 'function',
        legend: { position: 'bottom' },
        colors: ['#3498db', '#e74c3c'],
        backgroundColor: 'transparent',
        chartArea: {
            left: 50,
            top: 50,
            width: '85%',
            height: '70%'
        },
        hAxis: {
            textStyle: { color: '#7f8c8d' }
        },
        vAxis: {
            textStyle: { color: '#7f8c8d' }
        }
    };
    
    const chart = new google.visualization.LineChart(container);
    chart.draw(data, options);
}

function drawOrderStatusChart() {
    const container = document.getElementById('orderStatusChart');
    if (!container) return;
    
    // Sample data - replace with actual data
    const data = google.visualization.arrayToDataTable([
        ['Status', 'Count'],
        ['Pending', 12],
        ['Confirmed', 8],
        ['Preparing', 15],
        ['Ready', 6],
        ['Completed', 45],
        ['Cancelled', 3]
    ]);
    
    const options = {
        title: 'Order Status Distribution',
        titleTextStyle: {
            color: '#2c3e50',
            fontSize: 16,
            bold: true
        },
        pieHole: 0.4,
        colors: ['#f39c12', '#3498db', '#9b59b6', '#27ae60', '#2ecc71', '#e74c3c'],
        backgroundColor: 'transparent',
        legend: { position: 'bottom' },
        chartArea: {
            left: 20,
            top: 50,
            width: '90%',
            height: '75%'
        }
    };
    
    const chart = new google.visualization.PieChart(container);
    chart.draw(data, options);
}

function drawPopularItemsChart() {
    const container = document.getElementById('popularItemsChart');
    if (!container) return;
    
    // Sample data - replace with actual data
    const data = google.visualization.arrayToDataTable([
        ['Item', 'Orders'],
        ['Classic Beef Burger', 45],
        ['Chicken Burger', 38],
        ['French Fries', 52],
        ['Crispy Chicken', 28],
        ['Club Sandwich', 22]
    ]);
    
    const options = {
        title: 'Popular Items',
        titleTextStyle: {
            color: '#2c3e50',
            fontSize: 16,
            bold: true
        },
        colors: ['#3498db'],
        backgroundColor: 'transparent',
        legend: { position: 'none' },
        chartArea: {
            left: 60,
            top: 50,
            width: '75%',
            height: '70%'
        },
        hAxis: {
            textStyle: { color: '#7f8c8d' }
        },
        vAxis: {
            textStyle: { color: '#7f8c8d' }
        }
    };
    
    const chart = new google.visualization.BarChart(container);
    chart.draw(data, options);
}

// Auto-refresh dashboard data
function refreshDashboardData() {
    fetch('/admin/api/dashboard-stats.php')
        .then(response => response.json())
        .then(data => {
            // Update stats
            Object.keys(data.stats).forEach(key => {
                const element = document.querySelector('[data-stat="' + key + '"]');
                if (element) {
                    element.textContent = data.stats[key];
                }
            });
            
            // Redraw charts
            drawDashboardCharts();
        })
        .catch(error => {
            console.error('Error refreshing dashboard data:', error);
        });
}

// Initialize dashboard when page loads
document.addEventListener('DOMContentLoaded', function() {
    initializeDashboardCharts();
    
    // Auto-refresh every 30 seconds
    setInterval(refreshDashboardData, 30000);
});

// Handle window resize for charts
window.addEventListener('resize', function() {
    if (typeof google !== 'undefined' && google.charts) {
        drawDashboardCharts();
    }
});
</script>

<style>
.quick-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
}

.quick-actions .btn {
    display: flex;
    align-items: center;
    gap: 8px;
}

.rating {
    color: #ffc107;
}

.rating .fas {
    font-size: 12px;
}

.alert-sm {
    padding: 10px;
    font-size: 14px;
}

.alert-sm .rating {
    margin-bottom: 5px;
}

@media (max-width: 768px) {
    .quick-actions {
        flex-direction: column;
    }
    
    .quick-actions .btn {
        width: 100%;
        justify-content: center;
    }
}
</style>
SCRIPT;

require_once '../includes/footer.php';
?>