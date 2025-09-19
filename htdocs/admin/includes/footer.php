<!-- Footer Content -->
<?php if (isset($showFooter) && $showFooter): ?>
<footer class="admin-footer">
    <div class="container">
        <div class="footer-content">
            <div class="footer-left">
                <p>&copy; <?php echo date('Y'); ?> Lunadine Restaurant. All rights reserved.</p>
            </div>
            <div class="footer-right">
                <span class="version">v1.0.0</span>
                <span class="separator">|</span>
                <a href="/admin/settings/help/">Help</a>
                <span class="separator">|</span>
                <a href="/admin/settings/about/">About</a>
            </div>
        </div>
    </div>
</footer>

<style>
    .admin-footer {
        background: #2c3e50;
        color: #ecf0f1;
        padding: 20px 0;
        margin-top: auto;
    }
    
    .footer-content {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 10px;
    }
    
    .footer-left p {
        margin: 0;
        font-size: 14px;
    }
    
    .footer-right {
        display: flex;
        align-items: center;
        gap: 10px;
    }
    
    .footer-right .version {
        font-size: 12px;
        opacity: 0.8;
    }
    
    .footer-right .separator {
        opacity: 0.6;
    }
    
    .footer-right a {
        color: #ecf0f1;
        text-decoration: none;
        font-size: 14px;
        transition: color 0.2s;
    }
    
    .footer-right a:hover {
        color: #3498db;
    }
    
    @media (max-width: 768px) {
        .footer-content {
            flex-direction: column;
            text-align: center;
        }
        
        .footer-right {
            justify-content: center;
            flex-wrap: wrap;
        }
    }
</style>
<?php endif; ?>

<!-- Page Level Scripts -->
<?php if (isset($pageScripts)): ?>
    <?php echo $pageScripts; ?>
<?php endif; ?>

<!-- Debug Information (Development Only) -->
<?php if (defined('DEBUG_MODE') && DEBUG_MODE): ?>
<div class="debug-info" style="display: none;">
    <details>
        <summary>Debug Information</summary>
        <div style="background: #f8f9fa; padding: 15px; margin: 20px; border-radius: 5px; font-family: monospace; font-size: 12px;">
            <strong>Current User:</strong><br>
            ID: <?php echo $currentUser['user_id']; ?><br>
            Username: <?php echo $currentUser['username']; ?><br>
            Role: <?php echo $currentUser['role_name']; ?><br>
            Branch: <?php echo $currentUser['branch_id'] ?? 'All'; ?><br><br>
            
            <strong>Session Data:</strong><br>
            <pre><?php print_r($_SESSION); ?></pre><br>
            
            <strong>Performance:</strong><br>
            Memory Usage: <?php echo round(memory_get_usage() / 1024 / 1024, 2); ?> MB<br>
            Peak Memory: <?php echo round(memory_get_peak_usage() / 1024 / 1024, 2); ?> MB<br>
            Execution Time: <?php echo round(microtime(true) - $_SERVER['REQUEST_TIME_FLOAT'], 4); ?> seconds<br><br>
            
            <strong>Request:</strong><br>
            Method: <?php echo $_SERVER['REQUEST_METHOD']; ?><br>
            URI: <?php echo $_SERVER['REQUEST_URI']; ?><br>
            Referer: <?php echo $_SERVER['HTTP_REFERER'] ?? 'None'; ?><br>
            User Agent: <?php echo $_SERVER['HTTP_USER_AGENT']; ?><br>
        </div>
    </details>
</div>
<?php endif; ?>

<!-- Accessibility Improvements -->
<script>
    // Add skip to main content link for screen readers
    document.addEventListener('DOMContentLoaded', function() {
        const skipLink = document.createElement('a');
        skipLink.href = '#mainContent';
        skipLink.textContent = 'Skip to main content';
        skipLink.className = 'skip-link';
        skipLink.style.cssText = `
            position: absolute;
            top: -40px;
            left: 0;
            background: #2c3e50;
            color: white;
            padding: 8px;
            text-decoration: none;
            z-index: 100;
        `;
        
        skipLink.addEventListener('focus', function() {
            this.style.top = '0';
        });
        
        skipLink.addEventListener('blur', function() {
            this.style.top = '-40px';
        });
        
        document.body.insertBefore(skipLink, document.body.firstChild);
    });
    
    // Add keyboard navigation support
    document.addEventListener('keydown', function(e) {
        // Ctrl/Cmd + S to save forms
        if ((e.ctrlKey || e.metaKey) && e.key === 's') {
            e.preventDefault();
            const form = document.querySelector('form');
            if (form) {
                form.dispatchEvent(new Event('submit'));
            }
        }
    });
</script>

<!-- Error Tracking (Production Only) -->
<?php if (!defined('DEBUG_MODE') || !DEBUG_MODE): ?>
<script>
    // Simple error tracking
    window.addEventListener('error', function(e) {
        console.error('JavaScript Error:', e.error);
        
        // Send error to server (implement as needed)
        fetch('/admin/api/log-error.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                message: e.message,
                filename: e.filename,
                lineno: e.lineno,
                colno: e.colno,
                stack: e.error?.stack,
                url: window.location.href,
                user_agent: navigator.userAgent
            })
        }).catch(err => console.error('Error logging failed:', err));
    });
    
    // Unhandled promise rejection tracking
    window.addEventListener('unhandledrejection', function(e) {
        console.error('Unhandled Promise Rejection:', e.reason);
        
        fetch('/admin/api/log-error.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                message: 'Unhandled Promise Rejection: ' + e.reason,
                type: 'promise_rejection',
                url: window.location.href,
                user_agent: navigator.userAgent
            })
        }).catch(err => console.error('Error logging failed:', err));
    });
</script>
<?php endif; ?>

<!-- Performance Monitoring -->
<script>
    // Simple performance monitoring
    if ('performance' in window) {
        window.addEventListener('load', function() {
            setTimeout(function() {
                const perfData = performance.getEntriesByType('navigation')[0];
                const pageLoad = perfData.loadEventEnd - perfData.loadEventStart;
                const domLoad = perfData.domContentLoadedEventEnd - perfData.domContentLoadedEventStart;
                
                console.log('Page Load Time:', pageLoad + 'ms');
                console.log('DOM Load Time:', domLoad + 'ms');
                
                // Send performance data to server (implement as needed)
                if (pageLoad > 3000) { // Log slow pages
                    console.warn('Slow page load detected:', pageLoad + 'ms');
                }
            }, 0);
        });
    }
</script>

<!-- Service Worker Registration (for PWA support) -->
<?php if (defined('ENABLE_PWA') && ENABLE_PWA): ?>
<script>
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', function() {
            navigator.serviceWorker.register('/admin/sw.js').then(function(registration) {
                console.log('ServiceWorker registration successful with scope: ', registration.scope);
            }).catch(function(err) {
                console.log('ServiceWorker registration failed: ', err);
            });
        });
    }
</script>
<?php endif; ?>

<!-- Auto-refresh for dashboard -->
<?php if (isset($autoRefresh) && $autoRefresh): ?>
<script>
    // Auto-refresh dashboard every 30 seconds
    let autoRefreshInterval;
    
    function startAutoRefresh() {
        autoRefreshInterval = setInterval(function() {
            if (document.visibilityState === 'visible') {
                refreshDashboard();
            }
        }, 30000);
    }
    
    function stopAutoRefresh() {
        if (autoRefreshInterval) {
            clearInterval(autoRefreshInterval);
        }
    }
    
    function refreshDashboard() {
        // Only refresh if user is active
        const lastActivity = localStorage.getItem('lastActivity');
        const now = Date.now();
        
        if (!lastActivity || (now - lastActivity) < 300000) { // 5 minutes
            fetch(window.location.href, {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            })
            .then(response => response.text())
            .then(html => {
                // Update only the stats, not the entire page
                const parser = new DOMParser();
                const doc = parser.parseFromString(html, 'text/html');
                
                // Update stat cards
                const statCards = doc.querySelectorAll('.stat-value');
                document.querySelectorAll('.stat-value').forEach((card, index) => {
                    if (statCards[index]) {
                        card.textContent = statCards[index].textContent;
                    }
                });
                
                // Update charts
                if (typeof google !== 'undefined' && google.charts) {
                    google.charts.setOnLoadCallback(drawCharts);
                }
            })
            .catch(error => {
                console.error('Auto-refresh failed:', error);
            });
        }
    }
    
    // Track user activity
    document.addEventListener('mousemove', function() {
        localStorage.setItem('lastActivity', Date.now());
    });
    
    document.addEventListener('keypress', function() {
        localStorage.setItem('lastActivity', Date.now());
    });
    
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
</script>
<?php endif; ?>

<!-- Theme persistence -->
<script>
    // Load saved theme
    document.addEventListener('DOMContentLoaded', function() {
        const savedTheme = localStorage.getItem('admin_theme') || 'light';
        document.documentElement.setAttribute('data-theme', savedTheme);
        
        // Update theme toggle icon
        const themeToggle = document.querySelector('.theme-toggle i');
        if (themeToggle) {
            themeToggle.className = savedTheme === 'light' ? 'fas fa-moon' : 'fas fa-sun';
        }
    });
</script>

<!-- Print styles -->
<style>
    @media print {
        .sidebar,
        .header,
        .notification-btn,
        .theme-toggle,
        .mobile-menu-toggle,
        .btn,
        .modal,
        .alert,
        .admin-footer {
            display: none !important;
        }
        
        .main-content {
            margin-left: 0 !important;
        }
        
        .content {
            padding: 0 !important;
        }
        
        .card {
            box-shadow: none !important;
            border: 1px solid #000 !important;
            page-break-inside: avoid;
        }
        
        .table {
            border-collapse: collapse !important;
        }
        
        .table th,
        .table td {
            border: 1px solid #000 !important;
            background: white !important;
        }
        
        .stat-card {
            border: 1px solid #000 !important;
            page-break-inside: avoid;
        }
    }
</style>

<!-- Final closing tags -->
</body>
</html>