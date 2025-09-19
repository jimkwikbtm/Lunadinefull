<?php
require_once '../includes/header.php';

// Set page variables
$pageTitle = 'Roles Management';

// Check permissions
requirePermission('role_view');

// Get all roles
$roles = getRoles();

// Get user count for each role
$db = db();
foreach ($roles as &$role) {
    $userCount = $db->fetch("SELECT COUNT(*) as count FROM Users WHERE role_id = ? AND is_active = 1", 
                              [$role['role_id']])['count'];
    $role['user_count'] = $userCount;
    
    // Decode permissions
    $role['permissions_array'] = json_decode($role['permissions'], true) ?? [];
}

// Start output buffering
ob_start();
?>

<!-- Page Header -->
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h3 mb-0">Roles Management</h1>
        <p class="text-muted mb-0">Manage system roles and their permissions</p>
    </div>
    <?php if (security()->checkPermission('admin_full_access')): ?>
    <a href="/admin/roles/create.php" class="btn btn-primary">
        <i class="fas fa-plus"></i>
        Add New Role
    </a>
    <?php endif; ?>
</div>

<!-- Roles Grid -->
<div class="row">
    <?php foreach ($roles as $role): ?>
    <div class="col-lg-4 col-md-6 mb-4">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <div>
                    <h3 class="card-title mb-0"><?php echo htmlspecialchars($role['role_name']); ?></h3>
                    <small class="text-muted">Level: <?php echo $role['hierarchy_level']; ?></small>
                </div>
                <div class="badge badge-info">
                    <?php echo $role['user_count']; ?> user<?php echo $role['user_count'] !== 1 ? 's' : ''; ?>
                </div>
            </div>
            <div class="card-body">
                <?php if (!empty($role['description'])): ?>
                <p class="text-muted mb-3"><?php echo htmlspecialchars($role['description']); ?></p>
                <?php endif; ?>
                
                <h6 class="font-weight-semibold mb-2">Permissions:</h6>
                <div class="permissions-list mb-3">
                    <?php if (empty($role['permissions_array'])): ?>
                    <span class="text-muted">No permissions assigned</span>
                    <?php else: ?>
                    <div class="permission-badges">
                        <?php 
                        $permissionsToShow = array_slice($role['permissions_array'], 0, 8);
                        foreach ($permissionsToShow as $permission): ?>
                        <span class="badge badge-secondary badge-sm mb-1">
                            <?php echo htmlspecialchars(str_replace('_', ' ', $permission)); ?>
                        </span>
                        <?php endforeach; ?>
                        
                        <?php if (count($role['permissions_array']) > 8): ?>
                        <span class="badge badge-light badge-sm mb-1">
                            +<?php echo count($role['permissions_array']) - 8; ?> more
                        </span>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </div>
                
                <div class="role-stats">
                    <div class="row text-center">
                        <div class="col-6">
                            <div class="stat-number"><?php echo $role['user_count']; ?></div>
                            <div class="stat-label text-muted">Active Users</div>
                        </div>
                        <div class="col-6">
                            <div class="stat-number"><?php echo count($role['permissions_array']); ?></div>
                            <div class="stat-label text-muted">Permissions</div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="card-footer">
                <div class="btn-group w-100">
                    <?php if (security()->checkPermission('admin_full_access')): ?>
                    <a href="/admin/roles/edit.php?id=<?php echo $role['role_id']; ?>" 
                       class="btn btn-sm btn-outline-primary">
                        <i class="fas fa-edit"></i>
                        Edit
                    </a>
                    <a href="/admin/roles/permissions.php?id=<?php echo $role['role_id']; ?>" 
                       class="btn btn-sm btn-outline-info">
                        <i class="fas fa-key"></i>
                        Permissions
                    </a>
                    <?php if ($role['role_name'] !== 'Admin'): // Cannot delete admin role ?>
                    <button class="btn btn-sm btn-outline-danger" 
                            onclick="confirmDeleteRole(<?php echo $role['role_id']; ?>, '<?php echo addslashes(htmlspecialchars($role['role_name'])); ?>')">
                        <i class="fas fa-trash"></i>
                        Delete
                    </button>
                    <?php endif; ?>
                    <?php else: ?>
                    <a href="/admin/roles/permissions.php?id=<?php echo $role['role_id']; ?>" 
                       class="btn btn-sm btn-outline-info w-100">
                        <i class="fas fa-eye"></i>
                        View Permissions
                    </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<!-- Role Hierarchy Chart -->
<div class="card mt-4">
    <div class="card-header">
        <h3 class="card-title">Role Hierarchy</h3>
    </div>
    <div class="card-body">
        <div class="role-hierarchy">
            <?php 
            // Sort roles by hierarchy level (highest first)
            $sortedRoles = $roles;
            usort($sortedRoles, function($a, $b) {
                return $b['hierarchy_level'] - $a['hierarchy_level'];
            });
            ?>
            
            <div class="hierarchy-levels">
                <?php foreach ($sortedRoles as $role): ?>
                <div class="hierarchy-item" data-level="<?php echo $role['hierarchy_level']; ?>">
                    <div class="hierarchy-card">
                        <div class="hierarchy-icon">
                            <i class="fas fa-user-shield"></i>
                        </div>
                        <div class="hierarchy-info">
                            <div class="hierarchy-name"><?php echo htmlspecialchars($role['role_name']); ?></div>
                            <div class="hierarchy-users"><?php echo $role['user_count']; ?> users</div>
                        </div>
                        <div class="hierarchy-level">
                            Level <?php echo $role['hierarchy_level']; ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<!-- Delete Confirmation Modal -->
<div class="modal" id="deleteRoleModal">
    <div class="modal-dialog">
        <div class="modal-header">
            <h3 class="modal-title">Confirm Delete</h3>
            <button class="modal-close" onclick="closeModal('deleteRoleModal')">&times;</button>
        </div>
        <div class="modal-body">
            <p>Are you sure you want to delete the role "<span id="deleteRoleName"></span>"?</p>
            <div class="alert alert-warning">
                <i class="fas fa-exclamation-triangle"></i>
                <strong>Warning:</strong> This action cannot be undone. All users assigned to this role will need to be reassigned.
            </div>
            <div class="alert alert-danger">
                <i class="fas fa-info-circle"></i>
                This role has <span id="roleUserCount">0</span> active user(s) assigned to it.
            </div>
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary" onclick="closeModal('deleteRoleModal')">Cancel</button>
            <button class="btn btn-danger" onclick="deleteRole()">
                <i class="fas fa-trash"></i>
                Delete Role
            </button>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();

// Additional scripts
$additionalScripts = <<<SCRIPT
<script>
let roleIdToDelete = null;
let roleUserCount = 0;

function confirmDeleteRole(roleId, roleName, userCount = 0) {
    roleIdToDelete = roleId;
    roleUserCount = userCount;
    document.getElementById('deleteRoleName').textContent = roleName;
    document.getElementById('roleUserCount').textContent = userCount;
    openModal('deleteRoleModal');
}

function deleteRole() {
    if (!roleIdToDelete) return;
    
    fetch('/admin/api/roles.php?id=' + roleIdToDelete, {
        method: 'DELETE',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]').content
        }
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            showNotification('Role deleted successfully', 'success');
            location.reload();
        } else {
            showNotification(data.error || 'Failed to delete role', 'danger');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        showNotification('An error occurred while deleting role', 'danger');
    })
    .finally(() => {
        closeModal('deleteRoleModal');
        roleIdToDelete = null;
        roleUserCount = 0;
    });
}

// Initialize role hierarchy visualization
document.addEventListener('DOMContentLoaded', function() {
    const hierarchyItems = document.querySelectorAll('.hierarchy-item');
    hierarchyItems.forEach(item => {
        const level = parseInt(item.dataset.level);
        const marginLeft = (level - 1) * 40;
        item.style.marginLeft = marginLeft + 'px';
    });
});
</script>

<style>
.permissions-list {
    max-height: 120px;
    overflow-y: auto;
}

.permission-badges {
    display: flex;
    flex-wrap: wrap;
    gap: 4px;
}

.badge-sm {
    font-size: 0.75rem;
    padding: 0.25rem 0.5rem;
}

.role-stats {
    margin-top: 1rem;
    padding-top: 1rem;
    border-top: 1px solid #e9ecef;
}

.stat-number {
    font-size: 1.5rem;
    font-weight: bold;
    color: #2c3e50;
}

.stat-label {
    font-size: 0.875rem;
    color: #7f8c8d;
}

.role-hierarchy {
    padding: 20px 0;
}

.hierarchy-levels {
    position: relative;
}

.hierarchy-item {
    margin-bottom: 15px;
    transition: all 0.3s ease;
}

.hierarchy-card {
    display: flex;
    align-items: center;
    background: #f8f9fa;
    border: 1px solid #e9ecef;
    border-radius: 8px;
    padding: 15px;
    transition: all 0.3s ease;
}

.hierarchy-card:hover {
    background: #e9ecef;
    transform: translateY(-2px);
    box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
}

.hierarchy-icon {
    width: 40px;
    height: 40px;
    background: #3498db;
    color: white;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-right: 15px;
    font-size: 1.2rem;
}

.hierarchy-info {
    flex: 1;
}

.hierarchy-name {
    font-weight: 600;
    color: #2c3e50;
    margin-bottom: 2px;
}

.hierarchy-users {
    font-size: 0.875rem;
    color: #7f8c8d;
}

.hierarchy-level {
    background: #e74c3c;
    color: white;
    padding: 4px 8px;
    border-radius: 12px;
    font-size: 0.75rem;
    font-weight: 600;
}

@media (max-width: 768px) {
    .hierarchy-card {
        flex-direction: column;
        text-align: center;
    }
    
    .hierarchy-icon {
        margin-right: 0;
        margin-bottom: 10px;
    }
    
    .hierarchy-level {
        margin-top: 10px;
    }
    
    .btn-group {
        flex-direction: column;
    }
    
    .btn-group .btn {
        border-radius: 0.375rem;
        margin-bottom: 5px;
    }
}
</style>
SCRIPT;

require_once '../includes/footer.php';
?>