<?php
require_once '../includes/header.php';

// Set page variables
$pageTitle = 'Tables Management';

// Check permissions
requirePermission('table_view');

// Get filter parameters
$filters = [
    'branch_id' => $currentUser['branch_id'],
    'active' => $_GET['active'] ?? '',
    'search' => $_GET['search'] ?? ''
];

// Get tables
$tables = getTables($filters);

// Get branches for filter dropdown (if admin has access)
$branches = [];
if (security()->checkPermission('admin_full_access')) {
    $branches = getBranches(['active' => true]);
} elseif ($currentUser['branch_id']) {
    $branches = [getBranchById($currentUser['branch_id'])];
}

// Get table statistics
$db = db();
$branchFilter = $currentUser['branch_id'] ? "AND t.branch_id = " . (int)$currentUser['branch_id'] : "";

$tableStats = [
    'total_tables' => $db->fetch("SELECT COUNT(*) as count FROM Tables WHERE 1=1 $branchFilter")['count'],
    'active_tables' => $db->fetch("SELECT COUNT(*) as count FROM Tables WHERE is_active = 1 $branchFilter")['count'],
    'occupied_tables' => $db->fetch("SELECT COUNT(DISTINCT t.table_id) as count FROM Tables t 
                                          JOIN Orders o ON t.table_id = o.table_id 
                                          WHERE o.status IN ('pending', 'confirmed', 'preparing') $branchFilter")['count'],
    'available_tables' => $db->fetch("SELECT COUNT(*) as count FROM Tables t 
                                          LEFT JOIN Orders o ON t.table_id = o.table_id 
                                          WHERE t.is_active = 1 AND (o.table_id IS NULL OR o.status IN ('completed', 'cancelled')) $branchFilter")['count']
];

// Start output buffering
ob_start();
?>

<!-- Page Header -->
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h3 mb-0">Tables Management</h1>
        <p class="text-muted mb-0">Manage restaurant tables and QR codes</p>
    </div>
    <div class="header-actions">
        <?php if (security()->checkPermission('table_create') || security()->checkPermission('admin_full_access')): ?>
        <a href="/admin/tables/create.php" class="btn btn-primary">
            <i class="fas fa-plus"></i>
            Add Table
        </a>
        <?php endif; ?>
        <button class="btn btn-outline-primary" onclick="generateAllQRCodes()">
            <i class="fas fa-qrcode"></i>
            Generate All QR Codes
        </button>
    </div>
</div>

<!-- Table Statistics Cards -->
<div class="row mb-4">
    <div class="col-lg-3 col-md-6">
        <div class="stat-card">
            <div class="stat-icon">
                <i class="fas fa-th"></i>
            </div>
            <div class="stat-value"><?php echo $tableStats['total_tables']; ?></div>
            <div class="stat-label">Total Tables</div>
        </div>
    </div>
    <div class="col-lg-3 col-md-6">
        <div class="stat-card success">
            <div class="stat-icon">
                <i class="fas fa-check-circle"></i>
            </div>
            <div class="stat-value"><?php echo $tableStats['active_tables']; ?></div>
            <div class="stat-label">Active</div>
        </div>
    </div>
    <div class="col-lg-3 col-md-6">
        <div class="stat-card warning">
            <div class="stat-icon">
                <i class="fas fa-users"></i>
            </div>
            <div class="stat-value"><?php echo $tableStats['occupied_tables']; ?></div>
            <div class="stat-label">Occupied</div>
        </div>
    </div>
    <div class="col-lg-3 col-md-6">
        <div class="stat-card info">
            <div class="stat-icon">
                <i class="fas fa-door-open"></i>
            </div>
            <div class="stat-value"><?php echo $tableStats['available_tables']; ?></div>
            <div class="stat-label">Available</div>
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
                <div class="col-md-3">
                    <div class="form-group">
                        <label for="search">Search</label>
                        <div class="input-group">
                            <input type="text" class="form-control" id="search" name="search" 
                                   value="<?php echo htmlspecialchars($filters['search']); ?>" 
                                   placeholder="Search by table identifier...">
                            <div class="input-group-append">
                                <button class="btn btn-outline-secondary" type="submit">
                                    <i class="fas fa-search"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
                
                <?php if (!empty($branches)): ?>
                <div class="col-md-3">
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
                
                <div class="col-md-3">
                    <div class="form-group">
                        <label for="active">Status</label>
                        <select class="form-control" id="active" name="active">
                            <option value="">All</option>
                            <option value="1" <?php echo $filters['active'] === '1' ? 'selected' : ''; ?>>Active</option>
                            <option value="0" <?php echo $filters['active'] === '0' ? 'selected' : ''; ?>>Inactive</option>
                        </select>
                    </div>
                </div>
                
                <div class="col-md-3">
                    <div class="form-group">
                        <label>&nbsp;</label>
                        <div class="btn-group w-100">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-filter"></i>
                                Apply
                            </button>
                            <a href="/admin/tables/" class="btn btn-outline-secondary">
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

<!-- Tables Grid -->
<div class="row">
    <?php foreach ($tables as $table): ?>
    <div class="col-lg-3 col-md-4 col-sm-6 mb-4">
        <div class="card table-card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <div>
                    <h3 class="card-title mb-0"><?php echo htmlspecialchars($table['table_identifier']); ?></h3>
                    <small class="text-muted">
                        <?php echo htmlspecialchars($table['branch_name']); ?>
                    </small>
                </div>
                <div class="table-status">
                    <?php 
                    $statusClass = 'success';
                    $statusText = 'Available';
                    $statusIcon = 'fa-door-open';
                    
                    if ($table['active_orders'] > 0) {
                        $statusClass = 'warning';
                        $statusText = 'Occupied';
                        $statusIcon = 'fa-users';
                    } elseif (!$table['is_active']) {
                        $statusClass = 'danger';
                        $statusText = 'Inactive';
                        $statusIcon = 'fa-times';
                    }
                    ?>
                    <span class="badge badge-<?php echo $statusClass; ?>">
                        <i class="fas <?php echo $statusIcon; ?>"></i>
                        <?php echo $statusText; ?>
                    </span>
                </div>
            </div>
            <div class="card-body">
                <div class="table-info">
                    <div class="row text-center mb-3">
                        <div class="col-6">
                            <div class="info-number"><?php echo $table['capacity']; ?></div>
                            <div class="info-label text-muted">Capacity</div>
                        </div>
                        <div class="col-6">
                            <div class="info-number"><?php echo $table['active_orders']; ?></div>
                            <div class="info-label text-muted">Orders</div>
                        </div>
                    </div>
                    
                    <?php if (!empty($table['location_description'])): ?>
                    <div class="location-info">
                        <i class="fas fa-map-marker-alt"></i>
                        <small><?php echo htmlspecialchars($table['location_description']); ?></small>
                    </div>
                    <?php endif; ?>
                    
                    <div class="table-type">
                        <i class="fas fa-<?php echo $table['table_type'] === 'booth' ? 'couch' : ($table['table_type'] === 'bar' ? 'glass-martini' : 'chair'); ?>"></i>
                        <span><?php echo ucfirst($table['table_type']); ?></span>
                    </div>
                </div>
                
                <div class="qr-code-section mt-3">
                    <div class="text-center">
                        <img src="<?php echo generateTableQRCode($table['table_id']); ?>" 
                             alt="QR Code" 
                             class="qr-code-img"
                             onclick="showQRCodeModal(<?php echo $table['table_id']; ?>, '<?php echo addslashes(htmlspecialchars($table['table_identifier'])); ?>')">
                        <div class="qr-code-label">
                            <small>Click to view QR code</small>
                        </div>
                    </div>
                </div>
            </div>
            <div class="card-footer">
                <div class="btn-group w-100">
                    <?php if (security()->checkPermission('table_edit') || security()->checkPermission('admin_full_access')): ?>
                    <a href="/admin/tables/edit.php?id=<?php echo $table['table_id']; ?>" 
                       class="btn btn-sm btn-outline-primary">
                        <i class="fas fa-edit"></i>
                        Edit
                    </a>
                    <?php endif; ?>
                    
                    <button class="btn btn-sm btn-outline-info" 
                            onclick="downloadQRCode(<?php echo $table['table_id']; ?>, '<?php echo addslashes(htmlspecialchars($table['table_identifier'])); ?>')"
                            title="Download QR Code">
                        <i class="fas fa-download"></i>
                        QR
                    </button>
                    
                    <?php if (security()->checkPermission('table_delete') || security()->checkPermission('admin_full_access')): ?>
                    <button class="btn btn-sm btn-outline-danger" 
                            onclick="confirmDeleteTable(<?php echo $table['table_id']; ?>, '<?php echo addslashes(htmlspecialchars($table['table_identifier'])); ?>')"
                            title="Delete">
                        <i class="fas fa-trash"></i>
                    </button>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<?php if (empty($tables)): ?>
<div class="text-center py-5">
    <i class="fas fa-th fa-3x text-muted mb-3"></i>
    <h4 class="text-muted">No tables found</h4>
    <p class="text-muted">Try adjusting your filters or create a new table.</p>
    <?php if (security()->checkPermission('table_create') || security()->checkPermission('admin_full_access')): ?>
    <a href="/admin/tables/create.php" class="btn btn-primary">
        <i class="fas fa-plus"></i>
        Create Table
    </a>
    <?php endif; ?>
</div>
<?php endif; ?>

<!-- QR Code Modal -->
<div class="modal" id="qrCodeModal">
    <div class="modal-dialog modal-lg">
        <div class="modal-header">
            <h3 class="modal-title">QR Code - <span id="qrCodeTableName"></span></h3>
            <button class="modal-close" onclick="closeModal('qrCodeModal')">&times;</button>
        </div>
        <div class="modal-body">
            <div class="text-center">
                <div class="qr-code-container">
                    <img id="modalQRCode" src="" alt="QR Code" class="qr-code-large">
                </div>
                <div class="qr-code-info mt-3">
                    <p class="text-muted">
                        Scan this QR code to access the table menu and place orders.
                    </p>
                    <div class="qr-code-actions">
                        <button class="btn btn-primary" onclick="downloadModalQRCode()">
                            <i class="fas fa-download"></i>
                            Download QR Code
                        </button>
                        <button class="btn btn-outline-secondary" onclick="printQRCode()">
                            <i class="fas fa-print"></i>
                            Print QR Code
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Delete Confirmation Modal -->
<div class="modal" id="deleteTableModal">
    <div class="modal-dialog">
        <div class="modal-header">
            <h3 class="modal-title">Confirm Delete</h3>
            <button class="modal-close" onclick="closeModal('deleteTableModal')">&times;</button>
        </div>
        <div class="modal-body">
            <p>Are you sure you want to delete the table "<span id="deleteTableName"></span>"?</p>
            <div class="alert alert-warning">
                <i class="fas fa-exclamation-triangle"></i>
                This action cannot be undone. The QR code associated with this table will also be deleted.
            </div>
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary" onclick="closeModal('deleteTableModal')">Cancel</button>
            <button class="btn btn-danger" onclick="deleteTable()">
                <i class="fas fa-trash"></i>
                Delete Table
            </button>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();

// Additional scripts
$additionalScripts = <<<SCRIPT
let currentTableId = null;
let currentTableName = null;

function showQRCodeModal(tableId, tableName) {
    currentTableId = tableId;
    currentTableName = tableName;
    document.getElementById('qrCodeTableName').textContent = tableName;
    document.getElementById('modalQRCode').src = generateTableQRCode(tableId);
    openModal('qrCodeModal');
}

function downloadModalQRCode() {
    if (!currentTableId) return;
    downloadQRCode(currentTableId, currentTableName);
}

function downloadQRCode(tableId, tableName) {
    const qrUrl = generateTableQRCode(tableId);
    const link = document.createElement('a');
    link.href = qrUrl;
    link.download = \`qr-code-\${tableName.replace(/\\s+/g, '-')}.png\`;
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    
    showNotification('QR code downloaded successfully', 'success');
}

function printQRCode() {
    if (!currentTableId) return;
    
    const qrUrl = generateTableQRCode(currentTableId);
    const printWindow = window.open('', '_blank');
    printWindow.document.write(\`
        <!DOCTYPE html>
        <html>
        <head>
            <title>QR Code - \${currentTableName}</title>
            <style>
                body { font-family: Arial, sans-serif; text-align: center; padding: 20px; }
                .qr-container { margin: 20px 0; }
                .qr-code { max-width: 300px; height: auto; }
                .table-name { font-size: 24px; font-weight: bold; margin: 20px 0; }
                .instructions { color: #666; margin: 20px 0; }
                @media print { body { margin: 0; } }
            </style>
        </head>
        <body>
            <h1>QR Code</h1>
            <div class="table-name">\${currentTableName}</div>
            <div class="qr-container">
                <img src="\${qrUrl}" alt="QR Code" class="qr-code">
            </div>
            <div class="instructions">
                Scan this QR code to access the table menu and place orders.
            </div>
        </body>
        </html>
    \`);
    printWindow.document.close();
    printWindow.print();
}

function generateTableQRCode(tableId) {
    // This would typically fetch the table data and generate QR code
    // For now, using the placeholder API
    const tableData = {
        table_id: tableId,
        timestamp: Date.now()
    };
    return \`https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=\${encodeURIComponent(JSON.stringify(tableData))}\`;
}

function confirmDeleteTable(tableId, tableName) {
    currentTableId = tableId;
    currentTableName = tableName;
    document.getElementById('deleteTableName').textContent = tableName;
    openModal('deleteTableModal');
}

function deleteTable() {
    if (!currentTableId) return;
    
    fetch('/admin/api/tables.php?id=' + currentTableId, {
        method: 'DELETE',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]').content
        }
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            showNotification('Table deleted successfully', 'success');
            location.reload();
        } else {
            showNotification(data.error || 'Failed to delete table', 'danger');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        showNotification('An error occurred while deleting table', 'danger');
    })
    .finally(() => {
        closeModal('deleteTableModal');
        currentTableId = null;
        currentTableName = null;
    });
}

function generateAllQRCodes() {
    if (!confirm('This will generate QR codes for all active tables. Continue?')) {
        return;
    }
    
    showPageLoading();
    
    // Get all active tables
    fetch('/admin/api/tables.php?active=1')
        .then(response => response.json())
        .then(data => {
            if (data.success && data.tables) {
                // Create a zip file with all QR codes
                const zip = new JSZip();
                const promises = [];
                
                data.tables.forEach(table => {
                    const qrUrl = generateTableQRCode(table.table_id);
                    const promise = fetch(qrUrl)
                        .then(response => response.blob())
                        .then(blob => {
                            const fileName = \`qr-code-\${table.table_identifier.replace(/\\s+/g, '-')}.png\`;
                            zip.file(fileName, blob);
                        });
                    promises.push(promise);
                });
                
                Promise.all(promises).then(() => {
                    zip.generateAsync({ type: 'blob' }).then(content => {
                        const link = document.createElement('a');
                        link.href = URL.createObjectURL(content);
                        link.download = \`all-qr-codes-\${new Date().toISOString().split('T')[0]}.zip\`;
                        document.body.appendChild(link);
                        link.click();
                        document.body.removeChild(link);
                        URL.revokeObjectURL(link.href);
                        
                        hidePageLoading();
                        showNotification('All QR codes downloaded successfully', 'success');
                    });
                });
            } else {
                hidePageLoading();
                showNotification('Failed to fetch tables', 'danger');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            hidePageLoading();
            showNotification('An error occurred while generating QR codes', 'danger');
        });
}

// Initialize JSZip library dynamically
function loadJSZip() {
    if (typeof JSZip === 'undefined') {
        const script = document.createElement('script');
        script.src = 'https://cdnjs.cloudflare.com/ajax/libs/jszip/3.7.1/jszip.min.js';
        document.head.appendChild(script);
    }
}

document.addEventListener('DOMContentLoaded', function() {
    loadJSZip();
});
</script>

<style>
.table-card {
    transition: transform 0.2s ease-in-out;
}

.table-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
}

.table-status {
    font-size: 0.875rem;
}

.table-info .info-number {
    font-size: 1.5rem;
    font-weight: bold;
    color: #2c3e50;
}

.table-info .info-label {
    font-size: 0.75rem;
    color: #7f8c8d;
}

.location-info {
    color: #7f8c8d;
    font-size: 0.875rem;
    margin-bottom: 10px;
}

.table-type {
    display: flex;
    align-items: center;
    gap: 5px;
    color: #7f8c8d;
    font-size: 0.875rem;
}

.qr-code-section {
    border-top: 1px solid #e9ecef;
    padding-top: 15px;
}

.qr-code-img {
    width: 100px;
    height: 100px;
    cursor: pointer;
    border: 2px solid #e9ecef;
    border-radius: 8px;
    transition: border-color 0.2s ease;
}

.qr-code-img:hover {
    border-color: #3498db;
}

.qr-code-label {
    margin-top: 5px;
    font-size: 0.75rem;
    color: #7f8c8d;
}

.qr-code-container {
    display: inline-block;
}

.qr-code-large {
    width: 300px;
    height: 300px;
    border: 2px solid #e9ecef;
    border-radius: 8px;
}

.qr-code-info {
    max-width: 400px;
    margin: 0 auto;
}

.qr-code-actions {
    display: flex;
    gap: 10px;
    justify-content: center;
    margin-top: 20px;
}

@media (max-width: 768px) {
    .table-card {
        margin-bottom: 1rem;
    }
    
    .btn-group {
        flex-direction: column;
    }
    
    .btn-group .btn {
        border-radius: 0.375rem;
        margin-bottom: 5px;
    }
    
    .qr-code-large {
        width: 250px;
        height: 250px;
    }
    
    .qr-code-actions {
        flex-direction: column;
    }
}
</style>
SCRIPT;

require_once '../includes/footer.php';
?>