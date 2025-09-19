<?php
session_start();
require_once '../config/config.php';
require_once '../database/init.php';

// Check if user is already logged in
if (isset($_SESSION['admin_user_id'])) {
    header('Location: dashboard/');
    exit();
}

// Handle login form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');
    
    if (empty($username) || empty($password)) {
        $error = 'Please enter both username and password';
    } else {
        try {
            $pdo = new PDO("sqlite:../database/restaurant.db");
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            
            $stmt = $pdo->prepare("SELECT u.*, r.role_name, r.permissions, r.hierarchy_level 
                                 FROM Users u 
                                 JOIN Roles r ON u.role_id = r.role_id 
                                 WHERE u.username = ? AND u.is_active = 1");
            $stmt->execute([$username]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($user && password_verify($password, $user['password_hash'])) {
                // Check if account is locked
                if ($user['account_locked_until'] && strtotime($user['account_locked_until']) > time()) {
                    $error = 'Account is temporarily locked. Please try again later.';
                } else {
                    // Reset failed login attempts
                    $stmt = $pdo->prepare("UPDATE Users SET failed_login_attempts = 0, account_locked_until = NULL, last_login = CURRENT_TIMESTAMP WHERE user_id = ?");
                    $stmt->execute([$user['user_id']]);
                    
                    // Create session
                    $_SESSION['admin_user_id'] = $user['user_id'];
                    $_SESSION['admin_username'] = $user['username'];
                    $_SESSION['admin_role'] = $user['role_name'];
                    $_SESSION['admin_permissions'] = json_decode($user['permissions'], true);
                    $_SESSION['admin_hierarchy_level'] = $user['hierarchy_level'];
                    $_SESSION['admin_branch_id'] = $user['branch_id'];
                    
                    // Log login
                    $stmt = $pdo->prepare("INSERT INTO AdminLogs (user_id, action, ip_address, user_agent) VALUES (?, 'LOGIN', ?, ?)");
                    $stmt->execute([$user['user_id'], $_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_USER_AGENT']]);
                    
                    header('Location: dashboard/');
                    exit();
                }
            } else {
                // Increment failed login attempts
                $stmt = $pdo->prepare("UPDATE Users SET failed_login_attempts = failed_login_attempts + 1 WHERE username = ?");
                $stmt->execute([$username]);
                
                // Lock account after 5 failed attempts
                $stmt = $pdo->prepare("SELECT failed_login_attempts FROM Users WHERE username = ?");
                $stmt->execute([$username]);
                $attempts = $stmt->fetchColumn();
                
                if ($attempts >= 5) {
                    $lock_time = date('Y-m-d H:i:s', strtotime('+30 minutes'));
                    $stmt = $pdo->prepare("UPDATE Users SET account_locked_until = ? WHERE username = ?");
                    $stmt->execute([$lock_time, $username]);
                    $error = 'Account locked due to too many failed attempts. Please try again in 30 minutes.';
                } else {
                    $error = 'Invalid username or password';
                }
            }
        } catch (PDOException $e) {
            $error = 'Database error occurred';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Lunadine Admin Panel</title>
    <link rel="stylesheet" href="/admin/assets/css/admin.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body class="login-page">
    <div class="login-container">
        <div class="login-card">
            <div class="login-header">
                <div class="logo">
                    <i class="fas fa-moon"></i>
                    <h1>Lunadine</h1>
                </div>
                <p>Admin Panel Login</p>
            </div>
            
            <?php if (isset($error)): ?>
                <div class="alert alert-danger">
                    <i class="fas fa-exclamation-triangle"></i>
                    <?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>
            
            <form method="POST" class="login-form">
                <div class="form-group">
                    <label for="username">Username</label>
                    <div class="input-group">
                        <i class="fas fa-user"></i>
                        <input type="text" id="username" name="username" required autocomplete="username">
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="password">Password</label>
                    <div class="input-group">
                        <i class="fas fa-lock"></i>
                        <input type="password" id="password" name="password" required autocomplete="current-password">
                        <button type="button" class="toggle-password" onclick="togglePassword()">
                            <i class="fas fa-eye"></i>
                        </button>
                    </div>
                </div>
                
                <div class="form-group remember-me">
                    <label class="checkbox-label">
                        <input type="checkbox" name="remember">
                        <span class="checkmark"></span>
                        Remember me
                    </label>
                </div>
                
                <button type="submit" class="btn btn-primary btn-block">
                    <i class="fas fa-sign-in-alt"></i>
                    Sign In
                </button>
            </form>
            
            <div class="login-footer">
                <a href="#" class="forgot-password">Forgot Password?</a>
                <div class="version">
                    v1.0.0
                </div>
            </div>
        </div>
    </div>
    
    <script>
        function togglePassword() {
            const passwordInput = document.getElementById('password');
            const toggleIcon = document.querySelector('.toggle-password i');
            
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                toggleIcon.classList.remove('fa-eye');
                toggleIcon.classList.add('fa-eye-slash');
            } else {
                passwordInput.type = 'password';
                toggleIcon.classList.remove('fa-eye-slash');
                toggleIcon.classList.add('fa-eye');
            }
        }
        
        // Auto-focus username field
        document.addEventListener('DOMContentLoaded', function() {
            document.getElementById('username').focus();
        });
    </script>
</body>
</html>