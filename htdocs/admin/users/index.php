<?php
require_once '../includes/header.php';

// Set page variables
$pageTitle = 'Users Management';

// Check permissions
requirePermission('user_view');

// Get filter parameters
$filters = [
    'role' => $_GET['role'] ?? '',
    'branch' => $_GET['branch'] ?? '',
    'search' => $_GET['search'] ?? '',
    'active' => $_GET['active'] ?? ''
];

// Get users
$users = getUsers($filters);

// Get roles for filter dropdown
$roles = getRoles();

// Get branches for filter dropdown (if admin has access)
$branches = [];
if (security()->checkPermission('admin_full_access')) {
    $branches = getBranches(['active' => true]);
} elseif ($currentUser['branch_id']) {
    $branches = [getBranchById($currentUser['branch_id'])];
}

// Start output buffering
ob_start();
?>

<!-- Page Header -->
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h3 mb-0">Users Management</h1>
        <p class="text-muted mb-0">Manage system users and their permissions</p>
    </div>
    <?php if (security()->checkPermission('user_create') || security()->checkPermission('admin_full_access')): ?>
    <a href="/admin/users/create.php" class="btn btn-primary">
        <i class="fas fa-user-plus"></i>
        Add New User
    </a>
    <?php endif; ?>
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
                                   placeholder="Search by name, username, or email">
                            <div class="input-group-append">
                                <button class="btn btn-outline-secondary" type="submit">
                                    <i class="fas fa-search"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-2">
                    <div class="form-group">
                        <label for="role">Role</label>
                        <select class="form-control" id="role" name="role">
                            <option value="">All Roles</option>
                            <?php foreach ($roles as $role): ?>
                            <option value="<?php echo htmlspecialchars($role['role_name']); ?>" 
                                    <?php echo $filters['role'] === $role['role_name'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($role['role_name']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                
                <?php if (!empty($branches)): ?>
                <div class="col-md-2">
                    <div class="form-group">
                        <label for="branch">Branch</label>
                        <select class="form-control" id="branch" name="branch">
                            <option value="">All Branches</option>
                            <?php foreach ($branches as $branch): ?>
                            <option value="<?php echo $branch['branch_id']; ?>" 
                                    <?php echo $filters['branch'] == $branch['branch_id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($branch['internal_name']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <?php endif; ?>
                
                <div class="col-md-2">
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
                                Apply Filters
                            </button>
                            <a href="/admin/users/" class="btn btn-outline-secondary">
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

<!-- Users Table -->
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h3 class="card-title">Users List</h3>
        <div class="table-actions">
            <div class="btn-group">
                <button class="btn btn-sm btn-outline-primary" onclick="exportUsers('csv')">
                    <i class="fas fa-file-csv"></i>
                    Export CSV
                </button>
                <button class="btn btn-sm btn-outline-primary" onclick="exportUsers('json')">
                    <i class="fas fa-file-code"></i>
                    Export JSON
                </button>
            </div>
        </div>
    </div>
    <div class="card-body">
        <?php if (empty($users)): ?>
        <div class="text-center py-5">
            <i class="fas fa-users fa-3x text-muted mb-3"></i>
            <h4 class="text-muted">No users found</h4>
            <p class="text-muted">Try adjusting your filters or create a new user.</p>
            <?php if (security()->checkPermission('user_create') || security()->checkPermission('admin_full_access')): ?>
            <a href="/admin/users/create.php" class="btn btn-primary">
                <i class="fas fa-user-plus"></i>
                Create User
            </a>
            <?php endif; ?>
        </div>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover" id="usersTable">
                <thead>
                    <tr>
                        <th>User</th>
                        <th>Username</th>
                        <th>Email</th>
                        <th>Role</th>
                        <?php if (!empty($branches)): ?>
                        <th>Branch</th>
                        <?php endif; ?>
                        <th>Status</th>
                        <th>Last Login</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $user): ?>
                    <tr>
                        <td>
                            <div class="d-flex align-items-center">
                                <div class="user-avatar-sm mr-2">
                                    <?php 
                                    $initials = substr($user['full_name'], 0, 1);
                                    if (strpos($user['full_name'], ' ') !== false) {
                                        $parts = explode(' ', $user['full_name']);
                                        $initials = substr($parts[0], 0, 1) . substr($parts[1], 0, 1);
                                    }
                                    ?>
                                    <div class="avatar-circle">
                                        <?php echo htmlspecialchars($initials); ?>
                                    </div>
                                </div>
                                <div>
                                    <div class="font-weight-semibold"><?php echo htmlspecialchars($user['full_name']); ?></div>
                                    <small class="text-muted">ID: <?php echo $user['user_id']; ?></small>
                                </div>
                            </div>
                        </td>
                        <td><?php echo htmlspecialchars($user['username']); ?></td>
                        <td><?php echo htmlspecialchars($user['email'] ?: 'Not set'); ?></td>
                        <td>
                            <span class="badge badge-info"><?php echo htmlspecialchars($user['role_name']); ?></span>
                        </td>
                        <?php if (!empty($branches)): ?>
                        <td><?php echo htmlspecialchars($user['branch_name'] ?: 'All Branches'); ?></td>
                        <?php endif; ?>
                        <td>
                            <?php if ($user['is_active']): ?>
                            <span class="badge badge-success">Active</span>
                            <?php else: ?>
                            <span class="badge badge-danger">Inactive</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($user['last_login']): ?>
                            <small><?php echo formatDateTime($user['last_login']); ?></small>
                            <br>
                            <small class="text-muted"><?php echo formatTimeAgo($user['last_login']); ?></small>
                            <?php else: ?>
                            <small class="text-muted">Never</small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="btn-group">
                                <?php if (security()->checkPermission('user_edit') || security()->checkPermission('admin_full_access')): ?>
                                <a href="/admin/users/edit.php?id=<?php echo $user['user_id']; ?>" 
                                   class="btn btn-sm btn-outline-primary" title="Edit">
                                    <i class="fas fa-edit"></i>
                                </a>
                                <?php endif; ?>
                                
                                <?php if (security()->checkPermission('user_delete') || security()->checkPermission('admin_full_access')): ?>
                                <?php if ($user['user_id'] != $currentUser['user_id']): ?>
                                <button class="btn btn-sm btn-outline-danger" 
                                        onclick="confirmDeleteUser(<?php echo $user['user_id']; ?>, '<?php echo addslashes(htmlspecialchars($user['full_name'])); ?>')"
                                        title="Delete">
                                    <i class="fas fa-trash"></i>
                                </button>
                                <?php endif; ?>
                                <?php endif; ?>
                                
                                <?php if ($user['is_active'] && (security()->checkPermission('user_edit') || security()->checkPermission('admin_full_access'))): ?>
                                <button class="btn btn-sm btn-outline-warning" 
                                        onclick="toggleUserStatus(<?php echo $user['user_id']; ?>, false)"
                                        title="Deactivate">
                                    <i class="fas fa-ban"></i>
                                </button>
                                <?php elseif (!$user['is_active'] && (security()->checkPermission('user_edit') || security()->checkPermission('admin_full_access'))): ?>
                                <button class="btn btn-sm btn-outline-success" 
                                        onclick="toggleUserStatus(<?php echo $user['user_id']; ?>, true)"
                                        title="Activate">
                                    <i class="fas fa-check"></i>
                                </button>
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
                Showing <?php echo count($users); ?> user<?php echo count($users) !== 1 ? 's' : ''; ?>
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

<!-- Delete Confirmation Modal -->
<div class="modal" id="deleteUserModal">
    <div class="modal-dialog">
        <div class="modal-header">
            <h3 class="modal-title">Confirm Delete</h3>
            <button class="modal-close" onclick="closeModal('deleteUserModal')">&times;</button>
        </div>
        <div class="modal-body">
            <p>Are you sure you want to delete the user "<span id="deleteUserName"></span>"?</p>
            <div class="alert alert-warning">
                <i class="fas fa-exclamation-triangle"></i>
                This action will deactivate the user account. The user will no longer be able to access the system.
            </div>
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary" onclick="closeModal('deleteUserModal')">Cancel</button>
            <button class="btn btn-danger" onclick="deleteUser()">
                <i class="fas fa-trash"></i>
                Delete User
            </button>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();

// Additional scripts
$additionalScripts = <<<SCRIPT
<script>
let userIdToDelete = null;

function confirmDeleteUser(userId, userName) {
    userIdToDelete = userId;
    document.getElementById('deleteUserName').textContent = userName;
    openModal('deleteUserModal');
}

function deleteUser() {
    if (!userIdToDelete) return;
    
    fetch('/admin/api/users.php?id=' + userIdToDelete, {
        method: 'DELETE',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]').content
        }
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            showNotification('User deleted successfully', 'success');
            location.reload();
        } else {
            showNotification(data.error || 'Failed to delete user', 'danger');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        showNotification('An error occurred while deleting user', 'danger');
    })
    .finally(() => {
        closeModal('deleteUserModal');
        userIdToDelete = null;
    });
}

function toggleUserStatus(userId, active) {
    const action = active ? 'activate' : 'deactivate';
    const message = active ? 'User activated successfully' : 'User deactivated successfully';
    
    fetch('/admin/api/users.php', {
        method: 'PUT',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]').content
        },
        body: JSON.stringify({
            user_id: userId,
            is_active: active
        })
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            showNotification(message, 'success');
            location.reload();
        } else {
            showNotification(data.error || 'Failed to update user status', 'danger');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        showNotification('An error occurred while updating user status', 'danger');
    });
}

function exportUsers(format) {
    const filters = {
        role: document.getElementById('role').value,
        branch: document.getElementById('branch').value,
        search: document.getElementById('search').value,
        active: document.getElementById('active').value
    };
    
    const queryString = new URLSearchParams(filters).toString();
    window.location.href = '/admin/api/users.php?export=' + format + '&' + queryString;
}

// Initialize data table
document.addEventListener('DOMContentLoaded', function() {
    const table = document.getElementById('usersTable');
    if (table) {
        makeDataTable(table);
    }
});
</script>

<style>
.user-avatar-sm {
    width: 40px;
    height: 40px;
}

.avatar-circle {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    background: linear-gradient(135deg, #3498db, #2980b9);
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: bold;
    font-size: 14px;
}

.btn-group .btn {
    border-radius: 0;
}

.btn-group .btn:first-child {
    border-top-left-radius: 0.375rem;
    border-bottom-left-radius: 0.375rem;
}

.btn-group .btn:last-child {
    border-top-right-radius: 0.375rem;
    border-bottom-right-radius: 0.375rem;
}

@media (max-width: 768px) {
    .table-responsive {
        border: 0;
    }
    
    .table thead {
        display: none;
    }
    
    .table tbody tr {
        display: block;
        margin-bottom: 1rem;
        border: 1px solid #dee2e6;
        border-radius: 0.375rem;
    }
    
    .table tbody td {
        display: block;
        text-align: right;
        padding: 0.5rem 1rem;
        border: none;
        border-bottom: 1px solid #f8f9fa;
    }
    
    .table tbody td:before {
        content: attr(data-label);
        float: left;
        font-weight: bold;
        text-transform: capitalize;
    }
    
    .table tbody td:last-child {
        border-bottom: none;
    }
}
</style>
SCRIPT;

require_once '../includes/footer.php';
?>