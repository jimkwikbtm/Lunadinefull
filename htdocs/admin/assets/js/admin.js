// Lunadine Admin Panel - JavaScript

// Global variables
let currentTheme = 'light';
let sidebarCollapsed = false;
let notifications = [];

// Initialize when DOM is loaded
document.addEventListener('DOMContentLoaded', function() {
    initializeTheme();
    initializeSidebar();
    initializeModals();
    initializeTooltips();
    initializeCharts();
    initializeNotifications();
    initializeFormValidation();
    initializeSearch();
    initializeDataTable();
    initializeKeyboardShortcuts();
    
    // Check for flash messages
    displayFlashMessages();
    
    // Initialize auto-refresh for dashboard
    if (document.querySelector('.dashboard-page')) {
        startAutoRefresh();
    }
});

// Theme Management
function initializeTheme() {
    const savedTheme = localStorage.getItem('admin_theme') || 'light';
    currentTheme = savedTheme;
    document.documentElement.setAttribute('data-theme', currentTheme);
    
    // Add theme toggle button if not exists
    if (!document.querySelector('.theme-toggle')) {
        const themeToggle = document.createElement('button');
        themeToggle.className = 'theme-toggle btn btn-light btn-sm';
        themeToggle.innerHTML = '<i class="fas fa-moon"></i>';
        themeToggle.onclick = toggleTheme;
        document.querySelector('.header-right').appendChild(themeToggle);
    }
}

function toggleTheme() {
    currentTheme = currentTheme === 'light' ? 'dark' : 'light';
    document.documentElement.setAttribute('data-theme', currentTheme);
    localStorage.setItem('admin_theme', currentTheme);
    
    const icon = document.querySelector('.theme-toggle i');
    icon.className = currentTheme === 'light' ? 'fas fa-moon' : 'fas fa-sun';
}

// Sidebar Management
function initializeSidebar() {
    const sidebar = document.querySelector('.sidebar');
    const sidebarToggle = document.querySelector('.sidebar-toggle');
    const mobileMenuToggle = document.querySelector('.mobile-menu-toggle');
    
    if (sidebarToggle) {
        sidebarToggle.addEventListener('click', toggleSidebar);
    }
    
    if (mobileMenuToggle) {
        mobileMenuToggle.addEventListener('click', toggleMobileSidebar);
    }
    
    // Close sidebar when clicking outside on mobile
    document.addEventListener('click', function(e) {
        if (window.innerWidth <= 992 && 
            sidebar && 
            sidebar.classList.contains('show') && 
            !sidebar.contains(e.target) && 
            !mobileMenuToggle.contains(e.target)) {
            sidebar.classList.remove('show');
        }
    });
}

function toggleSidebar() {
    const sidebar = document.querySelector('.sidebar');
    const mainContent = document.querySelector('.main-content');
    
    sidebarCollapsed = !sidebarCollapsed;
    
    if (sidebarCollapsed) {
        sidebar.style.width = 'var(--sidebar-collapsed-width)';
        mainContent.classList.add('expanded');
        
        // Hide text in collapsed sidebar
        document.querySelectorAll('.sidebar-menu span, .sidebar-logo h3, .user-details').forEach(el => {
            el.style.display = 'none';
        });
        
        // Center icons in collapsed sidebar
        document.querySelectorAll('.sidebar-menu i').forEach(el => {
            el.style.margin = '0';
        });
    } else {
        sidebar.style.width = 'var(--sidebar-width)';
        mainContent.classList.remove('expanded');
        
        // Show text in expanded sidebar
        setTimeout(() => {
            document.querySelectorAll('.sidebar-menu span, .sidebar-logo h3, .user-details').forEach(el => {
                el.style.display = 'block';
            });
            
            document.querySelectorAll('.sidebar-menu i').forEach(el => {
                el.style.margin = '';
            });
        }, 200);
    }
}

function toggleMobileSidebar() {
    const sidebar = document.querySelector('.sidebar');
    sidebar.classList.toggle('show');
}

// Modal Management
function initializeModals() {
    // Close modals when clicking outside
    document.addEventListener('click', function(e) {
        if (e.target.classList.contains('modal')) {
            closeModal(e.target);
        }
    });
    
    // Close modals with Escape key
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            const openModal = document.querySelector('.modal.show');
            if (openModal) {
                closeModal(openModal);
            }
        }
    });
}

function openModal(modalId) {
    const modal = document.getElementById(modalId);
    if (modal) {
        modal.classList.add('show');
        document.body.style.overflow = 'hidden';
        
        // Focus first input in modal
        const firstInput = modal.querySelector('input, textarea, select');
        if (firstInput) {
            setTimeout(() => firstInput.focus(), 100);
        }
    }
}

function closeModal(modal) {
    if (typeof modal === 'string') {
        modal = document.getElementById(modal);
    }
    
    if (modal) {
        modal.classList.remove('show');
        document.body.style.overflow = '';
        
        // Reset form if exists
        const form = modal.querySelector('form');
        if (form) {
            form.reset();
            clearFormErrors(form);
        }
    }
}

// Tooltip Management
function initializeTooltips() {
    const tooltips = document.querySelectorAll('[data-tooltip]');
    
    tooltips.forEach(tooltip => {
        tooltip.addEventListener('mouseenter', function(e) {
            showTooltip(e.target, e.target.dataset.tooltip);
        });
        
        tooltip.addEventListener('mouseleave', function() {
            hideTooltip();
        });
    });
}

function showTooltip(element, text) {
    // Remove existing tooltip
    hideTooltip();
    
    const tooltip = document.createElement('div');
    tooltip.className = 'tooltip';
    tooltip.textContent = text;
    document.body.appendChild(tooltip);
    
    const rect = element.getBoundingClientRect();
    tooltip.style.top = rect.bottom + 5 + 'px';
    tooltip.style.left = rect.left + (rect.width / 2) - (tooltip.offsetWidth / 2) + 'px';
}

function hideTooltip() {
    const tooltip = document.querySelector('.tooltip');
    if (tooltip) {
        tooltip.remove();
    }
}

// Chart Management
function initializeCharts() {
    // Load Google Charts
    if (typeof google !== 'undefined' && google.charts) {
        google.charts.load('current', {'packages':['corechart', 'bar', 'line']});
        google.charts.setOnLoadCallback(drawCharts);
    }
}

function drawCharts() {
    // Sales Chart
    const salesChart = document.getElementById('salesChart');
    if (salesChart) {
        drawSalesChart(salesChart);
    }
    
    // Order Status Chart
    const orderStatusChart = document.getElementById('orderStatusChart');
    if (orderStatusChart) {
        drawOrderStatusChart(orderStatusChart);
    }
    
    // Popular Items Chart
    const popularItemsChart = document.getElementById('popularItemsChart');
    if (popularItemsChart) {
        drawPopularItemsChart(popularItemsChart);
    }
}

function drawSalesChart(container) {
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

function drawOrderStatusChart(container) {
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

function drawPopularItemsChart(container) {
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

// Notification Management
function initializeNotifications() {
    // Load notifications
    loadNotifications();
    
    // Auto-refresh notifications
    setInterval(loadNotifications, 30000); // 30 seconds
    
    // Notification button click
    const notificationBtn = document.querySelector('.notification-btn');
    if (notificationBtn) {
        notificationBtn.addEventListener('click', toggleNotificationDropdown);
    }
    
    // Close notification dropdown when clicking outside
    document.addEventListener('click', function(e) {
        const dropdown = document.querySelector('.notification-dropdown');
        if (dropdown && !dropdown.contains(e.target) && !notificationBtn.contains(e.target)) {
            dropdown.style.display = 'none';
        }
    });
}

function loadNotifications() {
    fetch('/admin/api/notifications.php')
        .then(response => response.json())
        .then(data => {
            notifications = data.notifications || [];
            updateNotificationBadge();
            updateNotificationDropdown();
        })
        .catch(error => {
            console.error('Error loading notifications:', error);
        });
}

function updateNotificationBadge() {
    const badge = document.querySelector('.notification-badge');
    const unreadCount = notifications.filter(n => !n.is_read).length;
    
    if (badge) {
        if (unreadCount > 0) {
            badge.textContent = unreadCount > 99 ? '99+' : unreadCount;
            badge.style.display = 'block';
        } else {
            badge.style.display = 'none';
        }
    }
}

function updateNotificationDropdown() {
    const dropdown = document.querySelector('.notification-dropdown');
    if (!dropdown) return;
    
    dropdown.innerHTML = '';
    
    if (notifications.length === 0) {
        dropdown.innerHTML = '<div class="notification-empty">No notifications</div>';
        return;
    }
    
    notifications.forEach(notification => {
        const item = document.createElement('div');
        item.className = `notification-item ${notification.is_read ? 'read' : 'unread'}`;
        item.innerHTML = `
            <div class="notification-content">
                <div class="notification-title">${notification.title}</div>
                <div class="notification-message">${notification.message}</div>
                <div class="notification-time">${formatTimeAgo(notification.created_at)}</div>
            </div>
        `;
        
        if (!notification.is_read) {
            item.addEventListener('click', () => markNotificationRead(notification.id));
        }
        
        dropdown.appendChild(item);
    });
}

function toggleNotificationDropdown() {
    const dropdown = document.querySelector('.notification-dropdown');
    if (dropdown) {
        dropdown.style.display = dropdown.style.display === 'block' ? 'none' : 'block';
    }
}

function markNotificationRead(notificationId) {
    fetch('/admin/api/notifications.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
        },
        body: JSON.stringify({
            action: 'mark_read',
            notification_id: notificationId
        })
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            loadNotifications();
        }
    })
    .catch(error => {
        console.error('Error marking notification as read:', error);
    });
}

// Form Validation
function initializeFormValidation() {
    const forms = document.querySelectorAll('form[data-validate]');
    
    forms.forEach(form => {
        form.addEventListener('submit', function(e) {
            if (!validateForm(form)) {
                e.preventDefault();
            }
        });
        
        // Real-time validation
        const inputs = form.querySelectorAll('input, textarea, select');
        inputs.forEach(input => {
            input.addEventListener('blur', function() {
                validateField(input);
            });
        });
    });
}

function validateForm(form) {
    let isValid = true;
    const inputs = form.querySelectorAll('input, textarea, select');
    
    inputs.forEach(input => {
        if (!validateField(input)) {
            isValid = false;
        }
    });
    
    return isValid;
}

function validateField(field) {
    const value = field.value.trim();
    const rules = getFieldRules(field);
    let isValid = true;
    let errorMessage = '';
    
    // Clear previous error
    clearFieldError(field);
    
    // Required validation
    if (rules.required && !value) {
        errorMessage = 'This field is required';
        isValid = false;
    }
    
    // Email validation
    if (rules.email && value && !isValidEmail(value)) {
        errorMessage = 'Please enter a valid email address';
        isValid = false;
    }
    
    // Min length validation
    if (rules.minLength && value.length < rules.minLength) {
        errorMessage = `Minimum length is ${rules.minLength} characters`;
        isValid = false;
    }
    
    // Max length validation
    if (rules.maxLength && value.length > rules.maxLength) {
        errorMessage = `Maximum length is ${rules.maxLength} characters`;
        isValid = false;
    }
    
    // Pattern validation
    if (rules.pattern && value && !new RegExp(rules.pattern).test(value)) {
        errorMessage = rules.message || 'Invalid format';
        isValid = false;
    }
    
    if (!isValid) {
        showFieldError(field, errorMessage);
    }
    
    return isValid;
}

function getFieldRules(field) {
    const rules = {};
    
    if (field.hasAttribute('required')) {
        rules.required = true;
    }
    
    if (field.type === 'email') {
        rules.email = true;
    }
    
    if (field.hasAttribute('minlength')) {
        rules.minLength = parseInt(field.getAttribute('minlength'));
    }
    
    if (field.hasAttribute('maxlength')) {
        rules.maxLength = parseInt(field.getAttribute('maxlength'));
    }
    
    if (field.hasAttribute('pattern')) {
        rules.pattern = field.getAttribute('pattern');
    }
    
    if (field.dataset.message) {
        rules.message = field.dataset.message;
    }
    
    return rules;
}

function showFieldError(field, message) {
    field.classList.add('is-invalid');
    
    const errorDiv = document.createElement('div');
    errorDiv.className = 'invalid-feedback';
    errorDiv.textContent = message;
    
    field.parentNode.appendChild(errorDiv);
}

function clearFieldError(field) {
    field.classList.remove('is-invalid');
    
    const errorDiv = field.parentNode.querySelector('.invalid-feedback');
    if (errorDiv) {
        errorDiv.remove();
    }
}

function clearFormErrors(form) {
    const inputs = form.querySelectorAll('input, textarea, select');
    inputs.forEach(input => {
        clearFieldError(input);
    });
}

function isValidEmail(email) {
    const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    return emailRegex.test(email);
}

// Search Functionality
function initializeSearch() {
    const searchInputs = document.querySelectorAll('.search-input');
    
    searchInputs.forEach(input => {
        let searchTimeout;
        
        input.addEventListener('input', function() {
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(() => {
                performSearch(input);
            }, 300);
        });
    });
}

function performSearch(input) {
    const query = input.value.trim();
    const searchUrl = input.dataset.searchUrl;
    
    if (!searchUrl) return;
    
    const url = new URL(searchUrl, window.location.origin);
    url.searchParams.set('q', query);
    
    // If on a table page, filter the table
    if (input.closest('.table-actions')) {
        filterTable(query);
        return;
    }
    
    // Otherwise, redirect to search results
    window.location.href = url.toString();
}

function filterTable(query) {
    const table = document.querySelector('table');
    if (!table) return;
    
    const rows = table.querySelectorAll('tbody tr');
    
    rows.forEach(row => {
        const text = row.textContent.toLowerCase();
        const matches = text.includes(query.toLowerCase());
        row.style.display = matches ? '' : 'none';
    });
}

// Data Table Management
function initializeDataTable() {
    const tables = document.querySelectorAll('table[data-table]');
    
    tables.forEach(table => {
        makeDataTable(table);
    });
}

function makeDataTable(table) {
    const headers = table.querySelectorAll('thead th');
    const rows = table.querySelectorAll('tbody tr');
    
    // Add sorting functionality
    headers.forEach((header, index) => {
        if (header.dataset.sortable !== 'false') {
            header.style.cursor = 'pointer';
            header.addEventListener('click', () => sortTable(table, index));
        }
    });
    
    // Add pagination if needed
    const perPage = parseInt(table.dataset.perPage) || 10;
    if (rows.length > perPage) {
        addPagination(table, perPage);
    }
}

function sortTable(table, columnIndex) {
    const tbody = table.querySelector('tbody');
    const rows = Array.from(tbody.querySelectorAll('tr'));
    const isAscending = table.dataset.sortOrder !== 'asc';
    
    rows.sort((a, b) => {
        const aValue = a.cells[columnIndex].textContent.trim();
        const bValue = b.cells[columnIndex].textContent.trim();
        
        // Try to sort as numbers
        const aNum = parseFloat(aValue);
        const bNum = parseFloat(bValue);
        
        if (!isNaN(aNum) && !isNaN(bNum)) {
            return isAscending ? aNum - bNum : bNum - aNum;
        }
        
        // Sort as strings
        return isAscending ? 
            aValue.localeCompare(bValue) : 
            bValue.localeCompare(aValue);
    });
    
    // Clear tbody and append sorted rows
    tbody.innerHTML = '';
    rows.forEach(row => tbody.appendChild(row));
    
    // Update sort order
    table.dataset.sortOrder = isAscending ? 'asc' : 'desc';
    
    // Update sort indicators
    const headers = table.querySelectorAll('thead th');
    headers.forEach((header, index) => {
        header.classList.remove('sort-asc', 'sort-desc');
        if (index === columnIndex) {
            header.classList.add(isAscending ? 'sort-asc' : 'sort-desc');
        }
    });
}

function addPagination(table, perPage) {
    const tbody = table.querySelector('tbody');
    const rows = Array.from(tbody.querySelectorAll('tr'));
    const totalPages = Math.ceil(rows.length / perPage);
    
    // Hide all rows initially
    rows.forEach(row => row.style.display = 'none');
    
    // Show first page
    showPage(table, 1, perPage);
    
    // Create pagination controls
    const pagination = document.createElement('div');
    pagination.className = 'pagination';
    
    // Previous button
    const prevBtn = document.createElement('button');
    prevBtn.className = 'btn btn-sm btn-outline-primary';
    prevBtn.innerHTML = '<i class="fas fa-chevron-left"></i>';
    prevBtn.onclick = () => changePage(table, -1);
    pagination.appendChild(prevBtn);
    
    // Page numbers
    for (let i = 1; i <= totalPages; i++) {
        const pageBtn = document.createElement('button');
        pageBtn.className = 'btn btn-sm btn-outline-primary';
        pageBtn.textContent = i;
        pageBtn.onclick = () => showPage(table, i, perPage);
        pagination.appendChild(pageBtn);
    }
    
    // Next button
    const nextBtn = document.createElement('button');
    nextBtn.className = 'btn btn-sm btn-outline-primary';
    nextBtn.innerHTML = '<i class="fas fa-chevron-right"></i>';
    nextBtn.onclick = () => changePage(table, 1);
    pagination.appendChild(nextBtn);
    
    // Insert pagination after table
    table.parentNode.insertBefore(pagination, table.nextSibling);
    
    // Store pagination data
    table.dataset.currentPage = 1;
    table.dataset.totalPages = totalPages;
}

function showPage(table, pageNumber, perPage) {
    const tbody = table.querySelector('tbody');
    const rows = Array.from(tbody.querySelectorAll('tr'));
    const startIndex = (pageNumber - 1) * perPage;
    const endIndex = startIndex + perPage;
    
    // Hide all rows
    rows.forEach(row => row.style.display = 'none');
    
    // Show rows for current page
    for (let i = startIndex; i < endIndex && i < rows.length; i++) {
        rows[i].style.display = '';
    }
    
    // Update current page
    table.dataset.currentPage = pageNumber;
    
    // Update pagination buttons
    const pagination = table.nextElementSibling;
    if (pagination && pagination.classList.contains('pagination')) {
        const buttons = pagination.querySelectorAll('button');
        buttons.forEach((btn, index) => {
            if (index > 0 && index <= table.dataset.totalPages) {
                btn.classList.toggle('btn-primary', index === pageNumber);
                btn.classList.toggle('btn-outline-primary', index !== pageNumber);
            }
        });
    }
}

function changePage(table, direction) {
    const currentPage = parseInt(table.dataset.currentPage);
    const totalPages = parseInt(table.dataset.totalPages);
    const perPage = parseInt(table.dataset.perPage) || 10;
    
    const newPage = currentPage + direction;
    if (newPage >= 1 && newPage <= totalPages) {
        showPage(table, newPage, perPage);
    }
}

// Keyboard Shortcuts
function initializeKeyboardShortcuts() {
    document.addEventListener('keydown', function(e) {
        // Ctrl/Cmd + K for search
        if ((e.ctrlKey || e.metaKey) && e.key === 'k') {
            e.preventDefault();
            focusSearch();
        }
        
        // Ctrl/Cmd + / for help
        if ((e.ctrlKey || e.metaKey) && e.key === '/') {
            e.preventDefault();
            showKeyboardShortcuts();
        }
        
        // Escape to close modals and dropdowns
        if (e.key === 'Escape') {
            closeAllModals();
        }
    });
}

function focusSearch() {
    const searchInput = document.querySelector('.search-input');
    if (searchInput) {
        searchInput.focus();
        searchInput.select();
    }
}

function showKeyboardShortcuts() {
    const shortcuts = [
        { key: 'Ctrl/Cmd + K', description: 'Focus search' },
        { key: 'Ctrl/Cmd + /', description: 'Show keyboard shortcuts' },
        { key: 'Escape', description: 'Close modals and dropdowns' },
        { key: 'Ctrl/Cmd + S', description: 'Save form' },
        { key: 'Ctrl/Cmd + N', description: 'Create new item' }
    ];
    
    let modal = document.getElementById('keyboardShortcutsModal');
    if (!modal) {
        modal = createKeyboardShortcutsModal(shortcuts);
    }
    
    openModal('keyboardShortcutsModal');
}

function createKeyboardShortcutsModal(shortcuts) {
    const modal = document.createElement('div');
    modal.id = 'keyboardShortcutsModal';
    modal.className = 'modal';
    modal.innerHTML = `
        <div class="modal-dialog">
            <div class="modal-header">
                <h3 class="modal-title">Keyboard Shortcuts</h3>
                <button class="modal-close" onclick="closeModal('keyboardShortcutsModal')">&times;</button>
            </div>
            <div class="modal-body">
                <div class="keyboard-shortcuts">
                    ${shortcuts.map(shortcut => `
                        <div class="shortcut-item">
                            <kbd>${shortcut.key}</kbd>
                            <span>${shortcut.description}</span>
                        </div>
                    `).join('')}
                </div>
            </div>
        </div>
    `;
    
    document.body.appendChild(modal);
    return modal;
}

function closeAllModals() {
    const modals = document.querySelectorAll('.modal.show');
    modals.forEach(modal => closeModal(modal));
    
    // Close notification dropdown
    const dropdown = document.querySelector('.notification-dropdown');
    if (dropdown) {
        dropdown.style.display = 'none';
    }
}

// Auto-refresh for dashboard
function startAutoRefresh() {
    setInterval(() => {
        refreshDashboardStats();
    }, 30000); // 30 seconds
}

function refreshDashboardStats() {
    fetch('/admin/api/dashboard-stats.php')
        .then(response => response.json())
        .then(data => {
            updateDashboardStats(data);
        })
        .catch(error => {
            console.error('Error refreshing dashboard stats:', error);
        });
}

function updateDashboardStats(stats) {
    // Update stat cards
    Object.keys(stats).forEach(key => {
        const element = document.querySelector(`[data-stat="${key}"]`);
        if (element) {
            element.textContent = formatStatValue(stats[key], key);
        }
    });
    
    // Redraw charts
    drawCharts();
}

function formatStatValue(value, key) {
    if (key.includes('revenue') || key.includes('amount')) {
        return formatCurrency(value);
    }
    
    if (key.includes('percentage') || key.includes('rate')) {
        return value.toFixed(1) + '%';
    }
    
    return value.toLocaleString();
}

// Flash Messages
function displayFlashMessages() {
    const messages = getFlashMessages();
    
    messages.forEach(message => {
        showNotification(message.message, message.type);
    });
}

function showNotification(message, type = 'success') {
    const notification = document.createElement('div');
    notification.className = `alert alert-${type} alert-dismissible fade show`;
    notification.innerHTML = `
        ${message}
        <button type="button" class="close" data-dismiss="alert">&times;</button>
    `;
    
    const container = document.querySelector('.content') || document.body;
    container.insertBefore(notification, container.firstChild);
    
    // Auto-hide after 5 seconds
    setTimeout(() => {
        notification.classList.remove('show');
        setTimeout(() => notification.remove(), 150);
    }, 5000);
    
    // Close button functionality
    const closeBtn = notification.querySelector('.close');
    closeBtn.addEventListener('click', () => {
        notification.classList.remove('show');
        setTimeout(() => notification.remove(), 150);
    });
}

// Utility Functions
function formatCurrency(amount, currency = 'BDT') {
    return new Intl.NumberFormat('en-BD', {
        style: 'currency',
        currency: currency,
        minimumFractionDigits: 2
    }).format(amount);
}

function formatTimeAgo(dateString) {
    const date = new Date(dateString);
    const now = new Date();
    const diff = now - date;
    
    const minutes = Math.floor(diff / 60000);
    const hours = Math.floor(diff / 3600000);
    const days = Math.floor(diff / 86400000);
    
    if (minutes < 1) return 'just now';
    if (minutes < 60) return `${minutes} minute${minutes > 1 ? 's' : ''} ago`;
    if (hours < 24) return `${hours} hour${hours > 1 ? 's' : ''} ago`;
    if (days < 7) return `${days} day${days > 1 ? 's' : ''} ago`;
    
    return date.toLocaleDateString();
}

function debounce(func, wait) {
    let timeout;
    return function executedFunction(...args) {
        const later = () => {
            clearTimeout(timeout);
            func(...args);
        };
        clearTimeout(timeout);
        timeout = setTimeout(later, wait);
    };
}

function throttle(func, limit) {
    let inThrottle;
    return function() {
        const args = arguments;
        const context = this;
        if (!inThrottle) {
            func.apply(context, args);
            inThrottle = true;
            setTimeout(() => inThrottle = false, limit);
        }
    };
}

function copyToClipboard(text) {
    if (navigator.clipboard) {
        return navigator.clipboard.writeText(text);
    } else {
        // Fallback for older browsers
        const textArea = document.createElement('textarea');
        textArea.value = text;
        document.body.appendChild(textArea);
        textArea.select();
        try {
            document.execCommand('copy');
            return Promise.resolve();
        } catch (err) {
            return Promise.reject(err);
        } finally {
            document.body.removeChild(textArea);
        }
    }
}

function downloadFile(url, filename) {
    const link = document.createElement('a');
    link.href = url;
    link.download = filename;
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
}

function printElement(elementId) {
    const element = document.getElementById(elementId);
    if (!element) return;
    
    const printWindow = window.open('', '_blank');
    printWindow.document.write(`
        <!DOCTYPE html>
        <html>
        <head>
            <title>Print</title>
            <style>
                body { font-family: Arial, sans-serif; margin: 20px; }
                @media print { body { margin: 0; } }
            </style>
        </head>
        <body>
            ${element.innerHTML}
        </body>
        </html>
    `);
    printWindow.document.close();
    printWindow.print();
    printWindow.close();
}

// AJAX Helper Functions
function ajaxRequest(url, options = {}) {
    const defaultOptions = {
        method: 'GET',
        headers: {
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest'
        },
        credentials: 'same-origin'
    };
    
    const mergedOptions = { ...defaultOptions, ...options };
    
    return fetch(url, mergedOptions)
        .then(response => {
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            return response.json();
        });
}

function postRequest(url, data) {
    return ajaxRequest(url, {
        method: 'POST',
        body: JSON.stringify(data)
    });
}

function putRequest(url, data) {
    return ajaxRequest(url, {
        method: 'PUT',
        body: JSON.stringify(data)
    });
}

function deleteRequest(url) {
    return ajaxRequest(url, {
        method: 'DELETE'
    });
}

// Form Helper Functions
function serializeForm(form) {
    const formData = new FormData(form);
    const data = {};
    
    for (let [key, value] of formData.entries()) {
        if (data[key]) {
            if (Array.isArray(data[key])) {
                data[key].push(value);
            } else {
                data[key] = [data[key], value];
            }
        } else {
            data[key] = value;
        }
    }
    
    return data;
}

function resetForm(formId) {
    const form = document.getElementById(formId);
    if (form) {
        form.reset();
        clearFormErrors(form);
    }
}

// Loading States
function showLoading(element) {
    element.disabled = true;
    element.innerHTML = '<span class="loading"></span> Loading...';
}

function hideLoading(element, originalText) {
    element.disabled = false;
    element.innerHTML = originalText;
}

function showPageLoading() {
    const overlay = document.createElement('div');
    overlay.className = 'loading-overlay';
    overlay.innerHTML = '<div class="loading-spinner"></div>';
    document.body.appendChild(overlay);
}

function hidePageLoading() {
    const overlay = document.querySelector('.loading-overlay');
    if (overlay) {
        overlay.remove();
    }
}

// Confirmation Dialog
function confirmAction(message, callback) {
    if (confirm(message)) {
        callback();
    }
}

function confirmDelete(message = 'Are you sure you want to delete this item?') {
    return new Promise((resolve) => {
        if (confirm(message)) {
            resolve(true);
        } else {
            resolve(false);
        }
    });
}

// Error Handling
function handleError(error) {
    console.error('Error:', error);
    showNotification('An error occurred. Please try again.', 'danger');
}

function handleAjaxError(error) {
    console.error('AJAX Error:', error);
    if (error.status === 401) {
        // Unauthorized - redirect to login
        window.location.href = '/admin/';
    } else if (error.status === 403) {
        showNotification('You do not have permission to perform this action.', 'danger');
    } else if (error.status === 404) {
        showNotification('Resource not found.', 'danger');
    } else if (error.status === 500) {
        showNotification('Server error. Please try again later.', 'danger');
    } else {
        showNotification('An error occurred. Please try again.', 'danger');
    }
}

// Initialize tooltips for dynamically added content
function initializeTooltipsForContainer(container) {
    const tooltips = container.querySelectorAll('[data-tooltip]');
    
    tooltips.forEach(tooltip => {
        tooltip.addEventListener('mouseenter', function(e) {
            showTooltip(e.target, e.target.dataset.tooltip);
        });
        
        tooltip.addEventListener('mouseleave', function() {
            hideTooltip();
        });
    });
}

// Export functions for global use
window.admin = {
    openModal,
    closeModal,
    showNotification,
    confirmDelete,
    copyToClipboard,
    downloadFile,
    printElement,
    formatCurrency,
    formatTimeAgo,
    ajaxRequest,
    postRequest,
    putRequest,
    deleteRequest,
    serializeForm,
    resetForm,
    showLoading,
    hideLoading,
    showPageLoading,
    hidePageLoading,
    handleError,
    handleAjaxError
};