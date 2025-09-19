<?php
require_once 'security.php';

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check authentication
try {
    $currentUser = security()->checkAuthentication();
} catch (Exception $e) {
    // If authentication fails, redirect to login
    header('Location: /admin/');
    exit();
}

// Set current user in global scope for easy access
$GLOBALS['current_user'] = $currentUser;

// Verify CSRF token for POST requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    
    if (!verifyCSRF($token)) {
        header('HTTP/1.1 403 Forbidden');
        echo 'CSRF token validation failed';
        exit();
    }
}

// Check for inactivity timeout
$timeout = 30 * 60; // 30 minutes
if (isset($_SESSION['admin_last_activity']) && (time() - $_SESSION['admin_last_activity']) > $timeout) {
    security()->logout();
    header('Location: /admin/?timeout=1');
    exit();
}

// Update last activity time
$_SESSION['admin_last_activity'] = time();

// Prevent session fixation
session_regenerate_id(true);

// Set security headers
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('X-XSS-Protection: 1; mode=block');
header('Referrer-Policy: strict-origin-when-cross-origin');

// Check if user is active
if (!$currentUser['is_active']) {
    security()->logout();
    header('Location: /admin/?inactive=1');
    exit();
}

// Log page access (optional, can be disabled for performance)
if (!defined('SKIP_ACTIVITY_LOG')) {
    $currentPage = basename($_SERVER['PHP_SELF']);
    $queryParams = $_GET;
    unset($queryParams['csrf_token']); // Don't log CSRF tokens
    
    logActivity('PAGE_ACCESS', "Accessed {$currentPage}", [
        'page' => $currentPage,
        'query_params' => $queryParams,
        'method' => $_SERVER['REQUEST_METHOD']
    ]);
}
?>