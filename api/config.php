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

require_once dirname(__DIR__) . '/includes/TaskWorkflowService.php';

/**
 * Get PDO Database Connection
 * Returns the active PDO instance (MySQL with SQLite resilient fallback)
 */
function getDBConnection() {
    return TaskWorkflowService::getDB();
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
    // Default testing session if Member 1 auth session is not yet initialized
    if (!isset($_SESSION['user_id'])) {
        $_SESSION['user_id'] = 'FAC-02';
        $_SESSION['user_role'] = 'faculty';
        $_SESSION['user_name'] = 'Dr. S. Anitha';
        $_SESSION['user_email'] = 'anitha.cse@institution.edu';
        $_SESSION['user_designation'] = 'Associate Professor';
    }

    return [
        'id'          => $_SESSION['user_id'],
        'role'        => $_SESSION['user_role'], // 'hod', 'faculty', 'admin'
        'name'        => $_SESSION['user_name'],
        'email'       => $_SESSION['user_email'] ?? 'faculty@institution.edu',
        'designation' => $_SESSION['user_designation'] ?? 'Faculty'
    ];
}

/**
 * Require Authenticated User
 */
function requireAuth() {
    $user = getCurrentUser();
    if (empty($user['id'])) {
        sendJsonResponse(['error' => 'Unauthorized. Please log in.'], 401);
    }
    return $user;
}
