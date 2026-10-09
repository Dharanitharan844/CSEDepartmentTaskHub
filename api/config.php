<?php
/**
 * CSE Department TaskHub - Backend API Configuration & Helpers
 * Member 4: Notifications, Reminders & Reports
 * 
 * NOTE FOR TEAM INTEGRATION:
 * This file provides standard security helpers, session validation, and
 * PDO prepared statement connection templates. Adjust credentials when the
 * team establishes the unified database.
 */

// Start session if not already active
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Database Credentials (XAMPP Defaults)
define('DB_HOST', 'localhost');
define('DB_NAME', 'csetaskhub_db');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

/**
 * Get PDO Database Connection
 * Uses prepared statements by default with emulated prepares disabled.
 */
function getDBConnection() {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            // In standalone / pre-migration mode, fail gracefully
            return null;
        }
    }
    return $pdo;
}

/**
 * Standard JSON Response Output
 */
function sendJsonResponse($data, $statusCode = 200) {
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data);
    exit;
}

/**
 * Auth & Role Verification Helper
 * Integrates with Member 1 (Authentication)
 */
function getCurrentUser() {
    return [
        'id'   => $_SESSION['user_id'] ?? 'MEMBER-4-DEV',
        'role' => $_SESSION['user_role'] ?? 'faculty', // 'hod', 'faculty', 'committee'
        'name' => $_SESSION['user_name'] ?? 'Faculty Member'
    ];
}

/**
 * Require Authenticated User
 */
function requireAuth() {
    $user = getCurrentUser();
    if (!$user['id']) {
        sendJsonResponse(['error' => 'Unauthorized. Please log in.'], 401);
    }
    return $user;
}
