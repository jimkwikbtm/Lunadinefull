<?php
require_once '../includes/security.php';

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Log logout activity
if (isset($_SESSION['admin_user_id'])) {
    logActivity('LOGOUT', 'User logged out manually');
}

// Logout user
security()->logout();

// Clear all session data
$_SESSION = [];

// Destroy session
session_destroy();

// Clear session cookie
if (isset($_COOKIE[session_name()])) {
    setcookie(session_name(), '', time() - 3600, '/');
}

// Redirect to login page with success message
header('Location: /admin/?logout=success');
exit();
?>