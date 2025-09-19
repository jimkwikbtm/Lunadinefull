<?php
require_once 'auth-check.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo isset($pageTitle) ? htmlspecialchars($pageTitle) . ' - ' : ''; ?>Lunadine Admin Panel</title>
    
    <!-- Favicon -->
    <link rel="icon" type="image/x-icon" href="/admin/assets/images/favicon.ico">
    
    <!-- CSS -->
    <link rel="stylesheet" href="/admin/assets/css/admin.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Google Charts -->
    <script type="text/javascript" src="https://www.gstatic.com/charts/loader.js"></script>
    
    <!-- CSRF Token -->
    <meta name="csrf-token" content="<?php echo csrfToken(); ?>">
    
    <!-- Additional Head Content -->
    <?php if (isset($additionalHead)): ?>
        <?php echo $additionalHead; ?>
    <?php endif; ?>
</head>
<body class="admin-layout">
    <!-- Sidebar -->
    <aside class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <a href="/admin/dashboard/" class="sidebar-logo">
                <i class="fas fa-moon"></i>
                <h3>Lunadine</h3>
            </a>
            <button class="sidebar-toggle" onclick="toggleSidebar()">
                <i class="fas fa-bars"></i>
            </button>
        </div>
        
        <nav class="sidebar-menu">
            <ul>
                <li>
                    <a href="/admin/dashboard/" class="<?php echo basename($_SERVER['PHP_SELF']) === 'index.php' && strpos($_SERVER['REQUEST_URI'], 'dashboard') !== false ? 'active' : ''; ?>">
                        <i class="fas fa-tachometer-alt"></i>
                        <span>Dashboard</span>
                    </a>
                </li>
                
                <?php if (security()->checkPermission('user_view') || security()->checkPermission('admin_full_access')): ?>
                <li>
                    <a href="/admin/users/" class="<?php echo strpos($_SERVER['REQUEST_URI'], '/users/') !== false ? 'active' : ''; ?>">
                        <i class="fas fa-users"></i>
                        <span>Users</span>
                    </a>
                </li>
                <?php endif; ?>
                
                <?php if (security()->checkPermission('role_view') || security()->checkPermission('admin_full_access')): ?>
                <li>
                    <a href="/admin/roles/" class="<?php echo strpos($_SERVER['REQUEST_URI'], '/roles/') !== false ? 'active' : ''; ?>">
                        <i class="fas fa-user-shield"></i>
                        <span>Roles</span>
                    </a>
                </li>
                <?php endif; ?>
                
                <?php if (security()->checkPermission('branch_view') || security()->checkPermission('admin_full_access')): ?>
                <li>
                    <a href="/admin/branches/" class="<?php echo strpos($_SERVER['REQUEST_URI'], '/branches/') !== false ? 'active' : ''; ?>">
                        <i class="fas fa-store"></i>
                        <span>Branches</span>
                    </a>
                </li>
                <?php endif; ?>
                
                <?php if (security()->checkPermission('menu_view') || security()->checkPermission('admin_full_access')): ?>
                <li>
                    <a href="/admin/menu/" class="<?php echo strpos($_SERVER['REQUEST_URI'], '/menu/') !== false ? 'active' : ''; ?>">
                        <i class="fas fa-utensils"></i>
                        <span>Menu</span>
                    </a>
                </li>
                <?php endif; ?>
                
                <?php if (security()->checkPermission('order_view') || security()->checkPermission('admin_full_access')): ?>
                <li>
                    <a href="/admin/orders/" class="<?php echo strpos($_SERVER['REQUEST_URI'], '/orders/') !== false ? 'active' : ''; ?>">
                        <i class="fas fa-shopping-cart"></i>
                        <span>Orders</span>
                        <?php 
                        // Get active orders count
                        $db = db();
                        $activeOrders = $db->fetch("SELECT COUNT(*) as count FROM Orders WHERE status IN ('pending', 'confirmed', 'preparing')");
                        if ($activeOrders['count'] > 0):
                        ?>
                        <span class="badge badge-danger"><?php echo $activeOrders['count']; ?></span>
                        <?php endif; ?>
                    </a>
                </li>
                <?php endif; ?>
                
                <?php if (security()->checkPermission('table_view') || security()->checkPermission('admin_full_access')): ?>
                <li>
                    <a href="/admin/tables/" class="<?php echo strpos($_SERVER['REQUEST_URI'], '/tables/') !== false ? 'active' : ''; ?>">
                        <i class="fas fa-th"></i>
                        <span>Tables</span>
                    </a>
                </li>
                <?php endif; ?>
                
                <?php if (security()->checkPermission('promotion_view') || security()->checkPermission('admin_full_access')): ?>
                <li>
                    <a href="/admin/promotions/" class="<?php echo strpos($_SERVER['REQUEST_URI'], '/promotions/') !== false ? 'active' : ''; ?>">
                        <i class="fas fa-tags"></i>
                        <span>Promotions</span>
                    </a>
                </li>
                <?php endif; ?>
                
                <?php if (security()->checkPermission('report_view') || security()->checkPermission('admin_full_access')): ?>
                <li>
                    <a href="/admin/reports/" class="<?php echo strpos($_SERVER['REQUEST_URI'], '/reports/') !== false ? 'active' : ''; ?>">
                        <i class="fas fa-chart-bar"></i>
                        <span>Reports</span>
                    </a>
                </li>
                <?php endif; ?>
                
                <?php if (security()->checkPermission('notification_view') || security()->checkPermission('admin_full_access')): ?>
                <li>
                    <a href="/admin/notifications/" class="<?php echo strpos($_SERVER['REQUEST_URI'], '/notifications/') !== false ? 'active' : ''; ?>">
                        <i class="fas fa-bell"></i>
                        <span>Notifications</span>
                    </a>
                </li>
                <?php endif; ?>
                
                <?php if (security()->checkPermission('admin_full_access')): ?>
                <li>
                    <a href="/admin/settings/" class="<?php echo strpos($_SERVER['REQUEST_URI'], '/settings/') !== false ? 'active' : ''; ?>">
                        <i class="fas fa-cog"></i>
                        <span>Settings</span>
                    </a>
                </li>
                <?php endif; ?>
            </ul>
        </nav>
        
        <div class="sidebar-footer">
            <div class="user-info">
                <div class="user-avatar">
                    <?php 
                    $initials = substr($currentUser['full_name'], 0, 1);
                    if (strpos($currentUser['full_name'], ' ') !== false) {
                        $parts = explode(' ', $currentUser['full_name']);
                        $initials = substr($parts[0], 0, 1) . substr($parts[1], 0, 1);
                    }
                    echo htmlspecialchars($initials);
                    ?>
                </div>
                <div class="user-details">
                    <h4><?php echo htmlspecialchars($currentUser['full_name']); ?></h4>
                    <p><?php echo htmlspecialchars($currentUser['role_name']); ?></p>
                </div>
            </div>
            
            <form method="POST" action="/admin/auth/logout.php">
                <input type="hidden" name="csrf_token" value="<?php echo csrfToken(); ?>">
                <button type="submit" class="logout-btn">
                    <i class="fas fa-sign-out-alt"></i>
                    Logout
                </button>
            </form>
        </div>
    </aside>
    
    <!-- Main Content -->
    <main class="main-content" id="mainContent">
        <!-- Header -->
        <header class="header">
            <div class="header-left">
                <button class="mobile-menu-toggle" onclick="toggleMobileSidebar()">
                    <i class="fas fa-bars"></i>
                </button>
                <h1 class="header-title">
                    <?php 
                    if (isset($pageTitle)) {
                        echo htmlspecialchars($pageTitle);
                    } else {
                        // Get page title from URL
                        $path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
                        $segments = explode('/', trim($path, '/'));
                        if (isset($segments[2]) && $segments[2] !== '') {
                            echo ucfirst(str_replace('-', ' ', $segments[2]));
                        } else {
                            echo 'Dashboard';
                        }
                    }
                    ?>
                </h1>
            </div>
            
            <div class="header-right">
                <?php if (security()->checkPermission('notification_view') || security()->checkPermission('admin_full_access')): ?>
                <button class="notification-btn" onclick="toggleNotificationDropdown()">
                    <i class="fas fa-bell"></i>
                    <span class="notification-badge">3</span>
                </button>
                
                <div class="notification-dropdown" style="display: none;">
                    <div class="notification-header">
                        <h4>Notifications</h4>
                        <a href="/admin/notifications/">View All</a>
                    </div>
                    <div class="notification-list">
                        <div class="notification-item unread">
                            <div class="notification-content">
                                <div class="notification-title">New Order Received</div>
                                <div class="notification-message">Order #1234 has been placed</div>
                                <div class="notification-time">2 minutes ago</div>
                            </div>
                        </div>
                        <div class="notification-item unread">
                            <div class="notification-content">
                                <div class="notification-title">Low Stock Alert</div>
                                <div class="notification-message">Beef Burger is running low</div>
                                <div class="notification-time">15 minutes ago</div>
                            </div>
                        </div>
                        <div class="notification-item">
                            <div class="notification-content">
                                <div class="notification-title">System Update</div>
                                <div class="notification-message">System maintenance scheduled</div>
                                <div class="notification-time">1 hour ago</div>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
                
                <button class="theme-toggle btn btn-light btn-sm" onclick="toggleTheme()">
                    <i class="fas fa-moon"></i>
                </button>
            </div>
        </header>
        
        <!-- Content Area -->
        <div class="content">
            <!-- Flash Messages -->
            <?php 
            $flashMessages = getFlashMessages();
            foreach ($flashMessages as $message): 
            ?>
            <div class="alert alert-<?php echo $message['type']; ?> alert-dismissible fade show" role="alert">
                <?php echo htmlspecialchars($message['message']); ?>
                <button type="button" class="close" data-dismiss="alert">
                    <span>&times;</span>
                </button>
            </div>
            <?php endforeach; ?>
            
            <!-- Page Content -->
            <?php echo $content ?? ''; ?>
        </div>
    </main>
    
    <!-- JavaScript -->
    <script src="/admin/assets/js/admin.js"></script>
    
    <!-- Additional Scripts -->
    <?php if (isset($additionalScripts)): ?>
        <?php echo $additionalScripts; ?>
    <?php endif; ?>
    
    <!-- Notification Dropdown Styles -->
    <style>
        .notification-dropdown {
            position: absolute;
            top: 100%;
            right: 0;
            background: white;
            border: 1px solid #dee2e6;
            border-radius: 8px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            width: 350px;
            max-height: 400px;
            overflow-y: auto;
            z-index: 1000;
            margin-top: 10px;
        }
        
        .notification-header {
            padding: 15px;
            border-bottom: 1px solid #dee2e6;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .notification-header h4 {
            margin: 0;
            font-size: 16px;
            color: #2c3e50;
        }
        
        .notification-header a {
            color: #3498db;
            text-decoration: none;
            font-size: 14px;
        }
        
        .notification-list {
            max-height: 300px;
            overflow-y: auto;
        }
        
        .notification-item {
            padding: 15px;
            border-bottom: 1px solid #f8f9fa;
            cursor: pointer;
            transition: background-color 0.2s;
        }
        
        .notification-item:hover {
            background-color: #f8f9fa;
        }
        
        .notification-item.unread {
            background-color: #e3f2fd;
        }
        
        .notification-item:last-child {
            border-bottom: none;
        }
        
        .notification-title {
            font-weight: 600;
            color: #2c3e50;
            margin-bottom: 5px;
        }
        
        .notification-message {
            color: #7f8c8d;
            font-size: 14px;
            margin-bottom: 5px;
        }
        
        .notification-time {
            color: #95a5a6;
            font-size: 12px;
        }
        
        .notification-empty {
            padding: 20px;
            text-align: center;
            color: #7f8c8d;
        }
        
        .keyboard-shortcuts {
            display: grid;
            gap: 10px;
        }
        
        .shortcut-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 10px;
            border-bottom: 1px solid #dee2e6;
        }
        
        .shortcut-item:last-child {
            border-bottom: none;
        }
        
        .shortcut-item kbd {
            background: #f8f9fa;
            border: 1px solid #dee2e6;
            border-radius: 4px;
            padding: 4px 8px;
            font-family: monospace;
            font-size: 12px;
        }
        
        @media (max-width: 768px) {
            .notification-dropdown {
                width: 300px;
                right: -50px;
            }
        }
    </style>
</body>
</html>