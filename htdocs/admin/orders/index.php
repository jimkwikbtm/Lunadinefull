<?php
require_once '../includes/header.php';

// Set page variables
$pageTitle = 'Orders Management';
$autoRefresh = true;

// Check permissions
requirePermission('order_view');

// Get filter parameters
$filters = [
    'branch_id' => $currentUser['branch_id'],
    'status' => $_GET['status'] ?? '',
    'order_type' => $_GET['order_type'] ?? '',
    'date_from' => $_GET['date_from'] ?? '',
    'date_to' => $_GET['date_to'] ?? ''
];

// Get orders
$orders = getOrders($filters);

// Get branches for filter dropdown (if admin has access)
$branches = [];
if (security()->checkPermission('admin_full_access')) {
    $branches = getBranches(['active' => true]);
} elseif ($currentUser['branch_id']) {
    $branches = [getBranchById($currentUser['branch_id'])];
}

// Get order statistics
$db = db();
$branchFilter = $currentUser['branch_id'] ? "AND branch_id = " . (int)$currentUser['branch_id'] : "";

$today = date('Y-m-d');
$orderStats = [
    'total_orders' => $db->fetch("SELECT COUNT(*) as count FROM Orders WHERE DATE(created_at) = ? $branchFilter", [$today])['count'],
    'pending_orders' => $db->fetch("SELECT COUNT(*) as count FROM Orders WHERE status = 'pending' $branchFilter")['count'],
    'preparing_orders' => $db->fetch("SELECT COUNT(*) as count FROM Orders WHERE status = 'preparing' $branchFilter")['count'],
    'completed_orders' => $db->fetch("SELECT COUNT(*) as count FROM Orders WHERE status = 'completed' $branchFilter")['count'],
    'total_revenue' => $db->fetch("SELECT SUM(final_amount) as total FROM Orders WHERE DATE(created_at) = ? $branchFilter", [$today])['total'] ?? 0
];

// Start output buffering
ob_start();
?>

<!-- Page Header -->
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h3 mb-0">Orders Management</h1>
        <p class="text-muted mb-0">Manage and track customer orders</p>
    </div>
    <div class="header-actions">
        <?php if (security()->checkPermission('order_create') || security()->checkPermission('admin_full_access')): ?>
        <a href="/admin/orders/create.php" class="btn btn-primary">
            <i class="fas fa-plus"></i>
            New Order
        </a>
        <?php endif; ?>
        <button class="btn btn-outline-primary" onclick="refreshOrders()">
            <i class="fas fa-sync-alt"></i>
            Refresh
        </button>
    </div>
</div>

<!-- Order Statistics Cards -->
<div class="row mb-4">
    <div class="col-lg-2 col-md-4 col-sm-6">
        <div class="stat-card">
            <div class="stat-icon">
                <i class="fas fa-shopping-cart"></i>
            </div>
            <div class="stat-value"><?php echo $orderStats['total_orders']; ?></div>
            <div class="stat-label">Total Orders</div>
        </div>
    </div>
    <div class="col-lg-2 col-md-4 col-sm-6">
        <div class="stat-card warning">
            <div class="stat-icon">
                <i class="fas fa-clock"></i>
            </div>
            <div class="stat-value"><?php echo $orderStats['pending_orders']; ?></div>
            <div class="stat-label">Pending</div>
        </div>
    </div>
    <div class="col-lg-2 col-md-4 col-sm-6">
        <div class="stat-card info">
            <div class="stat-icon">
                <i class="fas fa-utensils"></i>
            </div>
            <div class="stat-value"><?php echo $orderStats['preparing_orders']; ?></div>
            <div class="stat-label">Preparing</div>
        </div>
    </div>
    <div class="col-lg-2 col-md-4 col-sm-6">
        <div class="stat-card success">
            <div class="stat-icon">
                <i class="fas fa-check-circle"></i>
            </div>
            <div class="stat-value"><?php echo $orderStats['completed_orders']; ?></div>
            <div class="stat-label">Completed</div>
        </div>
    </div>
    <div class="col-lg-2 col-md-4 col-sm-6">
        <div class="stat-card success">
            <div class="stat-icon">
                <i class="fas fa-money-bill-wave"></i>
            </div>
            <div class="stat-value"><?php echo formatCurrency($orderStats['total_revenue']); ?></div>
            <div class="stat-label">Revenue</div>
        </div>
    </div>
    <div class="col-lg-2 col-md-4 col-sm-6">
        <div class="stat-card">
            <div class="stat-icon">
                <i class="fas fa-chart-line"></i>
            </div>
            <div class="stat-value"><?php 
                $avgOrderValue = $orderStats['total_orders'] > 0 ? $orderStats['total_revenue'] / $orderStats['total_orders'] : 0;
                echo formatCurrency($avgOrderValue);
            ?></div>
            <div class="stat-label">Avg Order</div>
        </div>
    </div>
</div>

<!-- Filters Card -->
<div class="card mb-4">
    <div class="card-header">
        <h3 class="card-title">Filters</h3>
    </div>
    <div class="card-body">
        <form method="GET" class="filter-form">
            <div class="row">
                <div class="col-md-2">
                    <div class="form-group">
                        <label for="status">Status</label>
                        <select class="form-control" id="status" name="status">
                            <option value="">All Status</option>
                            <option value="pending" <?php echo $filters['status'] === 'pending' ? 'selected' : ''; ?>>Pending</option>
                            <option value="confirmed" <?php echo $filters['status'] === 'confirmed' ? 'selected' : ''; ?>>Confirmed</option>
                            <option value="preparing" <?php echo $filters['status'] === 'preparing' ? 'selected' : ''; ?>>Preparing</option>
                            <option value="ready" <?php echo $filters['status'] === 'ready' ? 'selected' : ''; ?>>Ready</option>
                            <option value="completed" <?php echo $filters['status'] === 'completed' ? 'selected' : ''; ?>>Completed</option>
                            <option value="cancelled" <?php echo $filters['status'] === 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                        </select>
                    </div>
                </div>
                
                <div class="col-md-2">
                    <div class="form-group">
                        <label for="order_type">Order Type</label>
                        <select class="form-control" id="order_type" name="order_type">
                            <option value="">All Types</option>
                            <option value="dine-in" <?php echo $filters['order_type'] === 'dine-in' ? 'selected' : ''; ?>>Dine-in</option>
                            <option value="takeaway" <?php echo $filters['order_type'] === 'takeaway' ? 'selected' : ''; ?>>Takeaway</option>
                            <option value="delivery" <?php echo $filters['order_type'] === 'delivery' ? 'selected' : ''; ?>>Delivery</option>
                        </select>
                    </div>
                </div>
                
                <?php if (!empty($branches)): ?>
                <div class="col-md-2">
                    <div class="form-group">
                        <label for="branch">Branch</label>
                        <select class="form-control" id="branch" name="branch_id">
                            <option value="">All Branches</option>
                            <?php foreach ($branches as $branch): ?>
                            <option value="<?php echo $branch['branch_id']; ?>" 
                                    <?php echo $filters['branch_id'] == $branch['branch_id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($branch['internal_name']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <?php endif; ?>
                
                <div class="col-md-2">
                    <div class="form-group">
                        <label for="date_from">Date From</label>
                        <input type="date" class="form-control" id="date_from" name="date_from" 
                               value="<?php echo htmlspecialchars($filters['date_from']); ?>">
                    </div>
                </div>
                
                <div class="col-md-2">
                    <div class="form-group">
                        <label for="date_to">Date To</label>
                        <input type="date" class="form-control" id="date_to" name="date_to" 
                               value="<?php echo htmlspecialchars($filters['date_to']); ?>">
                    </div>
                </div>
                
                <div class="col-md-2">
                    <div class="form-group">
                        <label>&nbsp;</label>
                        <div class="btn-group w-100">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-filter"></i>
                                Apply
                            </button>
                            <a href="/admin/orders/" class="btn btn-outline-secondary">
                                <i class="fas fa-times"></i>
                                Clear
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Orders Table -->
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h3 class="card-title">Orders List</h3>
        <div class="table-actions">
            <div class="btn-group">
                <button class="btn btn-sm btn-outline-primary" onclick="exportOrders('csv')">
                    <i class="fas fa-file-csv"></i>
                    Export CSV
                </button>
                <button class="btn btn-sm btn-outline-primary" onclick="exportOrders('json')">
                    <i class="fas fa-file-code"></i>
                    Export JSON
                </button>
            </div>
        </div>
    </div>
    <div class="card-body">
        <?php if (empty($orders)): ?>
        <div class="text-center py-5">
            <i class="fas fa-shopping-cart fa-3x text-muted mb-3"></i>
            <h4 class="text-muted">No orders found</h4>
            <p class="text-muted">Try adjusting your filters or create a new order.</p>
            <?php if (security()->checkPermission('order_create') || security()->checkPermission('admin_full_access')): ?>
            <a href="/admin/orders/create.php" class="btn btn-primary">
                <i class="fas fa-plus"></i>
                Create Order
            </a>
            <?php endif; ?>
        </div>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover" id="ordersTable">
                <thead>
                    <tr>
                        <th>Order ID</th>
                        <th>Customer</th>
                        <th>Type</th>
                        <th>Status</th>
                        <th>Items</th>
                        <th>Amount</th>
                        <th>Time</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($orders as $order): ?>
                    <tr>
                        <td>
                            <a href="/admin/orders/details.php?id=<?php echo $order['order_id']; ?>" 
                               class="font-weight-semibold">
                                #<?php echo htmlspecialchars($order['order_uid']); ?>
                            </a>
                            <?php if ($order['table_identifier']): ?>
                            <br>
                            <small class="text-muted">Table: <?php echo htmlspecialchars($order['table_identifier']); ?></small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($order['customer_phone']): ?>
                            <div><?php echo htmlspecialchars($order['customer_phone']); ?></div>
                            <?php else: ?>
                            <span class="text-muted">Walk-in</span>
                            <?php endif; ?>
                            <?php if ($order['branch_name']): ?>
                            <br>
                            <small class="text-muted"><?php echo htmlspecialchars($order['branch_name']); ?></small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php
                            $typeIcons = [
                                'dine-in' => 'fa-utensils',
                                'takeaway' => 'fa-shopping-bag',
                                'delivery' => 'fa-truck'
                            ];
                            $typeColors = [
                                'dine-in' => 'info',
                                'takeaway' => 'warning',
                                'delivery' => 'success'
                            ];
                            ?>
                            <span class="badge badge-<?php echo $typeColors[$order['order_type']]; ?>">
                                <i class="fas <?php echo $typeIcons[$order['order_type']]; ?>"></i>
                                <?php echo ucfirst($order['order_type']); ?>
                            </span>
                        </td>
                        <td><?php echo getStatusBadge($order['status'], 'order'); ?></td>
                        <td>
                            <span class="badge badge-secondary"><?php echo $order['item_count']; ?></span>
                        </td>
                        <td>
                            <div class="font-weight-semibold"><?php echo formatCurrency($order['final_amount']); ?></div>
                            <?php if ($order['discount_amount'] > 0): ?>
                            <small class="text-muted">
                                Discount: <?php echo formatCurrency($order['discount_amount']); ?>
                            </small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div><?php echo formatDateTime($order['created_at']); ?></div>
                            <small class="text-muted"><?php echo formatTimeAgo($order['created_at']); ?></small>
                        </td>
                        <td>
                            <div class="btn-group">
                                <a href="/admin/orders/details.php?id=<?php echo $order['order_id']; ?>" 
                                   class="btn btn-sm btn-outline-primary" title="View Details">
                                    <i class="fas fa-eye"></i>
                                </a>
                                
                                <?php if (security()->checkPermission('order_edit') || security()->checkPermission('admin_full_access')): ?>
                                <?php if ($order['status'] === 'pending'): ?>
                                <button class="btn btn-sm btn-outline-success" 
                                        onclick="updateOrderStatus(<?php echo $order['order_id']; ?>, 'confirmed')"
                                        title="Confirm">
                                    <i class="fas fa-check"></i>
                                </button>
                                <?php endif; ?>
                                
                                <?php if ($order['status'] === 'confirmed'): ?>
                                <button class="btn btn-sm btn-outline-info" 
                                        onclick="updateOrderStatus(<?php echo $order['order_id']; ?>, 'preparing')"
                                        title="Start Preparing">
                                    <i class="fas fa-utensils"></i>
                                </button>
                                <?php endif; ?>
                                
                                <?php if ($order['status'] === 'preparing'): ?>
                                <button class="btn btn-sm btn-outline-warning" 
                                        onclick="updateOrderStatus(<?php echo $order['order_id']; ?>, 'ready')"
                                        title="Mark Ready">
                                    <i class="fas fa-clock"></i>
                                </button>
                                <?php endif; ?>
                                
                                <?php if ($order['status'] === 'ready'): ?>
                                <button class="btn btn-sm btn-outline-success" 
                                        onclick="updateOrderStatus(<?php echo $order['order_id']; ?>, 'completed')"
                                        title="Complete">
                                    <i class="fas fa-check-circle"></i>
                                </button>
                                <?php endif; ?>
                                
                                <?php if (in_array($order['status'], ['pending', 'confirmed'])): ?>
                                <button class="btn btn-sm btn-outline-danger" 
                                        onclick="updateOrderStatus(<?php echo $order['order_id']; ?>, 'cancelled')"
                                        title="Cancel">
                                    <i class="fas fa-times"></i>
                                </button>
                                <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        
        <!-- Pagination -->
        <div class="d-flex justify-content-between align-items-center mt-4">
            <div class="text-muted">
                Showing <?php echo count($orders); ?> order<?php echo count($orders) !== 1 ? 's' : ''; ?>
            </div>
            <nav>
                <ul class="pagination mb-0">
                    <li class="page-item disabled">
                        <a class="page-link" href="#" tabindex="-1">Previous</a>
                    </li>
                    <li class="page-item active"><a class="page-link" href="#">1</a></li>
                    <li class="page-item"><a class="page-link" href="#">2</a></li>
                    <li class="page-item"><a class="page-link" href="#">3</a></li>
                    <li class="page-item">
                        <a class="page-link" href="#">Next</a>
                    </li>
                </ul>
            </nav>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Order Status Update Modal -->
<div class="modal" id="updateStatusModal">
    <div class="modal-dialog">
        <div class="modal-header">
            <h3 class="modal-title">Update Order Status</h3>
            <button class="modal-close" onclick="closeModal('updateStatusModal')">&times;</button>
        </div>
        <div class="modal-body">
            <form id="updateStatusForm">
                <input type="hidden" name="order_id" id="updateOrderId">
                <input type="hidden" name="csrf_token" value="<?php echo csrfToken(); ?>">
                
                <div class="form-group">
                    <label for="new_status">New Status</label>
                    <select class="form-control" id="new_status" name="status" required>
                        <option value="">Select Status</option>
                        <option value="pending">Pending</option>
                        <option value="confirmed">Confirmed</option>
                        <option value="preparing">Preparing</option>
                        <option value="ready">Ready</option>
                        <option value="completed">Completed</option>
                        <option value="cancelled">Cancelled</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="staff_notes">Staff Notes</label>
                    <textarea class="form-control" id="staff_notes" name="staff_notes" rows="3" 
                              placeholder="Add any notes about this status update..."></textarea>
                </div>
            </form>
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary" onclick="closeModal('updateStatusModal')">Cancel</button>
            <button class="btn btn-primary" onclick="submitStatusUpdate()">
                <i class="fas fa-save"></i>
                Update Status
            </button>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();

// Additional scripts
$additionalScripts = <<<SCRIPT
<script>
function updateOrderStatus(orderId, newStatus) {
    document.getElementById('updateOrderId').value = orderId;
    document.getElementById('new_status').value = newStatus;
    openModal('updateStatusModal');
}

function submitStatusUpdate() {
    const form = document.getElementById('updateStatusForm');
    const formData = new FormData(form);
    
    fetch('/admin/api/orders.php', {
        method: 'PUT',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            showNotification('Order status updated successfully', 'success');
            closeModal('updateStatusModal');
            location.reload();
        } else {
            showNotification(data.error || 'Failed to update order status', 'danger');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        showNotification('An error occurred while updating order status', 'danger');
    });
}

function refreshOrders() {
    location.reload();
}

function exportOrders(format) {
    const filters = {
        status: document.getElementById('status').value,
        order_type: document.getElementById('order_type').value,
        branch_id: document.getElementById('branch').value,
        date_from: document.getElementById('date_from').value,
        date_to: document.getElementById('date_to').value
    };
    
    const queryString = new URLSearchParams(filters).toString();
    window.location.href = '/admin/api/orders.php?export=' + format + '&' + queryString;
}

// Auto-refresh orders every 30 seconds
let autoRefreshInterval;
function startAutoRefresh() {
    autoRefreshInterval = setInterval(() => {
        if (document.visibilityState === 'visible') {
            refreshOrders();
        }
    }, 30000);
}

function stopAutoRefresh() {
    if (autoRefreshInterval) {
        clearInterval(autoRefreshInterval);
    }
}

// Initialize
document.addEventListener('DOMContentLoaded', function() {
    // Initialize data table
    const table = document.getElementById('ordersTable');
    if (table) {
        makeDataTable(table);
    }
    
    // Start auto-refresh
    startAutoRefresh();
    
    // Stop auto-refresh when page is hidden
    document.addEventListener('visibilitychange', function() {
        if (document.visibilityState === 'hidden') {
            stopAutoRefresh();
        } else {
            startAutoRefresh();
        }
    });
});

// Clean up on page unload
window.addEventListener('beforeunload', stopAutoRefresh);
</script>

<style>
.header-actions {
    display: flex;
    gap: 10px;
}

@media (max-width: 768px) {
    .header-actions {
        flex-direction: column;
    }
    
    .header-actions .btn {
        width: 100%;
    }
    
    .stat-card {
        margin-bottom: 1rem;
    }
}
</style>
SCRIPT;

require_once '../includes/footer.php';
?>