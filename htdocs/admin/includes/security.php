<?php
require_once 'database.php';

class Security {
    private static $instance = null;
    private $db;
    
    private function __construct() {
        $this->db = Database::getInstance();
    }
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    public function checkAuthentication() {
        session_start();
        
        if (!isset($_SESSION['admin_user_id'])) {
            $this->redirectToLogin();
        }
        
        // Check if session is expired
        if (isset($_SESSION['admin_session_expires']) && time() > $_SESSION['admin_session_expires']) {
            $this->logout();
            $this->redirectToLogin('Session expired. Please login again.');
        }
        
        // Verify user still exists and is active
        $user = $this->db->fetch("SELECT * FROM Users WHERE user_id = ? AND is_active = 1", 
                                [$_SESSION['admin_user_id']]);
        
        if (!$user) {
            $this->logout();
            $this->redirectToLogin('User account not found or inactive.');
        }
        
        // Update session expiration
        $_SESSION['admin_session_expires'] = time() + (8 * 60 * 60); // 8 hours
        
        return $user;
    }
    
    public function checkPermission($permission) {
        if (!isset($_SESSION['admin_permissions'])) {
            return false;
        }
        
        return in_array($permission, $_SESSION['admin_permissions']) || 
               in_array('admin_full_access', $_SESSION['admin_permissions']);
    }
    
    public function checkRoleAccess($requiredRole) {
        if (!isset($_SESSION['admin_hierarchy_level'])) {
            return false;
        }
        
        // Get hierarchy level of required role
        $role = $this->db->fetch("SELECT hierarchy_level FROM Roles WHERE role_name = ?", [$requiredRole]);
        
        if (!$role) {
            return false;
        }
        
        return $_SESSION['admin_hierarchy_level'] >= $role['hierarchy_level'];
    }
    
    public function checkBranchAccess($branchId) {
        // Admin can access all branches
        if ($this->checkPermission('admin_full_access')) {
            return true;
        }
        
        // Users can only access their assigned branch
        if (isset($_SESSION['admin_branch_id'])) {
            return $_SESSION['admin_branch_id'] == $branchId || $_SESSION['admin_branch_id'] === null;
        }
        
        return false;
    }
    
    public function requirePermission($permission) {
        if (!$this->checkPermission($permission)) {
            $this->forbidden('You do not have permission to access this resource.');
        }
    }
    
    public function requireRoleAccess($requiredRole) {
        if (!$this->checkRoleAccess($requiredRole)) {
            $this->forbidden('You do not have the required role to access this resource.');
        }
    }
    
    public function requireBranchAccess($branchId) {
        if (!$this->checkBranchAccess($branchId)) {
            $this->forbidden('You do not have access to this branch.');
        }
    }
    
    public function login($username, $password) {
        $user = $this->db->fetch("SELECT u.*, r.role_name, r.permissions, r.hierarchy_level 
                                 FROM Users u 
                                 JOIN Roles r ON u.role_id = r.role_id 
                                 WHERE u.username = ? AND u.is_active = 1", 
                                 [$username]);
        
        if (!$user || !password_verify($password, $user['password_hash'])) {
            return false;
        }
        
        // Check if account is locked
        if ($user['account_locked_until'] && strtotime($user['account_locked_until']) > time()) {
            throw new Exception('Account is temporarily locked.');
        }
        
        // Reset failed login attempts
        $this->db->update('Users', [
            'failed_login_attempts' => 0,
            'account_locked_until' => null,
            'last_login' => date('Y-m-d H:i:s')
        ], 'user_id = ?', [$user['user_id']]);
        
        // Create session
        session_regenerate_id(true);
        $_SESSION['admin_user_id'] = $user['user_id'];
        $_SESSION['admin_username'] = $user['username'];
        $_SESSION['admin_role'] = $user['role_name'];
        $_SESSION['admin_permissions'] = json_decode($user['permissions'], true);
        $_SESSION['admin_hierarchy_level'] = $user['hierarchy_level'];
        $_SESSION['admin_branch_id'] = $user['branch_id'];
        $_SESSION['admin_session_expires'] = time() + (8 * 60 * 60);
        
        // Log successful login
        $this->logActivity($user['user_id'], 'LOGIN', 'User logged in successfully');
        
        return true;
    }
    
    public function logout() {
        if (isset($_SESSION['admin_user_id'])) {
            $this->logActivity($_SESSION['admin_user_id'], 'LOGOUT', 'User logged out');
        }
        
        // Destroy session
        session_unset();
        session_destroy();
        
        // Clear session cookie
        if (isset($_COOKIE[session_name()])) {
            setcookie(session_name(), '', time() - 3600, '/');
        }
    }
    
    public function logActivity($userId, $action, $description = '', $metadata = []) {
        $this->db->insert('AdminLogs', [
            'user_id' => $userId,
            'action' => $action,
            'description' => $description,
            'metadata' => json_encode($metadata),
            'ip_address' => $_SERVER['REMOTE_ADDR'],
            'user_agent' => $_SERVER['HTTP_USER_AGENT'],
            'created_at' => date('Y-m-d H:i:s')
        ]);
    }
    
    public function generateCSRFToken() {
        if (!isset($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
    
    public function verifyCSRFToken($token) {
        return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
    }
    
    public function sanitizeInput($input) {
        if (is_array($input)) {
            return array_map([$this, 'sanitizeInput'], $input);
        }
        return htmlspecialchars(trim($input), ENT_QUOTES, 'UTF-8');
    }
    
    public function validateInput($input, $rules) {
        $errors = [];
        
        foreach ($rules as $field => $rule) {
            $value = $input[$field] ?? '';
            
            if (isset($rule['required']) && $rule['required'] && empty($value)) {
                $errors[$field] = $rule['message'] ?? ucfirst(str_replace('_', ' ', $field)) . ' is required';
                continue;
            }
            
            if (!empty($value)) {
                if (isset($rule['min_length']) && strlen($value) < $rule['min_length']) {
                    $errors[$field] = $rule['message'] ?? ucfirst(str_replace('_', ' ', $field)) . ' must be at least ' . $rule['min_length'] . ' characters';
                }
                
                if (isset($rule['max_length']) && strlen($value) > $rule['max_length']) {
                    $errors[$field] = $rule['message'] ?? ucfirst(str_replace('_', ' ', $field)) . ' must not exceed ' . $rule['max_length'] . ' characters';
                }
                
                if (isset($rule['email']) && $rule['email'] && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                    $errors[$field] = $rule['message'] ?? 'Please enter a valid email address';
                }
                
                if (isset($rule['pattern']) && !preg_match($rule['pattern'], $value)) {
                    $errors[$field] = $rule['message'] ?? ucfirst(str_replace('_', ' ', $field)) . ' format is invalid';
                }
            }
        }
        
        return $errors;
    }
    
    public function rateLimit($key, $limit = 5, $window = 300) {
        $cacheKey = "rate_limit_{$key}";
        $current = time();
        
        if (!isset($_SESSION[$cacheKey])) {
            $_SESSION[$cacheKey] = [];
        }
        
        // Clean old entries
        $_SESSION[$cacheKey] = array_filter($_SESSION[$cacheKey], function($timestamp) use ($current, $window) {
            return ($current - $timestamp) < $window;
        });
        
        if (count($_SESSION[$cacheKey]) >= $limit) {
            return false;
        }
        
        $_SESSION[$cacheKey][] = $current;
        return true;
    }
    
    private function redirectToLogin($message = '') {
        if ($message) {
            $_SESSION['login_error'] = $message;
        }
        header('Location: /admin/');
        exit();
    }
    
    private function forbidden($message = 'Access Forbidden') {
        header('HTTP/1.1 403 Forbidden');
        echo '<h1>403 Forbidden</h1>';
        echo '<p>' . htmlspecialchars($message) . '</p>';
        exit();
    }
}

// Global security functions
function security() {
    return Security::getInstance();
}

function requireAuth() {
    return security()->checkAuthentication();
}

function requirePermission($permission) {
    security()->requirePermission($permission);
}

function requireRole($role) {
    security()->requireRoleAccess($role);
}

function requireBranch($branchId) {
    security()->requireBranchAccess($branchId);
}

function csrfToken() {
    return security()->generateCSRFToken();
}

function verifyCSRF($token) {
    return security()->verifyCSRFToken($token);
}

function logActivity($action, $description = '', $metadata = []) {
    if (isset($_SESSION['admin_user_id'])) {
        security()->logActivity($_SESSION['admin_user_id'], $action, $description, $metadata);
    }
}

function sanitize($input) {
    return security()->sanitizeInput($input);
}

function validate($input, $rules) {
    return security()->validateInput($input, $rules);
}

function rateLimit($key, $limit = 5, $window = 300) {
    return security()->rateLimit($key, $limit, $window);
}
?>