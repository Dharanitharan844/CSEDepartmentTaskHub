<?php
/**
 * CSE Department TaskHub - Authentication & Access Control Helpers
 * 
 * PHP version 8.2+
 * Explicit separation of System Access Roles (ADMIN, FACULTY, HOD) from
 * Faculty Responsibilities (Advisor, Exam Coordinator, Timetable Coordinator, etc.).
 * Includes safe session management, strict role verification without accidental
 * admin overrides, and support for faculty-free admin authentication.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/config.php';
require_once __DIR__ . '/functions.php';

if (!function_exists('ensure_session_started')) {
    /**
     * Ensure a secure PHP session is started before accessing session globals.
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

/**
 * Check if a user is currently authenticated
 */
function is_logged_in(): bool
{
    ensure_session_started();
    return !empty($_SESSION['user']['id']) && !empty($_SESSION['user']['username']);
}

/**
 * Get current authenticated user details from session
 * 
 * @return array<string, mixed>|null
 */
function current_user(): ?array
{
    ensure_session_started();
    return $_SESSION['user'] ?? null;
}

/**
 * Get current user ID
 */
function current_user_id(): ?int
{
    ensure_session_started();
    return isset($_SESSION['user']['id']) ? (int)$_SESSION['user']['id'] : null;
}

/**
 * Get the user's primary system access role (e.g. 'ADMIN', 'FACULTY', 'HOD')
 */
function current_user_system_role(): ?string
{
    ensure_session_started();
    return $_SESSION['user']['system_role'] ?? ($_SESSION['system_roles'][0] ?? null);
}

/**
 * Get all system access roles assigned to the active user
 * 
 * @return array<string>
 */
function current_user_roles(): array
{
    ensure_session_started();
    return $_SESSION['system_roles'] ?? [];
}

/**
 * Get current faculty profile data if available.
 * Returns null for system administrator accounts that do not have a faculty profile.
 * 
 * @return array<string, mixed>|null
 */
function current_faculty_profile(): ?array
{
    ensure_session_started();
    return $_SESSION['faculty_profile'] ?? null;
}

/**
 * Get all academic responsibilities assigned to the current faculty member
 * (e.g. ['ADVISOR', 'TIMETABLE_COORDINATOR'])
 * 
 * @return array<string>
 */
function current_faculty_responsibilities(): array
{
    ensure_session_started();
    return $_SESSION['faculty_responsibilities'] ?? [];
}

/**
 * Check if the active user possesses a specific system access role.
 * 
 * Strict Policy: Does NOT grant blanket access to ADMIN for non-admin routes.
 * A route requiring 'FACULTY' will only be accessible to users who hold the 'FACULTY'
 * or 'HOD' role. If an admin also needs access, the route policy must explicitly
 * declare ['ADMIN', 'FACULTY'].
 * 
 * @param string|array<string> $role
 */
function has_role(string|array $role): bool
{
    if (!is_logged_in()) {
        return false;
    }

    $userRoles = current_user_roles();
    $targets = is_array($role) ? $role : [$role];

    foreach ($targets as $t) {
        if (in_array(strtoupper(trim($t)), $userRoles, true)) {
            return true;
        }
    }

    return false;
}

/**
 * Check if the active faculty member possesses a specific departmental responsibility
 * (e.g. 'EXAM_COORDINATOR', 'TIMETABLE_COORDINATOR')
 * 
 * @param string|array<string> $responsibility
 */
function has_responsibility(string|array $responsibility): bool
{
    if (!is_logged_in()) {
        return false;
    }

    $facultyResponsibilities = current_faculty_responsibilities();
    $targets = is_array($responsibility) ? $responsibility : [$responsibility];

    foreach ($targets as $t) {
        if (in_array(strtoupper(trim($t)), $facultyResponsibilities, true)) {
            return true;
        }
    }

    return false;
}

/**
 * Quick system role helpers
 */
function is_admin(): bool
{
    return has_role('ADMIN');
}

function is_faculty(): bool
{
    return has_role('FACULTY');
}

function is_hod(): bool
{
    return has_role('HOD');
}

/**
 * Protect route: redirect to login if not authenticated
 */
function require_login(?string $redirect_to = null): void
{
    if (!is_logged_in()) {
        set_flash('warning', 'Please sign in to access this page.');
        $target = $redirect_to ?? 'login.php';
        redirect($target);
    }
}

/**
 * Protect route: require one or more explicit system access roles.
 * Routes must explicitly specify allowable roles (e.g. ['ADMIN', 'HOD']).
 * 
 * @param string|array<string> $roles
 */
function require_role(string|array $roles, ?string $redirect_to = null): void
{
    require_login($redirect_to);

    if (!has_role($roles)) {
        set_flash('danger', 'Access denied. You do not have permission to view that resource.');
        redirect($redirect_to ?? 'index.php');
    }
}

/**
 * Protect route: require one or more departmental faculty responsibilities.
 * 
 * @param string|array<string> $responsibilities
 */
function require_responsibility(string|array $responsibilities, ?string $redirect_to = null): void
{
    require_login($redirect_to);

    if (!has_responsibility($responsibilities)) {
        set_flash('danger', 'Access denied. You do not hold the required faculty responsibility.');
        redirect($redirect_to ?? 'index.php');
    }
}

/**
 * Establish authenticated user session.
 * 
 * Supports:
 * - Pure ADMIN login with no faculty profile.
 * - FACULTY and HOD login with profile and academic responsibilities.
 * 
 * @param array<string, mixed> $user Row from users table
 * @param string|array<string> $systemRoles System roles (ADMIN, FACULTY, HOD)
 * @param array<string, mixed>|null $facultyProfile Nullable faculty profile
 * @param array<string> $responsibilities Faculty responsibility codes/names
 */
function login_user(
    array $user,
    string|array $systemRoles = [],
    ?array $facultyProfile = null,
    array $responsibilities = []
): void {
    ensure_session_started();

    // Prevent session fixation
    session_regenerate_id(true);

    $rolesArray = is_array($systemRoles) ? $systemRoles : [$systemRoles];
    $normalizedRoles = array_values(array_unique(array_map('strtoupper', array_map('trim', $rolesArray))));
    $primaryRole = $normalizedRoles[0] ?? 'FACULTY';

    $_SESSION['user'] = [
        'id'          => (int)$user['id'],
        'username'    => (string)$user['username'],
        'email'       => (string)$user['email'],
        'full_name'   => (string)$user['full_name'],
        'system_role' => $primaryRole,
        'status'      => (string)($user['status'] ?? 'active')
    ];

    $_SESSION['system_roles'] = $normalizedRoles;
    $_SESSION['faculty_profile'] = $facultyProfile;
    $_SESSION['faculty_responsibilities'] = array_values(array_unique(array_map('strtoupper', array_map('trim', $responsibilities))));

    // Log the successful login in audit trail
    log_activity('login', 'user', (int)$user['id'], [
        'system_role' => $primaryRole,
        'ip'          => $_SERVER['REMOTE_ADDR'] ?? ''
    ]);
}

/**
 * Securely terminate user session
 */
function logout_user(): void
{
    ensure_session_started();

    if (is_logged_in()) {
        log_activity('logout', 'user', current_user_id());
    }

    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    session_destroy();
}

/**
 * Hash a plain password with standard bcrypt
 */
function hash_password(string $plainPassword): string
{
    return password_hash($plainPassword, PASSWORD_DEFAULT);
}

/**
 * Verify a plain password against stored hash
 */
function verify_password(string $plainPassword, string $hash): bool
{
    return password_verify($plainPassword, $hash);
}
