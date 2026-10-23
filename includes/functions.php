<?php
/**
 * CSE Department TaskHub - Reusable Helpers
 * 
 * PHP version 8.2+
 * Contains sanitization, CSRF tokens, flash messages, URL routing,
 * date/time formatting, badge generators, activity logging and notifications.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/config.php';
require_once __DIR__ . '/db.php';

// -----------------------------------------------------------------------------
// 0. Session Safety
// -----------------------------------------------------------------------------

if (!function_exists('ensure_session_started')) {
    /**
     * Ensure a secure PHP session is active before accessing session variables.
     */
    function ensure_session_started(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            if (!headers_sent()) {
                $isSecure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
                session_set_cookie_params([
                    'lifetime' => 0,
                    'path'     => '/',
                    'domain'   => '',
                    'secure'   => $isSecure,
                    'httponly' => true,
                    'samesite' => 'Lax'
                ]);
            }
            @session_start();
        }
    }
}

// -----------------------------------------------------------------------------
// 1. Sanitization & Escaping
// -----------------------------------------------------------------------------

/**
 * Escape output for safe HTML display (prevents XSS)
 */
function e(mixed $value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Sanitize raw string input (trims whitespace and strips null bytes)
 */
function sanitize_input(mixed $input): string
{
    if (is_array($input)) {
        return '';
    }
    return trim(str_replace("\0", '', (string)($input ?? '')));
}

// -----------------------------------------------------------------------------
// 2. CSRF Protection
// -----------------------------------------------------------------------------

/**
 * Generates or retrieves the active CSRF token for the user session
 */
function csrf_token(): string
{
    ensure_session_started();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Generates a hidden HTML form input containing the CSRF token
 */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/**
 * Validates the submitted CSRF token using timing-attack safe comparison
 */
function validate_csrf_token(?string $token): bool
{
    ensure_session_started();
    if (empty($token) || empty($_SESSION['csrf_token'])) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

// -----------------------------------------------------------------------------
// 3. Flash Messaging (Bootstrap 5 compatible)
// -----------------------------------------------------------------------------

/**
 * Set a flash message for the next request
 * 
 * @param string $type success|danger|warning|info
 * @param string $message
 */
function set_flash(string $type, string $message): void
{
    ensure_session_started();
    $_SESSION['flash_messages'][] = [
        'type'    => in_array($type, ['success', 'danger', 'warning', 'info', 'primary']) ? $type : 'info',
        'message' => $message
    ];
}

/**
 * Retrieve and clear all flash messages
 * 
 * @return array<int, array{type: string, message: string}>
 */
function get_flashes(): array
{
    ensure_session_started();
    $flashes = $_SESSION['flash_messages'] ?? [];
    unset($_SESSION['flash_messages']);
    return $flashes;
}

/**
 * Check if there are any flash messages
 */
function has_flash(?string $type = null): bool
{
    ensure_session_started();
    if (empty($_SESSION['flash_messages'])) {
        return false;
    }
    if ($type === null) {
        return true;
    }
    foreach ($_SESSION['flash_messages'] as $flash) {
        if ($flash['type'] === $type) {
            return true;
        }
    }
    return false;
}

/**
 * Render all queued flash messages as Bootstrap 5 alert components
 */
function render_flash_messages(): string
{
    $flashes = get_flashes();
    if (empty($flashes)) {
        return '';
    }

    $html = '<div class="flash-messages-container mb-3" aria-live="polite">';
    foreach ($flashes as $flash) {
        $type = e($flash['type']);
        $msg = e($flash['message']);
        $html .= <<<HTML
        <div class="alert alert-{$type} alert-dismissible fade show shadow-sm" role="alert">
            <div class="d-flex align-items-center">
                <div>{$msg}</div>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
HTML;
    }
    $html .= '</div>';
    return $html;
}

// -----------------------------------------------------------------------------
// 4. URL & Routing Helpers
// -----------------------------------------------------------------------------

/**
 * Build an absolute application URL
 */
function base_url(string $path = ''): string
{
    $base = rtrim(APP_URL, '/');
    $cleanPath = ltrim($path, '/');
    return $cleanPath === '' ? $base : $base . '/' . $cleanPath;
}

/**
 * Build a full qualified HTTP/HTTPS application URL (for emails, SMS, external redirects)
 */
function full_url(string $path = ''): string
{
    $base = defined('APP_BASE_URL') ? rtrim(APP_BASE_URL, '/') : 'http://localhost/CSEDepartmentTaskHub';
    $cleanPath = ltrim($path, '/');
    return $cleanPath === '' ? $base : $base . '/' . $cleanPath;
}

/**
 * Build an asset URL (CSS, JS, images)
 */
function asset_url(string $path = ''): string
{
    return base_url('assets/' . ltrim($path, '/'));
}

/**
 * Safe HTTP redirect with execution termination
 */
function redirect(string $path): never
{
    $target = (str_starts_with($path, 'http://') || str_starts_with($path, 'https://'))
        ? $path
        : base_url($path);

    header('Location: ' . $target);
    exit;
}

// -----------------------------------------------------------------------------
// 5. Date & Time Helpers
// -----------------------------------------------------------------------------

/**
 * Format standard MySQL datetime to readable format
 */
function format_datetime(?string $datetime, string $format = 'M d, Y h:i A'): string
{
    if (empty($datetime)) {
        return '—';
    }
    try {
        $dt = new DateTime($datetime);
        return $dt->format($format);
    } catch (Exception) {
        return e($datetime);
    }
}

/**
 * Format date only
 */
function format_date(?string $date, string $format = 'M d, Y'): string
{
    if (empty($date)) {
        return '—';
    }
    try {
        $dt = new DateTime($date);
        return $dt->format($format);
    } catch (Exception) {
        return e($date);
    }
}

/**
 * Format bytes to human-readable format (B, KB, MB, GB)
 */
function format_file_size(int $bytes): string
{
    if ($bytes <= 0) {
        return '0 B';
    }
    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    $i = (int) floor(log($bytes, 1024));
    return round($bytes / pow(1024, $i), 1) . ' ' . ($units[$i] ?? 'B');
}

/**
 * Returns human-friendly relative time (e.g. "2 hours ago", "in 3 days")
 */
function time_ago(?string $datetime): string
{
    if (empty($datetime)) {
        return '—';
    }

    try {
        $timestamp = (new DateTime($datetime))->getTimestamp();
        $diff = time() - $timestamp;

        if ($diff < 0) {
            $absDiff = abs($diff);
            if ($absDiff < 60) return 'in a few seconds';
            if ($absDiff < 3600) return 'in ' . floor($absDiff / 60) . ' mins';
            if ($absDiff < 86400) return 'in ' . floor($absDiff / 3600) . ' hours';
            return 'in ' . floor($absDiff / 86400) . ' days';
        }

        if ($diff < 60) return 'just now';
        if ($diff < 3600) return floor($diff / 60) . ' mins ago';
        if ($diff < 86400) return floor($diff / 3600) . ' hours ago';
        if ($diff < 604800) return floor($diff / 86400) . ' days ago';

        return (new DateTime($datetime))->format('M d, Y');
    } catch (Exception) {
        return e($datetime);
    }
}

// -----------------------------------------------------------------------------
// 6. UI Badges for Status, Priority, Submission Type & Review Status
// -----------------------------------------------------------------------------

/**
 * Render a colored Bootstrap badge for task priority
 */
function priority_badge(string $priority): string
{
    $map = [
        'low'    => ['bg-info-subtle text-info-emphasis border border-info-subtle', 'Low'],
        'medium' => ['bg-primary-subtle text-primary-emphasis border border-primary-subtle', 'Medium'],
        'high'   => ['bg-warning-subtle text-warning-emphasis border border-warning-subtle', 'High'],
        'urgent' => ['bg-danger-subtle text-danger-emphasis border border-danger-subtle', 'Urgent']
    ];

    $config = $map[strtolower($priority)] ?? ['bg-secondary-subtle text-secondary-emphasis', ucfirst($priority)];
    return '<span class="badge ' . $config[0] . ' px-2 py-1">' . e($config[1]) . '</span>';
}

/**
 * Render a colored Bootstrap badge for submission type (COMPLETED, PARTIAL, NOT_COMPLETED)
 */
function submission_type_badge(string $type): string
{
    $map = [
        'completed'     => ['bg-success-subtle text-success-emphasis border border-success-subtle', 'Completed'],
        'partial'       => ['bg-warning-subtle text-warning-emphasis border border-warning-subtle', 'Partial Work'],
        'not_completed' => ['bg-danger-subtle text-danger-emphasis border border-danger-subtle', 'Not Completed']
    ];

    $key = strtolower(trim($type));
    $config = $map[$key] ?? ['bg-secondary-subtle text-secondary-emphasis', strtoupper($type)];
    return '<span class="badge ' . $config[0] . ' px-2 py-1">' . e($config[1]) . '</span>';
}

/**
 * Render a colored Bootstrap badge for submission review status
 */
function review_status_badge(string $status): string
{
    $map = [
        'pending_review'    => ['bg-warning-subtle text-warning-emphasis border border-warning-subtle', 'Pending Review'],
        'approved'          => ['bg-success-subtle text-success-emphasis border border-success-subtle', 'Approved'],
        'revision_required' => ['bg-danger-subtle text-danger-emphasis border border-danger-subtle', 'Revision Required']
    ];

    $key = strtolower(trim($status));
    $config = $map[$key] ?? ['bg-secondary-subtle text-secondary-emphasis', ucwords(str_replace('_', ' ', $status))];
    return '<span class="badge ' . $config[0] . ' px-2 py-1">' . e($config[1]) . '</span>';
}

/**
 * Render a colored Bootstrap badge for general task, assignment, or account status
 */
function status_badge(string $status): string
{
    $map = [
        // Task statuses
        'draft'              => ['bg-secondary-subtle text-secondary-emphasis', 'Draft'],
        'assigned'           => ['bg-info-subtle text-info-emphasis', 'Assigned'],
        'in_progress'        => ['bg-primary-subtle text-primary-emphasis', 'In Progress'],
        'under_review'       => ['bg-warning-subtle text-warning-emphasis', 'Under Review'],
        'completed'          => ['bg-success-subtle text-success-emphasis', 'Completed'],
        'cancelled'          => ['bg-dark-subtle text-dark-emphasis', 'Cancelled'],
        // Assignment statuses
        'pending'            => ['bg-warning-subtle text-warning-emphasis', 'Pending'],
        'accepted'           => ['bg-info-subtle text-info-emphasis', 'Accepted'],
        'declined'           => ['bg-danger-subtle text-danger-emphasis', 'Declined'],
        // Submission Review statuses (legacy / unified support)
        'pending_review'     => ['bg-warning-subtle text-warning-emphasis', 'Pending Review'],
        'approved'           => ['bg-success-subtle text-success-emphasis', 'Approved'],
        'revision_required'  => ['bg-danger-subtle text-danger-emphasis', 'Revision Required'],
        // User status
        'active'             => ['bg-success-subtle text-success-emphasis', 'Active'],
        'inactive'           => ['bg-secondary-subtle text-secondary-emphasis', 'Inactive'],
        'suspended'          => ['bg-danger-subtle text-danger-emphasis', 'Suspended']
    ];

    $key = strtolower(trim($status));
    $config = $map[$key] ?? ['bg-light text-dark border', ucwords(str_replace('_', ' ', $status))];
    return '<span class="badge ' . $config[0] . ' px-2 py-1">' . e($config[1]) . '</span>';
}

// -----------------------------------------------------------------------------
// 7. Department Audit Activity Logging
// -----------------------------------------------------------------------------

/**
 * Record an action in the activity_logs table
 */
function log_activity(
    string $action,
    string $entity_type,
    ?int $entity_id = null,
    ?array $details = null,
    ?int $user_id = null
): bool {
    try {
        ensure_session_started();
        if ($user_id === null && !empty($_SESSION['user']['id'])) {
            $user_id = (int)$_SESSION['user']['id'];
        }

        $ipAddress = $_SERVER['REMOTE_ADDR'] ?? null;
        $userAgent = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255);
        $detailsJson = $details !== null ? json_encode($details, JSON_UNESCAPED_UNICODE) : null;

        $sql = "INSERT INTO activity_logs (user_id, action, entity_type, entity_id, details, ip_address, user_agent, created_at)
                VALUES (:user_id, :action, :entity_type, :entity_id, :details, :ip, :ua, NOW())";

        return db_execute($sql, [
            ':user_id'     => $user_id,
            ':action'      => $action,
            ':entity_type' => $entity_type,
            ':entity_id'   => $entity_id,
            ':details'     => $detailsJson,
            ':ip'          => $ipAddress,
            ':ua'          => $userAgent
        ]);
    } catch (Throwable $e) {
        error_log('[CSEDepartmentTaskHub] Activity log failure: ' . $e->getMessage());
        return false;
    }
}

// -----------------------------------------------------------------------------
// 8. Notification Helper
// -----------------------------------------------------------------------------

require_once __DIR__ . '/notifications.php';

/**
 * Dispatch a multi-channel notification to a user (In-App DB, SMTP Email, and SMS Gateway)
 */
function create_notification(
    int $user_id,
    string $title,
    string $message,
    string $type = 'system',
    ?string $entity_type = null,
    ?int $entity_id = null,
    array $options = []
): bool {
    try {
        $res = notify_user($user_id, $title, $message, $type, $entity_type, $entity_id, $options);
        return (bool)($res['in_app'] ?? false);
    } catch (Throwable $e) {
        error_log('[CSEDepartmentTaskHub] Notification dispatch failure: ' . $e->getMessage());
        return false;
    }
}

// -----------------------------------------------------------------------------
// 9. JSON Response Helper
// -----------------------------------------------------------------------------

/**
 * Output JSON and terminate execution
 */
function json_response(mixed $data, int $status_code = 200): never
{
    http_response_code($status_code);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}
