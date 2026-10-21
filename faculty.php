<?php
/**
 * CSE Department TaskHub - Dedicated Faculty Directory
 * 
 * PHP version 8.2+
 * Displays departmental faculty records retrieved via PDO prepared statements,
 * including academic designations, automatically generated display IDs, departmental portfolios,
 * contact details, assignment metrics, search, and filtering.
 */

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';

// Route Guard: Authentication required to protect faculty records
require_login();

$currentUser = current_user();
$currentUserId = current_user_id();
$pageTitle = 'Faculty Directory';
$activeNav = 'faculty';

// -----------------------------------------------------------------------------
// Responsibility management and faculty removal (HOD/Admin only)
// ----------------------------------------------------------------------------- 
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['create_responsibility', 'delete_responsibility', 'remove_faculty'], true)) {
    if (!is_hod() && !is_admin()) {
        set_flash('danger', 'Access denied. Only HOD/Admin can manage these records.');
        redirect('faculty.php');
    }

    if (!validate_csrf_token($_POST['csrf_token'] ?? null)) {
        set_flash('danger', 'Security verification failed. Please try again.');
        redirect('faculty.php');
    }

    $action = (string)$_POST['action'];
    try {
        $pdo = get_db_connection();

        if ($action === 'create_responsibility') {
            $displayName = trim((string)($_POST['responsibility_name'] ?? ''));

            if ($displayName === '' || mb_strlen($displayName) > 100) {
                throw new RuntimeException('Enter a responsibility name (maximum 100 characters).');
            }

            // Generate the internal code automatically from the display name.
            // Example: "Sports Coordinator" -> "SPORTS_COORDINATOR".
            $baseCode = strtoupper(trim((string)preg_replace('/[^A-Za-z0-9]+/', '_', $displayName), '_'));
            if ($baseCode === '') {
                throw new RuntimeException('Please use a name containing letters or numbers.');
            }
            $code = substr($baseCode, 0, 50);

            $checkName = $pdo->prepare('SELECT id FROM responsibilities WHERE display_name = :display_name LIMIT 1');
            $checkName->execute([':display_name' => $displayName]);
            if ($checkName->fetchColumn()) {
                throw new RuntimeException('A responsibility with this name already exists.');
            }

            // Keep codes unique if another responsibility already uses the generated code.
            $suffix = 2;
            $checkCode = $pdo->prepare('SELECT id FROM responsibilities WHERE code = :code LIMIT 1');
            while (true) {
                $checkCode->execute([':code' => $code]);
                if (!$checkCode->fetchColumn()) {
                    break;
                }
                $tail = '_' . $suffix++;
                $code = substr($baseCode, 0, 60 - strlen($tail)) . $tail;
            }

            $stmt = $pdo->prepare('INSERT INTO responsibilities (code, display_name, description) VALUES (:code, :display_name, NULL)');
            $stmt->execute([
                ':code' => $code,
                ':display_name' => $displayName,
            ]);
            log_activity('create_responsibility', 'responsibility', (int)$pdo->lastInsertId(), ['code' => $code]);
            set_flash('success', 'Departmental responsibility created successfully.');
        } elseif ($action === 'delete_responsibility') {
            $responsibilityId = (int)($_POST['responsibility_id'] ?? 0);
            if ($responsibilityId <= 0) {
                throw new RuntimeException('Invalid responsibility selected.');
            }

            $used = $pdo->prepare('SELECT COUNT(*) FROM faculty_roles WHERE responsibility_id = :id');
            $used->execute([':id' => $responsibilityId]);
            if ((int)$used->fetchColumn() > 0) {
                throw new RuntimeException('This responsibility is assigned to faculty. Remove those assignments first, then delete it.');
            }

            $stmt = $pdo->prepare('DELETE FROM responsibilities WHERE id = :id');
            $stmt->execute([':id' => $responsibilityId]);
            if ($stmt->rowCount() === 0) {
                throw new RuntimeException('Responsibility not found.');
            }
            log_activity('delete_responsibility', 'responsibility', $responsibilityId, ['deleted_by' => $currentUserId]);
            set_flash('success', 'Responsibility deleted successfully.');
        } elseif ($action === 'remove_faculty') {
            $targetUserId = (int)($_POST['target_user_id'] ?? 0);

            if ($targetUserId <= 0) {
                throw new RuntimeException('Invalid faculty account selected.');
            }
            if ($targetUserId === $currentUserId) {
                throw new RuntimeException('You cannot permanently delete your own account.');
            }

            // Lock the target account while validating and deleting it.
            $targetStmt = $pdo->prepare("
                SELECT u.id, u.full_name,
                       GROUP_CONCAT(DISTINCT UPPER(r.name)) AS role_names
                FROM users u
                LEFT JOIN user_roles ur ON ur.user_id = u.id
                LEFT JOIN roles r ON r.id = ur.role_id
                WHERE u.id = :uid
                GROUP BY u.id, u.full_name
                LIMIT 1
                FOR UPDATE
            ");
            $pdo->beginTransaction();
            $targetStmt->execute([':uid' => $targetUserId]);
            $target = $targetStmt->fetch(PDO::FETCH_ASSOC);

            if (!$target) {
                throw new RuntimeException('Faculty account not found.');
            }

            $targetRoles = array_filter(array_map(
                'trim',
                explode(',', (string)($target['role_names'] ?? ''))
            ));

            // Never delete an HOD account from the faculty directory.
            if (in_array('HOD', $targetRoles, true)) {
                throw new RuntimeException('HOD accounts cannot be deleted from the Faculty Directory.');
            }

            $profileStmt = $pdo->prepare(
                'SELECT id FROM faculty_profiles WHERE user_id = :uid LIMIT 1'
            );
            $profileStmt->execute([':uid' => $targetUserId]);
            $profileId = (int)$profileStmt->fetchColumn();

            if (!in_array('FACULTY', $targetRoles, true) && $profileId <= 0) {
                throw new RuntimeException('The selected account is not a faculty account.');
            }

            /*
             * Remove profile-owned responsibility links first. The account and
             * profile are then deleted in the same transaction. Foreign keys
             * protecting assignments, tasks, comments, submissions, or files
             * may reject the users DELETE; in that case the transaction rolls
             * back, preserving all records.
             */
            if ($profileId > 0) {
                $deleteFacultyRoles = $pdo->prepare(
                    'DELETE FROM faculty_roles WHERE faculty_id = :fid'
                );
                $deleteFacultyRoles->execute([':fid' => $profileId]);

                $deleteProfile = $pdo->prepare(
                    'DELETE FROM faculty_profiles WHERE id = :fid AND user_id = :uid'
                );
                $deleteProfile->execute([
                    ':fid' => $profileId,
                    ':uid' => $targetUserId
                ]);
            }

            // Delete role mappings, then permanently delete the account.
            $deleteUserRoles = $pdo->prepare(
                'DELETE FROM user_roles WHERE user_id = :uid'
            );
            $deleteUserRoles->execute([':uid' => $targetUserId]);

            $deleteUser = $pdo->prepare('DELETE FROM users WHERE id = :uid');
            $deleteUser->execute([':uid' => $targetUserId]);

            if ($deleteUser->rowCount() !== 1) {
                throw new RuntimeException('The account was not deleted.');
            }

            $pdo->commit();

            // Audit after commit so the audit record does not interfere with
            // the account deletion transaction.
            try {
                log_activity('delete_faculty', 'user', $targetUserId, [
                    'deleted_by' => $currentUserId,
                    'deleted_name' => (string)$target['full_name']
                ]);
            } catch (Throwable $auditError) {
                error_log('[FacultyHub] Could not write faculty deletion audit: ' . $auditError->getMessage());
            }

            set_flash('success', 'Faculty account and profile permanently deleted.');
        }
    } catch (Throwable $e) {
        if (isset($pdo) && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[FacultyHub] Admin action error: ' . $e->getMessage());
        set_flash('danger', APP_ENV === 'development' ? $e->getMessage() : 'Unable to complete the requested action. Check server logs.');
    }
    redirect('faculty.php');
}

// -----------------------------------------------------------------------------
// 1. Handle faculty creation (HOD/Admin only)
// -----------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create_faculty') {
    if (!is_hod() && !is_admin()) {
        set_flash('danger', 'Access denied. Only HOD/Admin can create faculty accounts.');
        redirect('faculty.php');
    }
    if (!validate_csrf_token($_POST['csrf_token'] ?? null)) {
        set_flash('danger', 'Security verification failed. Please try again.');
        redirect('faculty.php');
    }

    $fullName = trim((string)($_POST['full_name'] ?? ''));
    $username = trim((string)($_POST['username'] ?? ''));
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $password = (string)($_POST['password'] ?? '');
    $designation = trim((string)($_POST['designation'] ?? 'Faculty Member'));
    $department = trim((string)($_POST['department'] ?? 'Computer Science and Engineering'));
    $phone = trim((string)($_POST['phone'] ?? ''));
    $officeRoom = trim((string)($_POST['office_room'] ?? ''));
    $qualification = trim((string)($_POST['qualification'] ?? ''));
    $specialization = trim((string)($_POST['specialization'] ?? ''));
    $responsibilityIds = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['responsibility_ids'] ?? [])), fn($v) => $v > 0)));

    if ($fullName === '' || $username === '' || $email === '' || $password === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        set_flash('danger', 'Name, username, valid email and password are required.');
        redirect('faculty.php');
    }
    if (!preg_match('/^[A-Za-z0-9_.-]{3,60}$/', $username)) {
        set_flash('danger', 'Username must be 3–60 characters and contain only letters, numbers, dot, underscore or hyphen.');
        redirect('faculty.php');
    }
    if (strlen($password) < 8) {
        set_flash('danger', 'Password must contain at least 8 characters.');
        redirect('faculty.php');
    }

    try {
        $pdo = get_db_connection();
        $pdo->beginTransaction();

        $check = $pdo->prepare('SELECT id FROM users WHERE username = :username OR email = :email LIMIT 1');
        $check->execute([':username' => $username, ':email' => $email]);
        if ($check->fetchColumn()) {
            $pdo->rollBack();
            set_flash('danger', 'Username or email already exists. Please use a different one.');
            redirect('faculty.php');
        }
        $stmt = $pdo->prepare("INSERT INTO users (username, email, password_hash, full_name, status) VALUES (:username, :email, :password_hash, :full_name, 'active')");
        $stmt->execute([
            ':username' => $username,
            ':email' => $email,
            ':password_hash' => password_hash($password, PASSWORD_DEFAULT),
            ':full_name' => $fullName,
        ]);
        $newUserId = (int)$pdo->lastInsertId();

        $facultyRole = $pdo->prepare("SELECT id FROM roles WHERE name = 'FACULTY' LIMIT 1");
        $facultyRole->execute();
        $facultyRoleId = (int)$facultyRole->fetchColumn();
        if ($facultyRoleId < 1) {
            throw new RuntimeException('FACULTY system role is missing from roles table.');
        }
        $assignSystemRole = $pdo->prepare('INSERT INTO user_roles (user_id, role_id) VALUES (:user_id, :role_id)');
        $assignSystemRole->execute([':user_id' => $newUserId, ':role_id' => $facultyRoleId]);

        $profile = $pdo->prepare('INSERT INTO faculty_profiles (user_id, employee_id, designation, department, phone, office_room, qualification, specialization) VALUES (:user_id, :employee_id, :designation, :department, :phone, :office_room, :qualification, :specialization)');
        $profile->execute([
            ':user_id' => $newUserId, ':employee_id' => 'AUTO-' . $newUserId, ':designation' => $designation,
            ':department' => $department, ':phone' => ($phone !== '' ? $phone : null),
            ':office_room' => ($officeRoom !== '' ? $officeRoom : null),
            ':qualification' => ($qualification !== '' ? $qualification : null),
            ':specialization' => ($specialization !== '' ? $specialization : null),
        ]);
        $profileId = (int)$pdo->lastInsertId();

        if ($responsibilityIds) {
            $validResp = $pdo->prepare('SELECT id FROM responsibilities WHERE id = :id');
            $assignResp = $pdo->prepare('INSERT INTO faculty_roles (faculty_id, responsibility_id, academic_year, assigned_by) VALUES (:faculty_id, :responsibility_id, :academic_year, :assigned_by)');
            foreach ($responsibilityIds as $rid) {
                $validResp->execute([':id' => $rid]);
                if ($validResp->fetchColumn()) {
                    $assignResp->execute([
                        ':faculty_id' => $profileId, ':responsibility_id' => $rid,
                        ':academic_year' => date('Y') . '-' . (date('Y') + 1), ':assigned_by' => $currentUserId,
                    ]);
                }
            }
        }
        $pdo->commit();
        log_activity('create_faculty', 'user', $newUserId, ['created_by' => $currentUserId, 'employee_id' => 'AUTO-' . $newUserId]);
        set_flash('success', 'Faculty account created successfully. System access role: FACULTY.');
    } catch (Throwable $e) {
        if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
        error_log('[FacultyHub] Error creating faculty: ' . $e->getMessage());
        set_flash('danger', 'Could not create faculty account: ' . (APP_ENV === 'development' ? $e->getMessage() : 'Please check server logs.'));
    }
    redirect('faculty.php');
}

// -----------------------------------------------------------------------------
// 2. Handle profile, contact, status and responsibility updates
// -----------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_faculty') {
    if (!is_hod() && !is_admin()) {
        set_flash('danger', 'Access denied. You do not have permission to modify faculty profiles.');
        redirect('faculty.php');
    }

    $submittedCsrf = $_POST['csrf_token'] ?? null;
    if (!validate_csrf_token($submittedCsrf)) {
        set_flash('danger', 'Security verification failed (CSRF token mismatch). Please try again.');
        redirect('faculty.php');
    }

    $targetUserId = (int)($_POST['target_user_id'] ?? 0);
    $fullName     = trim((string)($_POST['full_name'] ?? ''));
    $email        = strtolower(trim((string)($_POST['email'] ?? '')));
    $responsibilityIds = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['responsibility_ids'] ?? [])), fn($v) => $v > 0)));
    $designation   = sanitize_input($_POST['designation'] ?? '');
    $department    = sanitize_input($_POST['department'] ?? 'Computer Science and Engineering');
    $phone         = sanitize_input($_POST['phone'] ?? '');
    $officeRoom    = sanitize_input($_POST['office_room'] ?? '');
    $qualification = sanitize_input($_POST['qualification'] ?? '');
    $specialization= sanitize_input($_POST['specialization'] ?? '');
    $statusInput   = sanitize_input($_POST['status'] ?? 'active');
    $status        = in_array($statusInput, ['active', 'inactive', 'suspended'], true) ? $statusInput : 'active';

    if ($targetUserId <= 0 || $fullName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        set_flash('danger', 'Please provide a valid name and email address.');
        redirect('faculty.php');
    }

    try {
        $pdo = get_db_connection();
        $pdo->beginTransaction();

        // 1. Verify target user exists
        $userCheckStmt = $pdo->prepare("SELECT id, full_name FROM users WHERE id = :uid LIMIT 1");
        $userCheckStmt->execute([':uid' => $targetUserId]);
        $targetUser = $userCheckStmt->fetch(PDO::FETCH_ASSOC);

        if (!$targetUser) {
            $pdo->rollBack();
            set_flash('danger', 'Faculty user not found.');
            redirect('faculty.php');
        }

        // Keep username/system access role unchanged; update identity fields only.
        $duplicate = $pdo->prepare('SELECT id FROM users WHERE email = :email AND id <> :uid LIMIT 1');
        $duplicate->execute([':email' => $email, ':uid' => $targetUserId]);
        if ($duplicate->fetchColumn()) {
            throw new RuntimeException('That email address is already used by another account.');
        }
        $updateUserStmt = $pdo->prepare('UPDATE users SET full_name = :full_name, email = :email, status = :status WHERE id = :uid');
        $updateUserStmt->execute([':full_name' => $fullName, ':email' => $email, ':status' => $status, ':uid' => $targetUserId]);

        // Update or insert faculty profile

        $profileCheckStmt = $pdo->prepare("SELECT id FROM faculty_profiles WHERE user_id = :uid LIMIT 1");
        $profileCheckStmt->execute([':uid' => $targetUserId]);
        $existingProfile = $profileCheckStmt->fetch(PDO::FETCH_ASSOC);

        if ($existingProfile) {
            $updateProfileStmt = $pdo->prepare("
                UPDATE faculty_profiles 
                SET designation = :desig,
                    department = :dept,
                    phone = :phone,
                    office_room = :office,
                    qualification = :qual,
                    specialization = :spec
                WHERE user_id = :uid
            ");
            $updateProfileStmt->execute([
                ':desig'  => $designation,
                ':dept'   => $department,
                ':phone'  => $phone,
                ':office' => $officeRoom,
                ':qual'   => $qualification,
                ':spec'   => $specialization,
                ':uid'    => $targetUserId
            ]);
        } else {
            $empIdDefault = 'AUTO-' . $targetUserId;
            $insertProfileStmt = $pdo->prepare("
                INSERT INTO faculty_profiles 
                    (user_id, employee_id, designation, department, phone, office_room, qualification, specialization)
                VALUES 
                    (:uid, :empid, :desig, :dept, :phone, :office, :qual, :spec)
            ");
            $insertProfileStmt->execute([
                ':uid'    => $targetUserId,
                ':empid'  => $empIdDefault,
                ':desig'  => $designation,
                ':dept'   => $department,
                ':phone'  => $phone,
                ':office' => $officeRoom,
                ':qual'   => $qualification,
                ':spec'   => $specialization
            ]);
        }

        $profileIdStmt = $pdo->prepare('SELECT id FROM faculty_profiles WHERE user_id = :uid LIMIT 1');
        $profileIdStmt->execute([':uid' => $targetUserId]);
        $profileId = (int)$profileIdStmt->fetchColumn();
        if ($profileId > 0) {
            $pdo->prepare('DELETE FROM faculty_roles WHERE faculty_id = :fid')->execute([':fid' => $profileId]);
            if ($responsibilityIds) {
                $validResp = $pdo->prepare('SELECT id FROM responsibilities WHERE id = :id');
                $assignResp = $pdo->prepare('INSERT INTO faculty_roles (faculty_id, responsibility_id, academic_year, assigned_by) VALUES (:faculty_id, :responsibility_id, :academic_year, :assigned_by)');
                foreach ($responsibilityIds as $rid) {
                    $validResp->execute([':id' => $rid]);
                    if ($validResp->fetchColumn()) {
                        $assignResp->execute([
                            ':faculty_id' => $profileId, ':responsibility_id' => $rid,
                            ':academic_year' => date('Y') . '-' . (date('Y') + 1), ':assigned_by' => $currentUserId,
                        ]);
                    }
                }
            }
        }

        $pdo->commit();

        log_activity('update_faculty_profile', 'faculty_profile', $targetUserId, [
            'updated_by'  => $currentUserId,
            'target_name' => $targetUser['full_name'],
            'status'      => $status,
            'designation' => $designation
        ]);

        set_flash('success', 'Faculty profile for ' . e($targetUser['full_name']) . ' updated successfully.');
    } catch (Throwable $e) {
        if (isset($pdo) && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[FacultyHub] Error updating faculty profile: ' . $e->getMessage());
        set_flash('danger', 'Database error while saving faculty profile: ' . (APP_ENV === 'development' ? $e->getMessage() : 'Please check server logs.'));
    }

    redirect('faculty.php');
}

// -----------------------------------------------------------------------------
// 2. Filter, Search, and Pagination Parameters
// -----------------------------------------------------------------------------
$searchQuery    = sanitize_input($_GET['q'] ?? '');
$deptFilter     = sanitize_input($_GET['dept'] ?? '');
$desigFilter    = sanitize_input($_GET['desig'] ?? '');
$statusFilter   = sanitize_input($_GET['status'] ?? 'active');
$roleFilter     = sanitize_input($_GET['role'] ?? '');
$respFilter     = sanitize_input($_GET['resp'] ?? '');
$sortBy         = sanitize_input($_GET['sort'] ?? 'facid');
$sortDir        = strtoupper(sanitize_input($_GET['dir'] ?? 'ASC')) === 'DESC' ? 'DESC' : 'ASC';

// -----------------------------------------------------------------------------
// 3. Retrieve Metrics and Filter Options
// -----------------------------------------------------------------------------
$dbError = null;
$stats = [
    'total_faculty'       => 0,
    'active_faculty'      => 0,
    'total_tasks'         => 0,
    'total_portfolios'    => 0
];
$allDepartments = [];
$allDesignations = [];
$allResponsibilities = [];
$facultyList = [];

try {
    $pdo = get_db_connection();

    // Summary Metrics
    $statRow = db_fetch_one("
        SELECT 
            COUNT(DISTINCT u.id) AS total_faculty,
            COUNT(DISTINCT CASE WHEN u.status = 'active' THEN u.id ELSE NULL END) AS active_faculty
        FROM users u
        JOIN user_roles ur ON ur.user_id = u.id
        JOIN roles r ON ur.role_id = r.id AND r.name IN ('FACULTY', 'HOD')
    ");
    if ($statRow) {
        $stats['total_faculty']  = (int)($statRow['total_faculty'] ?? 0);
        $stats['active_faculty'] = (int)($statRow['active_faculty'] ?? 0);
    }

    // Count only assignments linked to currently active tasks.
    // Completed and cancelled tasks are retained in history but are not "active".
    $taskCountRow = db_fetch_one("
        SELECT COUNT(*) AS c
        FROM task_assignments ta
        INNER JOIN tasks t ON t.id = ta.task_id
        WHERE t.status IN ('assigned', 'in_progress', 'under_review')
    ");
    $stats['total_tasks'] = (int)($taskCountRow['c'] ?? 0);

    $portfolioCountRow = db_fetch_one("SELECT COUNT(DISTINCT responsibility_id) AS c FROM faculty_roles");
    $stats['total_portfolios'] = (int)($portfolioCountRow['c'] ?? 0);

    // Filter Options
    $allDepartments = db_fetch_all("
        SELECT DISTINCT department 
        FROM faculty_profiles 
        WHERE department IS NOT NULL AND department != '' 
        ORDER BY department ASC
    ");

    $allDesignations = db_fetch_all("
        SELECT DISTINCT designation 
        FROM faculty_profiles 
        WHERE designation IS NOT NULL AND designation != '' 
        ORDER BY designation ASC
    ");

    $allResponsibilities = db_fetch_all("
        SELECT id, code, display_name 
        FROM responsibilities 
        ORDER BY display_name ASC
    ");

    // -------------------------------------------------------------------------
    // 4. Build Prepared Query for Faculty Members
    // -------------------------------------------------------------------------
    $whereClauses = ["(r.name IN ('FACULTY', 'HOD') OR fp.id IS NOT NULL)"];
    $queryParams = [];

    if ($searchQuery !== '') {
        $whereClauses[] = "(u.full_name LIKE :q1 OR fp.employee_id LIKE :q2 OR u.email LIKE :q3 OR fp.designation LIKE :q4 OR u.username LIKE :q5 OR fp.specialization LIKE :q6)";
        $queryParams[':q1'] = "%{$searchQuery}%";
        $queryParams[':q2'] = "%{$searchQuery}%";
        $queryParams[':q3'] = "%{$searchQuery}%";
        $queryParams[':q4'] = "%{$searchQuery}%";
        $queryParams[':q5'] = "%{$searchQuery}%";
        $queryParams[':q6'] = "%{$searchQuery}%";
    }

    if ($deptFilter !== '') {
        $whereClauses[] = "fp.department = :dept";
        $queryParams[':dept'] = $deptFilter;
    }

    if ($desigFilter !== '') {
        $whereClauses[] = "fp.designation = :desig";
        $queryParams[':desig'] = $desigFilter;
    }

    if ($statusFilter !== '') {
        $whereClauses[] = "u.status = :status";
        $queryParams[':status'] = $statusFilter;
    }

    if ($roleFilter !== '') {
        $whereClauses[] = "r.name = :role";
        $queryParams[':role'] = $roleFilter;
    }

    if ($respFilter !== '') {
        $whereClauses[] = "u.id IN (
            SELECT fp_sub.user_id 
            FROM faculty_profiles fp_sub
            JOIN faculty_roles fr_sub ON fr_sub.faculty_id = fp_sub.id
            JOIN responsibilities resp_sub ON fr_sub.responsibility_id = resp_sub.id
            WHERE resp_sub.code = :resp_code
        )";
        $queryParams[':resp_code'] = $respFilter;
    }

    $whereSql = implode(' AND ', $whereClauses);

    $orderSql = match ($sortBy) {
        'facid' => "CASE WHEN MAX(CASE WHEN r.name = 'HOD' THEN 1 ELSE 0 END) = 1 THEN 0 ELSE 1 END ASC, COALESCE(fp.id, u.id) {$sortDir}, u.id ASC",
        'empid' => "fp.employee_id {$sortDir}, u.full_name ASC",
        'desig' => "fp.designation {$sortDir}, u.full_name ASC",
        'dept'  => "fp.department {$sortDir}, u.full_name ASC",
        'status'=> "u.status {$sortDir}, u.full_name ASC",
        'tasks' => "assigned_tasks_count {$sortDir}, u.full_name ASC",
        default => "u.full_name {$sortDir}"
    };

    $sql = "
        SELECT 
            u.id AS user_id,
            u.username,
            u.full_name,
            u.email,
            u.status,
            u.last_login_at,
            u.created_at,
            fp.id AS faculty_profile_id,
            COALESCE(fp.employee_id, CONCAT('EMP-', u.id)) AS employee_id,
            COALESCE(fp.designation, 'Faculty Member') AS designation,
            COALESCE(fp.department, 'Computer Science and Engineering') AS department,
            fp.qualification,
            fp.specialization,
            fp.phone,
            fp.office_room,
            fp.avatar_path,
            fp.joining_date,
            GROUP_CONCAT(DISTINCT r.name ORDER BY r.name SEPARATOR ', ') AS system_roles,
            GROUP_CONCAT(DISTINCT resp.display_name ORDER BY resp.display_name SEPARATOR ' • ') AS responsibilities_list,
            GROUP_CONCAT(DISTINCT resp.code ORDER BY resp.code SEPARATOR ',') AS responsibility_codes,
            COUNT(DISTINCT ta.id) AS assigned_tasks_count,
            COUNT(DISTINCT CASE WHEN ta.status IN ('in_progress', 'pending') THEN ta.id ELSE NULL END) AS active_tasks_count
        FROM users u
        JOIN user_roles ur ON ur.user_id = u.id
        JOIN roles r ON ur.role_id = r.id
        LEFT JOIN faculty_profiles fp ON fp.user_id = u.id
        LEFT JOIN faculty_roles fr ON fr.faculty_id = fp.id
        LEFT JOIN responsibilities resp ON fr.responsibility_id = resp.id
        LEFT JOIN task_assignments ta ON ta.assigned_to = u.id
        WHERE {$whereSql}
        GROUP BY u.id, fp.id
        ORDER BY {$orderSql}
    ";

    $facultyList = db_fetch_all($sql, $queryParams);

    /*
     * Build stable display IDs independently from AUTO_INCREMENT profile IDs.
     * HOD has a separate HOD identifier; regular faculty receive FAC-01, FAC-02...
     * based on profile creation order. This avoids gaps after profiles are deleted.
     */
    $directoryRows = db_fetch_all("
        SELECT u.id AS user_id,
               fp.id AS profile_id,
               MAX(CASE WHEN r.name = 'HOD' THEN 1 ELSE 0 END) AS is_hod
        FROM users u
        INNER JOIN user_roles ur ON ur.user_id = u.id
        INNER JOIN roles r ON r.id = ur.role_id AND r.name IN ('FACULTY', 'HOD')
        LEFT JOIN faculty_profiles fp ON fp.user_id = u.id
        GROUP BY u.id, fp.id
        ORDER BY CASE WHEN MAX(CASE WHEN r.name = 'HOD' THEN 1 ELSE 0 END) = 1 THEN 0 ELSE 1 END,
                 COALESCE(fp.id, u.id) ASC,
                 u.id ASC
    ");

    $directoryIds = [];
    $facultySequence = 0;
    foreach ($directoryRows as $directoryRow) {
        $directoryUserId = (int)$directoryRow['user_id'];
        if ((int)$directoryRow['is_hod'] === 1) {
            $directoryIds[$directoryUserId] = [
                'faculty_id' => '#HOD-01',
                'employee_id' => 'CSE-HOD-01',
                'is_hod' => true
            ];
        } else {
            $facultySequence++;
            $sequenceText = str_pad((string)$facultySequence, 2, '0', STR_PAD_LEFT);
            $directoryIds[$directoryUserId] = [
                'faculty_id' => '#FAC-' . $sequenceText,
                'employee_id' => 'CSE-FAC-' . $sequenceText,
                'is_hod' => false
            ];
        }
    }

    foreach ($facultyList as &$facultyRow) {
        $directoryId = $directoryIds[(int)$facultyRow['user_id']] ?? null;
        if ($directoryId !== null) {
            $facultyRow['directory_faculty_id'] = $directoryId['faculty_id'];
            $facultyRow['directory_employee_id'] = $directoryId['employee_id'];
            $facultyRow['directory_is_hod'] = $directoryId['is_hod'];
        } else {
            $fallbackNumber = (int)($facultyRow['faculty_profile_id'] ?: $facultyRow['user_id']);
            $fallbackText = str_pad((string)$fallbackNumber, 2, '0', STR_PAD_LEFT);
            $facultyRow['directory_faculty_id'] = '#FAC-' . $fallbackText;
            $facultyRow['directory_employee_id'] = (string)$facultyRow['employee_id'];
            $facultyRow['directory_is_hod'] = false;
        }
    }
    unset($facultyRow);
} catch (PDOException $e) {
    $dbError = $e->getMessage();
    error_log('[FacultyHub] Query execution error: ' . $dbError);
}

require_once __DIR__ . '/includes/header.php';
?>

<!-- Header Banner -->
<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
    <div>
        <div class="d-inline-flex align-items-center gap-2 px-2 py-1 mb-2 rounded-pill bg-primary bg-opacity-10 text-primary small fw-semibold">
            <i class="bi bi-mortarboard-fill"></i>
            <span>Department of Computer Science & Engineering</span>
        </div>
        <h1 class="h3 fw-bold mb-1 text-dark">Faculty Directory</h1>
        <p class="text-secondary small mb-0">
            Comprehensive directory of academic faculty members, portfolio responsibilities, credentials, and workload allocations.
        </p>
    </div>
    <div class="d-flex align-items-center gap-2">
        <?php if (is_hod() || is_admin()): ?>
            <button type="button" class="btn btn-success btn-sm shadow-sm" data-bs-toggle="modal" data-bs-target="#addFacultyModal">
                <i class="bi bi-person-plus me-1"></i> Add Faculty
            </button>
            <button type="button" class="btn btn-outline-warning btn-sm shadow-sm" data-bs-toggle="modal" data-bs-target="#responsibilityModal">
                <i class="bi bi-briefcase me-1"></i> Responsibilities
            </button>
            <a href="<?= base_url('tasks/assign.php') ?>" class="btn btn-primary btn-sm shadow-sm">
                <i class="bi bi-clipboard2-plus me-1"></i> Assign Department Task
            </a>
        <?php endif; ?>
        <a href="<?= base_url('faculty.php') ?>" class="btn btn-outline-secondary btn-sm shadow-sm" title="Reset all views">
            <i class="bi bi-arrow-clockwise me-1"></i> Refresh
        </a>
    </div>
</div>

<!-- ADD FACULTY MODAL (HOD/Admin only) -->
<?php if (is_hod() || is_admin()): ?>
<div class="modal fade" id="addFacultyModal" tabindex="-1" aria-labelledby="addFacultyModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <form action="<?= base_url('faculty.php') ?>" method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create_faculty">
                <div class="modal-header bg-dark-navy text-white">
                    <h5 class="modal-title" id="addFacultyModalLabel"><i class="bi bi-person-plus me-2"></i>Add Faculty Member</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="alert alert-info small">New account receives the <strong>FACULTY</strong> system access role. Select departmental responsibilities separately below.</div>
                    <div class="row g-3">
                        <div class="col-md-6"><label class="form-label">Full Name *</label><input class="form-control" name="full_name" required maxlength="120"></div>
                        <div class="col-md-6"><label class="form-label">Username *</label><input class="form-control" name="username" required minlength="3" maxlength="60" pattern="[A-Za-z0-9_.-]+" autocomplete="off"></div>
                        <div class="col-md-6"><label class="form-label">Email *</label><input type="email" class="form-control" name="email" required maxlength="120"></div>
                        <div class="col-md-6"><label class="form-label">Temporary Password * (min. 8 characters)</label><input type="password" class="form-control" name="password" required minlength="8" autocomplete="new-password"></div>
                        <div class="col-md-6"><label class="form-label">Academic Designation *</label><input class="form-control" name="designation" required maxlength="100" value="Assistant Professor"></div>
                        <div class="col-md-6"><label class="form-label">Department *</label><input class="form-control" name="department" required maxlength="100" value="Computer Science and Engineering"></div>
                        <div class="col-md-6"><label class="form-label">Phone</label><input class="form-control" name="phone" maxlength="25"></div>
                        <div class="col-md-6"><label class="form-label">Office / Room</label><input class="form-control" name="office_room" maxlength="50"></div>
                        <div class="col-md-6"><label class="form-label">Qualification</label><input class="form-control" name="qualification" maxlength="150" placeholder="M.E., Ph.D., etc."></div>
                        <div class="col-12"><label class="form-label">Specialization</label><input class="form-control" name="specialization" maxlength="255" placeholder="AI, DBMS, Networks, etc."></div>
                        <div class="col-12"><label class="form-label">Departmental Responsibilities</label>
                            <div class="border rounded p-3">
                                <?php foreach ($allResponsibilities as $respOption): ?>
                                    <label class="form-check d-flex align-items-center gap-2 mb-2">
                                        <input class="form-check-input mt-0" type="checkbox" name="responsibility_ids[]" value="<?= (int)$respOption['id'] ?>">
                                        <span><?= e($respOption['display_name']) ?> <small class="text-muted">(<?= e($respOption['code']) ?>)</small></span>
                                    </label>
                                <?php endforeach; ?>
                                <?php if (!$allResponsibilities): ?><small class="text-muted">No responsibilities found. Add them to the responsibilities table first.</small><?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-success"><i class="bi bi-person-check me-1"></i>Create Faculty Account</button></div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if (is_hod() || is_admin()): ?>
<!-- HOD/Admin: create and remove departmental responsibilities -->
<div class="modal fade" id="responsibilityModal" tabindex="-1" aria-labelledby="responsibilityModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header">
                <h5 class="modal-title" id="responsibilityModalLabel"><i class="bi bi-briefcase me-2"></i>Manage Departmental Responsibilities</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form action="<?= base_url('faculty.php') ?>" method="POST" class="border rounded p-3 mb-4">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="create_responsibility">
                    <h6 class="fw-bold mb-3">Add New Responsibility</h6>
                    <div class="row g-3 align-items-end">
                        <div class="col-12 col-md-8">
                            <label class="form-label" for="responsibility_name">Responsibility Name *</label>
                            <input class="form-control" id="responsibility_name" name="responsibility_name" required maxlength="100" placeholder="e.g. Sports Coordinator">
                        </div>
                        <div class="col-12 col-md-4 d-grid">
                            <button type="submit" class="btn btn-success"><i class="bi bi-plus-circle me-1"></i>Add Responsibility</button>
                        </div>
                    </div>
                    <small class="text-secondary d-block mt-2">The system generates the internal code automatically.</small>
                </form>

                <h6 class="fw-bold mb-3">Existing Responsibilities</h6>
                <?php if (!$allResponsibilities): ?>
                    <p class="text-muted">No responsibilities have been created yet.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle responsibility-table mb-0">
                            <thead><tr><th>Responsibility Name</th><th class="text-center responsibility-action-heading">Action</th></tr></thead>
                            <tbody>
                            <?php foreach ($allResponsibilities as $managedResp): ?>
                                <tr>
                                    <td class="responsibility-name-cell"><?= e($managedResp['display_name']) ?></td>
                                    <td class="text-center responsibility-action-cell">
                                        <form action="<?= base_url('faculty.php') ?>" method="POST" class="m-0 d-inline-flex" onsubmit="return confirm('Delete this responsibility? This is allowed only when no faculty member is assigned to it.');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete_responsibility">
                                            <input type="hidden" name="responsibility_id" value="<?= (int)$managedResp['id'] ?>">
                                            <button type="submit" class="btn btn-outline-danger btn-sm responsibility-delete-btn"><i class="bi bi-trash me-1"></i>Delete</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Database Error Alert (Graceful Error Handling) -->
<?php if ($dbError !== null): ?>
    <div class="alert alert-danger shadow-sm border-0 d-flex align-items-center gap-2 mb-4" role="alert">
        <i class="bi bi-exclamation-triangle-fill fs-5 text-danger"></i>
        <div>
            <strong>Database Query Error:</strong> An error occurred while retrieving faculty records. 
            <?= APP_ENV === 'development' ? '<code>' . e($dbError) . '</code>' : 'Please verify MySQL connectivity.' ?>
        </div>
    </div>
<?php endif; ?>

<!-- Summary Stat Cards -->
<div class="row g-3 mb-4">
    <!-- Total Faculty -->
    <div class="col-sm-6 col-xl-3">
        <div class="card h-100 card-hoverable border-0 shadow-sm">
            <div class="card-body p-3">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="stat-card-icon bg-primary-subtle text-primary">
                        <i class="bi bi-people-fill"></i>
                    </span>
                    <span class="badge bg-primary-subtle text-primary fw-semibold">Directory</span>
                </div>
                <h6 class="card-subtitle text-muted small mb-1">Total Faculty Members</h6>
                <h3 class="card-title fw-bold mb-0 text-dark"><?= $stats['total_faculty'] ?></h3>
            </div>
        </div>
    </div>

    <!-- Active Faculty -->
    <div class="col-sm-6 col-xl-3">
        <div class="card h-100 card-hoverable border-0 shadow-sm">
            <div class="card-body p-3">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="stat-card-icon bg-success-subtle text-success">
                        <i class="bi bi-person-check-fill"></i>
                    </span>
                    <span class="badge bg-success-subtle text-success fw-semibold">Active Status</span>
                </div>
                <h6 class="card-subtitle text-muted small mb-1">Active Accounts</h6>
                <h3 class="card-title fw-bold mb-0 text-dark"><?= $stats['active_faculty'] ?></h3>
            </div>
        </div>
    </div>

    <!-- Department Portfolios -->
    <div class="col-sm-6 col-xl-3">
        <div class="card h-100 card-hoverable border-0 shadow-sm">
            <div class="card-body p-3">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="stat-card-icon bg-warning-subtle text-warning">
                        <i class="bi bi-briefcase-fill"></i>
                    </span>
                    <span class="badge bg-warning-subtle text-warning-emphasis fw-semibold">Academic Roles</span>
                </div>
                <h6 class="card-subtitle text-muted small mb-1">Allocated Portfolios</h6>
                <h3 class="card-title fw-bold mb-0 text-dark"><?= $stats['total_portfolios'] ?></h3>
            </div>
        </div>
    </div>

    <!-- Task Delegations -->
    <div class="col-sm-6 col-xl-3">
        <div class="card h-100 card-hoverable border-0 shadow-sm">
            <div class="card-body p-3">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="stat-card-icon bg-info-subtle text-info">
                        <i class="bi bi-list-task"></i>
                    </span>
                    <span class="badge bg-info-subtle text-info fw-semibold">Task Hub</span>
                </div>
                <h6 class="card-subtitle text-muted small mb-1">Active Assignments</h6>
                <h3 class="card-title fw-bold mb-0 text-dark"><?= $stats['total_tasks'] ?></h3>
            </div>
        </div>
    </div>
</div>

<!-- Search & Filters Toolbar -->
<div class="card shadow-sm border-0 mb-4">
    <div class="card-body p-3">
        <form action="<?= base_url('faculty.php') ?>" method="GET" class="row g-2 align-items-center">
            <!-- Search Query -->
            <div class="col-md-4 col-lg-3">
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-white border-end-0 text-muted">
                        <i class="bi bi-search"></i>
                    </span>
                    <input 
                        type="text" 
                        name="q" 
                        class="form-control border-start-0" 
                        placeholder="Search name, ID, email..." 
                        value="<?= e($searchQuery) ?>"
                        autocomplete="off"
                        id="faculty-search-input"
                    >
                </div>
            </div>

            <!-- Designation Filter -->
            <div class="col-sm-6 col-md-3 col-lg-2">
                <select name="desig" class="form-select form-select-sm" id="filter-designation">
                    <option value="">All Designations</option>
                    <?php foreach ($allDesignations as $d): ?>
                        <option value="<?= e($d['designation']) ?>" <?= ($desigFilter === $d['designation']) ? 'selected' : '' ?>>
                            <?= e($d['designation']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Responsibility Filter -->
            <div class="col-sm-6 col-md-3 col-lg-2">
                <select name="resp" class="form-select form-select-sm" id="filter-responsibility">
                    <option value="">All Portfolios</option>
                    <?php foreach ($allResponsibilities as $r): ?>
                        <option value="<?= e($r['code']) ?>" <?= ($respFilter === $r['code']) ? 'selected' : '' ?>>
                            <?= e($r['display_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Status Filter -->
            <div class="col-sm-6 col-md-2 col-lg-2">
                <select name="status" class="form-select form-select-sm" id="filter-status">
                    <option value="">All Statuses</option>
                    <option value="active" <?= ($statusFilter === 'active') ? 'selected' : '' ?>>Active</option>
                    <option value="inactive" <?= ($statusFilter === 'inactive') ? 'selected' : '' ?>>Inactive</option>
                    <option value="suspended" <?= ($statusFilter === 'suspended') ? 'selected' : '' ?>>Suspended</option>
                </select>
            </div>

            <!-- Sort Option -->
            <div class="col-sm-6 col-md-3 col-lg-2">
                <select name="sort" class="form-select form-select-sm" id="filter-sort">
                    <option value="facid" <?= ($sortBy === 'facid') ? 'selected' : '' ?>>Sort: Faculty ID (Ascending)</option>
                    <option value="name" <?= ($sortBy === 'name') ? 'selected' : '' ?>>Sort: Name</option>
                    <option value="empid" <?= ($sortBy === 'empid') ? 'selected' : '' ?>>Sort: Employee ID (Generated)</option>
                    <option value="desig" <?= ($sortBy === 'desig') ? 'selected' : '' ?>>Sort: Designation</option>
                    <option value="tasks" <?= ($sortBy === 'tasks') ? 'selected' : '' ?>>Sort: Tasks Assigned</option>
                </select>
            </div>

            <!-- Buttons -->
            <div class="col-12 col-lg-1 d-flex gap-1 justify-content-end">
                <button type="submit" class="btn btn-primary btn-sm flex-grow-1" title="Apply Filters">
                    <i class="bi bi-funnel"></i>
                </button>
                <?php if ($searchQuery !== '' || $deptFilter !== '' || $desigFilter !== '' || $statusFilter !== '' || $roleFilter !== '' || $respFilter !== '' || $sortBy !== 'facid'): ?>
                    <a href="<?= base_url('faculty.php') ?>" class="btn btn-outline-secondary btn-sm" title="Clear Filters">
                        <i class="bi bi-x-lg"></i>
                    </a>
                <?php endif; ?>
            </div>
        </form>

        <!-- Active Filter Tags -->
        <?php if ($searchQuery !== '' || $deptFilter !== '' || $desigFilter !== '' || $statusFilter !== '' || $respFilter !== ''): ?>
            <div class="d-flex flex-wrap align-items-center gap-1 mt-2 pt-2 border-top">
                <span class="text-muted small me-1">Active filters:</span>
                <?php if ($searchQuery !== ''): ?>
                    <span class="badge bg-secondary-subtle text-secondary small">
                        Query: "<?= e($searchQuery) ?>"
                    </span>
                <?php endif; ?>
                <?php if ($desigFilter !== ''): ?>
                    <span class="badge bg-secondary-subtle text-secondary small">
                        Designation: <?= e($desigFilter) ?>
                    </span>
                <?php endif; ?>
                <?php if ($respFilter !== ''): ?>
                    <span class="badge bg-secondary-subtle text-secondary small">
                        Portfolio: <?= e($respFilter) ?>
                    </span>
                <?php endif; ?>
                <?php if ($statusFilter !== ''): ?>
                    <span class="badge bg-secondary-subtle text-secondary small">
                        Status: <?= ucfirst(e($statusFilter)) ?>
                    </span>
                <?php endif; ?>
                <a href="<?= base_url('faculty.php') ?>" class="text-danger small text-decoration-none ms-2">
                    <i class="bi bi-x-circle me-1"></i>Clear all
                </a>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Faculty Members Table Card -->
<div class="card shadow-sm border-0 mb-4">
    <div class="card-header bg-white py-3 d-flex align-items-center justify-content-between">
        <h5 class="card-title mb-0 fs-6 fw-bold text-dark d-flex align-items-center gap-2">
            <i class="bi bi-person-lines-fill text-primary"></i>
            <span>Department Faculty Roster</span>
            <span class="badge bg-primary-subtle text-primary ms-1"><?= count($facultyList) ?> Members</span>
        </h5>
        <span class="text-muted small">Updated in real-time from database</span>
    </div>

    <div class="card-body p-0">
        <?php if (empty($facultyList)): ?>
            <!-- Graceful Empty State -->
            <div class="text-center py-5 px-3">
                <div class="mb-3 text-secondary opacity-50">
                    <i class="bi bi-search display-3"></i>
                </div>
                <h5 class="fw-semibold text-dark">No Faculty Records Found</h5>
                <p class="text-secondary small mb-3">
                    <?php if ($searchQuery !== '' || $desigFilter !== '' || $statusFilter !== '' || $respFilter !== ''): ?>
                        No faculty members matched your selected filter criteria. Try broadening your search or resetting filters.
                    <?php else: ?>
                        No faculty records currently exist in the database.
                    <?php endif; ?>
                </p>
                <a href="<?= base_url('faculty.php') ?>" class="btn btn-outline-primary btn-sm">
                    <i class="bi bi-arrow-counterclockwise me-1"></i> Reset Filters
                </a>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" id="faculty-directory-table">
                    <thead>
                        <tr>
                            <th class="ps-3" style="width: 100px;">Faculty ID</th>
                            <th>Faculty Name</th>
                            <th>Employee ID</th>
                            <th>Department</th>
                            <th>Email</th>
                            <th>Designation</th>
                            <th>Status</th>
                            <th class="text-end pe-3" style="width: 160px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($facultyList as $faculty): 
                            $userId      = (int)$faculty['user_id'];
                            $profileId   = (int)($faculty['faculty_profile_id'] ?? 0);
                            $formattedId = (string)($faculty['directory_faculty_id'] ?? '#FAC-' . str_pad((string)($profileId > 0 ? $profileId : $userId), 2, '0', STR_PAD_LEFT));
                            $rolesList   = explode(', ', $faculty['system_roles'] ?? 'FACULTY');
                            $isHodMember = in_array('HOD', $rolesList, true);
                            $displayEmployeeId = (string)($faculty['directory_employee_id'] ?? $faculty['employee_id']);
                            $assignedResponsibilityIds = [];
                            if (!empty($faculty['faculty_profile_id'])) {
                                $respIdStmt = $pdo->prepare('SELECT responsibility_id FROM faculty_roles WHERE faculty_id = :fid');
                                $respIdStmt->execute([':fid' => (int)$faculty['faculty_profile_id']]);
                                $assignedResponsibilityIds = array_map('intval', $respIdStmt->fetchAll(PDO::FETCH_COLUMN));
                            }

                            // Initial badge letters
                            $nameParts = explode(' ', trim($faculty['full_name']));
                            $initials  = strtoupper(substr($nameParts[0] ?? 'F', 0, 1) . substr(end($nameParts) ?: 'M', 0, 1));
                        ?>
                        <tr>
                            <!-- Faculty ID -->
                            <td class="ps-3">
                                <span class="badge bg-secondary-subtle text-secondary font-monospace fw-semibold">
                                    <?= e($formattedId) ?>
                                </span>
                            </td>

                            <!-- Faculty Name -->
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <div class="d-inline-flex align-items-center justify-content-center rounded-circle <?= $isHodMember ? 'bg-primary text-white' : 'bg-primary-subtle text-primary' ?> fw-bold small flex-shrink-0" style="width: 36px; height: 36px; font-size: 0.8rem;">
                                        <?= e($initials) ?>
                                    </div>
                                    <div>
                                        <div class="fw-semibold text-dark mb-0">
                                            <?= e($faculty['full_name']) ?>
                                            <?php if ($isHodMember): ?>
                                                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle ms-1" style="font-size: 0.65rem;">
                                                    <i class="bi bi-star-fill me-1"></i>HOD
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="text-muted small" style="font-size: 0.75rem;">
                                            @<?= e($faculty['username']) ?>
                                            <?php if (!empty($faculty['responsibilities_list'])): ?>
                                                &bull; <span class="text-primary"><?= e($faculty['responsibilities_list']) ?></span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </td>

                            <!-- Employee ID -->
                            <td>
                                <span class="badge bg-light text-dark border font-monospace px-2 py-1">
                                    <?= e($displayEmployeeId) ?>
                                </span>
                            </td>

                            <!-- Department -->
                            <td>
                                <span class="text-secondary small fw-medium">
                                    <?= e($faculty['department']) ?>
                                </span>
                            </td>

                            <!-- Email -->
                            <td>
                                <a href="mailto:<?= e($faculty['email']) ?>" class="text-decoration-none text-dark small d-inline-flex align-items-center gap-1" title="Send email">
                                    <i class="bi bi-envelope text-primary"></i>
                                    <span><?= e($faculty['email']) ?></span>
                                </a>
                                <?php if (!empty($faculty['phone'])): ?>
                                    <div class="text-muted small" style="font-size: 0.72rem;">
                                        <i class="bi bi-telephone text-secondary me-1"></i><?= e($faculty['phone']) ?>
                                    </div>
                                <?php endif; ?>
                            </td>

                            <!-- Designation -->
                            <td>
                                <span class="badge <?= $isHodMember ? 'bg-primary-subtle text-primary border border-primary-subtle' : 'bg-light text-secondary border' ?> fw-medium">
                                    <?= e($faculty['designation']) ?>
                                </span>
                            </td>

                            <!-- Status -->
                            <td>
                                <?php if ($faculty['status'] === 'active'): ?>
                                    <span class="badge bg-success-subtle text-success border border-success-subtle d-inline-flex align-items-center gap-1">
                                        <i class="bi bi-check-circle-fill"></i> Active
                                    </span>
                                <?php elseif ($faculty['status'] === 'inactive'): ?>
                                    <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle d-inline-flex align-items-center gap-1">
                                        <i class="bi bi-dash-circle"></i> Inactive
                                    </span>
                                <?php else: ?>
                                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle d-inline-flex align-items-center gap-1">
                                        <i class="bi bi-slash-circle"></i> Suspended
                                    </span>
                                <?php endif; ?>
                            </td>

                            <!-- Actions -->
                            <td class="text-end pe-3">
                                <div class="btn-group btn-group-sm" role="group">
                                    <!-- View Profile Modal Trigger -->
                                    <button 
                                        type="button" 
                                        class="btn btn-outline-primary" 
                                        data-bs-toggle="modal" 
                                        data-bs-target="#viewFacultyModal<?= $userId ?>"
                                        title="View Academic Profile"
                                    >
                                        <i class="bi bi-eye"></i> View
                                    </button>

                                    <!-- Edit Profile Modal Trigger (HOD/Admin only) -->
                                    <?php if (is_hod() || is_admin()): ?>
                                        <button 
                                            type="button" 
                                            class="btn btn-outline-secondary" 
                                            data-bs-toggle="modal" 
                                            data-bs-target="#editFacultyModal<?= $userId ?>"
                                            title="Edit Faculty Details"
                                        >
                                            <i class="bi bi-pencil"></i>
                                        </button>
                                        <a 
                                            href="<?= base_url('tasks/assign.php?faculty_id=' . $userId) ?>" 
                                            class="btn btn-outline-info" 
                                            title="Assign Task to Faculty"
                                        >
                                            <i class="bi bi-clipboard2-plus"></i>
                                        </a>

                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>

                        <!-- VIEW FACULTY MODAL -->
                        <div class="modal fade" id="viewFacultyModal<?= $userId ?>" tabindex="-1" aria-labelledby="viewModalLabel<?= $userId ?>" aria-hidden="true">
                            <div class="modal-dialog modal-dialog-centered modal-lg">
                                <div class="modal-content border-0 shadow">
                                    <!-- Modal Header -->
                                    <div class="modal-header bg-dark-navy text-white py-3">
                                        <div class="d-flex align-items-center gap-3">
                                            <div class="d-inline-flex align-items-center justify-content-center rounded-circle bg-primary text-white fw-bold" style="width: 44px; height: 44px;">
                                                <?= e($initials) ?>
                                            </div>
                                            <div>
                                                <h5 class="modal-title fs-5 mb-0" id="viewModalLabel<?= $userId ?>"><?= e($faculty['full_name']) ?></h5>
                                                <span class="text-white-50 small"><?= e($faculty['designation']) ?> &bull; <?= e($faculty['department']) ?></span>
                                            </div>
                                        </div>
                                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                    </div>

                                    <!-- Modal Body -->
                                    <div class="modal-body p-4">
                                        <div class="row g-3">
                                            <!-- Core Information Grid -->
                                            <div class="col-md-6">
                                                <div class="p-3 bg-light rounded-3 h-100">
                                                    <h6 class="fw-bold text-dark small text-uppercase mb-3" style="letter-spacing: 0.05em;">
                                                        <i class="bi bi-person-badge text-primary me-1"></i> Identity & Contact
                                                    </h6>
                                                    <dl class="row mb-0 small">
                                                        <dt class="col-sm-5 text-secondary">Employee ID:</dt>
                                                        <dd class="col-sm-7 fw-semibold font-monospace"><?= e($displayEmployeeId) ?></dd>

                                                        <dt class="col-sm-5 text-secondary">Username:</dt>
                                                        <dd class="col-sm-7 font-monospace">@<?= e($faculty['username']) ?></dd>

                                                        <dt class="col-sm-5 text-secondary">Email:</dt>
                                                        <dd class="col-sm-7 text-truncate">
                                                            <a href="mailto:<?= e($faculty['email']) ?>" class="text-decoration-none"><?= e($faculty['email']) ?></a>
                                                        </dd>

                                                        <dt class="col-sm-5 text-secondary">Phone:</dt>
                                                        <dd class="col-sm-7"><?= !empty($faculty['phone']) ? e($faculty['phone']) : '<span class="text-muted">Not registered</span>' ?></dd>

                                                        <dt class="col-sm-5 text-secondary">Office Room:</dt>
                                                        <dd class="col-sm-7"><?= !empty($faculty['office_room']) ? e($faculty['office_room']) : '<span class="text-muted">Main Faculty Block</span>' ?></dd>

                                                        <dt class="col-sm-5 text-secondary">Account Status:</dt>
                                                        <dd class="col-sm-7">
                                                            <span class="badge <?= $faculty['status'] === 'active' ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' ?>">
                                                                <?= ucfirst(e($faculty['status'])) ?>
                                                            </span>
                                                        </dd>
                                                    </dl>
                                                </div>
                                            </div>

                                            <!-- Academic Portfolio & Specialization -->
                                            <div class="col-md-6">
                                                <div class="p-3 bg-light rounded-3 h-100">
                                                    <h6 class="fw-bold text-dark small text-uppercase mb-3" style="letter-spacing: 0.05em;">
                                                        <i class="bi bi-mortarboard text-primary me-1"></i> Academic Profile
                                                    </h6>
                                                    <dl class="row mb-0 small">
                                                        <dt class="col-sm-5 text-secondary">Department:</dt>
                                                        <dd class="col-sm-7"><?= e($faculty['department']) ?></dd>

                                                        <dt class="col-sm-5 text-secondary">Designation:</dt>
                                                        <dd class="col-sm-7 fw-semibold"><?= e($faculty['designation']) ?></dd>

                                                        <dt class="col-sm-5 text-secondary">Qualification:</dt>
                                                        <dd class="col-sm-7"><?= !empty($faculty['qualification']) ? e($faculty['qualification']) : '<span class="text-muted">Ph.D. / M.Tech (CSE)</span>' ?></dd>

                                                        <dt class="col-sm-5 text-secondary">Specialization:</dt>
                                                        <dd class="col-sm-7"><?= !empty($faculty['specialization']) ? e($faculty['specialization']) : '<span class="text-muted">Computer Science & Engineering</span>' ?></dd>

                                                        <dt class="col-sm-5 text-secondary">Tasks Assigned:</dt>
                                                        <dd class="col-sm-7">
                                                            <span class="badge bg-primary-subtle text-primary">
                                                                <?= (int)$faculty['assigned_tasks_count'] ?> Tasks (<?= (int)$faculty['active_tasks_count'] ?> In-Progress)
                                                            </span>
                                                        </dd>

                                                        <dt class="col-sm-5 text-secondary">System Roles:</dt>
                                                        <dd class="col-sm-7">
                                                            <span class="badge bg-secondary-subtle text-secondary font-monospace"><?= e($faculty['system_roles']) ?></span>
                                                        </dd>
                                                    </dl>
                                                </div>
                                            </div>

                                            <!-- Department Responsibilities Block -->
                                            <div class="col-12">
                                                <div class="p-3 border rounded-3 bg-white">
                                                    <h6 class="fw-bold text-dark small text-uppercase mb-2" style="letter-spacing: 0.05em;">
                                                        <i class="bi bi-briefcase text-warning me-1"></i> Departmental Responsibilities & Portfolios
                                                    </h6>
                                                    <?php if (!empty($faculty['responsibilities_list'])): ?>
                                                        <div class="d-flex flex-wrap gap-2">
                                                            <?php 
                                                            $respArr = explode(' • ', $faculty['responsibilities_list']);
                                                            foreach ($respArr as $rItem): 
                                                            ?>
                                                                <span class="badge bg-primary text-white px-3 py-2 fw-normal">
                                                                    <i class="bi bi-award me-1"></i><?= e($rItem) ?>
                                                                </span>
                                                            <?php endforeach; ?>
                                                        </div>
                                                    <?php else: ?>
                                                        <p class="text-muted small mb-0">No designated administrative portfolio assigned for current academic year.</p>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Modal Footer -->
                                    <div class="modal-footer bg-light py-2">
                                        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                                        <a href="mailto:<?= e($faculty['email']) ?>" class="btn btn-outline-primary btn-sm">
                                            <i class="bi bi-envelope me-1"></i> Send Email
                                        </a>
                                        <?php if (is_hod() || is_admin()): ?>
                                            <a href="<?= base_url('tasks/assign.php?faculty_id=' . $userId) ?>" class="btn btn-primary btn-sm">
                                                <i class="bi bi-clipboard2-plus me-1"></i> Allocate Task
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- EDIT FACULTY MODAL (HOD / Admin Only) -->
                        <?php if (is_hod() || is_admin()): ?>
                            <div class="modal fade" id="editFacultyModal<?= $userId ?>" tabindex="-1" aria-labelledby="editModalLabel<?= $userId ?>" aria-hidden="true">
                                <div class="modal-dialog modal-dialog-centered">
                                    <div class="modal-content border-0 shadow">
                                        <form action="<?= base_url('faculty.php') ?>" method="POST">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="update_faculty">
                                            <input type="hidden" name="target_user_id" value="<?= $userId ?>">

                                            <div class="modal-header bg-dark-navy text-white py-3">
                                                <h5 class="modal-title fs-5" id="editModalLabel<?= $userId ?>">
                                                    <i class="bi bi-pencil-square me-2 text-info"></i>Edit Faculty Profile
                                                </h5>
                                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                            </div>

                                            <div class="modal-body p-4">
                                                <div class="alert alert-secondary py-2 small mb-3">
                                                    Updating credentials for <strong><?= e($faculty['full_name']) ?></strong> (<?= e($displayEmployeeId) ?>)
                                                </div>

                                                <div class="mb-3">
                                                    <label class="form-label small fw-semibold">Full Name</label>
                                                    <input type="text" name="full_name" class="form-control form-control-sm" value="<?= e($faculty['full_name']) ?>" required maxlength="120">
                                                </div>
                                                <div class="mb-3">
                                                    <label class="form-label small fw-semibold">Email</label>
                                                    <input type="email" name="email" class="form-control form-control-sm" value="<?= e($faculty['email']) ?>" required maxlength="120">
                                                </div>
                                                <div class="alert alert-info py-2 small mb-3">
                                                    Faculty and employee IDs are generated automatically from the current faculty sequence.
                                                </div>
                                                <div class="mb-3">
                                                    <label class="form-label small fw-semibold">Departmental Responsibilities</label>
                                                    <div class="border rounded p-2">
                                                        <?php foreach ($allResponsibilities as $respOption): ?>
                                                            <label class="form-check d-flex align-items-center gap-2 mb-1">
                                                                <input class="form-check-input mt-0" type="checkbox" name="responsibility_ids[]" value="<?= (int)$respOption['id'] ?>" <?= in_array((int)$respOption['id'], $assignedResponsibilityIds, true) ? 'checked' : '' ?>>
                                                                <span><?= e($respOption['display_name']) ?></span>
                                                            </label>
                                                        <?php endforeach; ?>
                                                        <?php if (!$allResponsibilities): ?><small class="text-muted">No responsibilities are configured in the database.</small><?php endif; ?>
                                                    </div>
                                                </div>
                                                <div class="mb-3">
                                                    <label class="form-label small fw-semibold">Academic Designation</label>
                                                    <input 
                                                        type="text" 
                                                        name="designation" 
                                                        class="form-control form-control-sm" 
                                                        value="<?= e($faculty['designation']) ?>" 
                                                        required
                                                    >
                                                </div>

                                                <div class="mb-3">
                                                    <label class="form-label small fw-semibold">Department</label>
                                                    <input 
                                                        type="text" 
                                                        name="department" 
                                                        class="form-control form-control-sm" 
                                                        value="<?= e($faculty['department']) ?>" 
                                                        required
                                                    >
                                                </div>

                                                <div class="row g-2 mb-3">
                                                    <div class="col-md-6">
                                                        <label class="form-label small fw-semibold">Contact Phone</label>
                                                        <input 
                                                            type="text" 
                                                            name="phone" 
                                                            class="form-control form-control-sm" 
                                                            value="<?= e($faculty['phone'] ?? '') ?>"
                                                            placeholder="+91..."
                                                        >
                                                    </div>
                                                    <div class="col-md-6">
                                                        <label class="form-label small fw-semibold">Office / Room</label>
                                                        <input 
                                                            type="text" 
                                                            name="office_room" 
                                                            class="form-control form-control-sm" 
                                                            value="<?= e($faculty['office_room'] ?? '') ?>"
                                                            placeholder="Room No."
                                                        >
                                                    </div>
                                                </div>

                                                <div class="mb-3">
                                                    <label class="form-label small fw-semibold">Highest Qualification</label>
                                                    <input 
                                                        type="text" 
                                                        name="qualification" 
                                                        class="form-control form-control-sm" 
                                                        value="<?= e($faculty['qualification'] ?? '') ?>"
                                                        placeholder="e.g. Ph.D. in Computer Science"
                                                    >
                                                </div>

                                                <div class="mb-3">
                                                    <label class="form-label small fw-semibold">Domain Specialization</label>
                                                    <input 
                                                        type="text" 
                                                        name="specialization" 
                                                        class="form-control form-control-sm" 
                                                        value="<?= e($faculty['specialization'] ?? '') ?>"
                                                        placeholder="e.g. Cloud Computing, Artificial Intelligence"
                                                    >
                                                </div>

                                                <div class="mb-3">
                                                    <label class="form-label small fw-semibold">Account Status</label>
                                                    <select name="status" class="form-select form-select-sm">
                                                        <option value="active" <?= ($faculty['status'] === 'active') ? 'selected' : '' ?>>Active</option>
                                                        <option value="inactive" <?= ($faculty['status'] === 'inactive') ? 'selected' : '' ?>>Inactive</option>
                                                        <option value="suspended" <?= ($faculty['status'] === 'suspended') ? 'selected' : '' ?>>Suspended</option>
                                                    </select>
                                                </div>
                                            </div>

                                            <div class="modal-footer bg-light py-2 d-flex flex-wrap justify-content-between gap-2">
                                                <div>
                                                    <?php if (!$isHodMember && $userId !== $currentUserId): ?>
                                                        <button
                                                            type="button"
                                                            class="btn btn-outline-danger btn-sm js-remove-faculty"
                                                            data-faculty-id="<?= (int)$userId ?>"
                                                            data-faculty-name="<?= e($faculty['full_name']) ?>"
                                                        >
                                                            <i class="bi bi-trash me-1"></i> Delete Faculty
                                                        </button>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="d-flex gap-2">
                                                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                                                    <button type="submit" class="btn btn-primary btn-sm">
                                                        <i class="bi bi-save me-1"></i> Save Changes
                                                    </button>
                                                </div>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>

                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Delete action is placed inside Edit Faculty to keep the directory action column tidy. -->
<script>
(function () {
    // Delegated click handler avoids fragile inline JavaScript/HTML quoting.
    document.addEventListener('click', function (event) {
        const button = event.target.closest('.js-remove-faculty');
        if (!button) return;

        event.preventDefault();

        const facultyId = button.dataset.facultyId;
        const facultyName = button.dataset.facultyName || 'this faculty member';

        if (!facultyId) {
            window.alert('Faculty ID is missing. Refresh the page and try again.');
            return;
        }

        const confirmed = window.confirm(
            'PERMANENTLY DELETE ' + facultyName +
            '? This removes the faculty account and profile. If task history still references this account, the database will block deletion. This action cannot be undone.'
        );
        if (!confirmed) return;

        // Use the CSRF token from this edit modal, then fall back to the page.
        const modal = button.closest('.modal');
        let csrfInput = modal ? modal.querySelector('input[name="csrf_token"]') : null;
        if (!csrfInput) csrfInput = document.querySelector('input[name="csrf_token"]');

        if (!csrfInput || !csrfInput.value) {
            window.alert('Security token was not found. Refresh the page and try again.');
            return;
        }

        // Submit a separate POST so the edit form's required fields do not block removal.
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = '<?= e(base_url('faculty.php')) ?>';
        form.style.display = 'none';

        [
            ['action', 'remove_faculty'],
            ['target_user_id', String(facultyId)],
            ['csrf_token', csrfInput.value]
        ].forEach(function (pair) {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = pair[0];
            input.value = pair[1];
            form.appendChild(input);
        });

        document.body.appendChild(form);
        form.submit();
    });
})();
</script>

<!-- Responsibility form/table alignment fix -->
<style>
    #responsibilityModal .responsibility-table {
        width: 100%;
        table-layout: fixed;
    }
    #responsibilityModal .responsibility-table th,
    #responsibilityModal .responsibility-table td {
        vertical-align: middle;
        padding: 14px 16px;
    }
    #responsibilityModal .responsibility-table th:first-child,
    #responsibilityModal .responsibility-name-cell {
        width: 68%;
        overflow-wrap: anywhere;
    }
    #responsibilityModal .responsibility-action-heading,
    #responsibilityModal .responsibility-action-cell {
        width: 32%;
        text-align: center !important;
        white-space: nowrap;
    }
    #responsibilityModal .responsibility-delete-btn {
        min-width: 104px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 4px;
    }
    #responsibilityModal .responsibility-table tbody tr {
        height: 58px;
    }
    #responsibilityModal .text-secondary {
        color: #b7c4d8 !important;
    }
    @media (max-width: 575.98px) {
        #responsibilityModal .responsibility-table th,
        #responsibilityModal .responsibility-table td {
            padding: 10px 8px;
        }
        #responsibilityModal .responsibility-table th:first-child,
        #responsibilityModal .responsibility-name-cell {
            width: 60%;
        }
        #responsibilityModal .responsibility-action-heading,
        #responsibilityModal .responsibility-action-cell {
            width: 40%;
        }
        #responsibilityModal .responsibility-delete-btn {
            min-width: 86px;
        }
    }
</style>

<!-- Faculty modal visibility and scrolling fix -->
<style>
#addFacultyModal .modal-dialog,#responsibilityModal .modal-dialog,[id^="viewFacultyModal"] .modal-dialog,[id^="editFacultyModal"] .modal-dialog{max-width:min(960px,calc(100vw - 24px));margin:12px auto}
#addFacultyModal .modal-content,#responsibilityModal .modal-content,[id^="viewFacultyModal"] .modal-content,[id^="editFacultyModal"] .modal-content{background:#111c2e!important;color:#eaf0ff!important;border:1px solid #394866!important;border-radius:14px!important;overflow:hidden;box-shadow:0 22px 70px #0008!important}
#addFacultyModal .modal-header,#responsibilityModal .modal-header,[id^="viewFacultyModal"] .modal-header,[id^="editFacultyModal"] .modal-header{background:#2e2453!important;color:#fff!important;border-bottom:1px solid #4b3b76!important}
#addFacultyModal .modal-title,#responsibilityModal .modal-title,[id^="viewFacultyModal"] .modal-title,[id^="editFacultyModal"] .modal-title{color:#fff!important}
#addFacultyModal .modal-body,#responsibilityModal .modal-body,[id^="viewFacultyModal"] .modal-body,[id^="editFacultyModal"] .modal-body{color:#eaf0ff!important;max-height:calc(100vh - 190px);overflow-y:auto;overscroll-behavior:contain;scrollbar-width:thin;scrollbar-color:#7160a8 #172338}
#addFacultyModal label,#responsibilityModal label,[id^="editFacultyModal"] label{color:#eaf0ff!important;display:block;margin-bottom:.4rem;font-weight:600}
#addFacultyModal .form-control,#addFacultyModal .form-select,#addFacultyModal textarea,#responsibilityModal .form-control,#responsibilityModal .form-select,#responsibilityModal textarea,[id^="editFacultyModal"] .form-control,[id^="editFacultyModal"] .form-select,[id^="editFacultyModal"] textarea{min-height:42px;color:#f8fafc!important;background:#0b1728!important;border:1px solid #465775!important;border-radius:7px!important}
#addFacultyModal .form-control::placeholder,#responsibilityModal .form-control::placeholder,[id^="editFacultyModal"] .form-control::placeholder{color:#a8b6ca!important;opacity:1}
#addFacultyModal .form-control:focus,#addFacultyModal .form-select:focus,#responsibilityModal .form-control:focus,#responsibilityModal .form-select:focus,[id^="editFacultyModal"] .form-control:focus,[id^="editFacultyModal"] .form-select:focus{border-color:#a78bfa!important;box-shadow:0 0 0 .2rem #a78bfa33!important}
#addFacultyModal .form-check,#responsibilityModal .form-check,[id^="editFacultyModal"] .form-check{display:flex;align-items:center;gap:.65rem;padding:.45rem .6rem;margin:0 0 .25rem;border-radius:6px}
#addFacultyModal .form-check-input,#responsibilityModal .form-check-input,[id^="editFacultyModal"] .form-check-input{flex:0 0 auto;margin:0!important}
#addFacultyModal .modal-footer,#responsibilityModal .modal-footer,[id^="viewFacultyModal"] .modal-footer,[id^="editFacultyModal"] .modal-footer{display:flex;flex-wrap:wrap;gap:.5rem;background:#172338!important;border-top:1px solid #394866!important;padding:14px 20px!important}
#addFacultyModal .btn-close,#responsibilityModal .btn-close,[id^="viewFacultyModal"] .btn-close,[id^="editFacultyModal"] .btn-close{filter:invert(1) grayscale(100%) brightness(200%);opacity:.9}
#addFacultyModal .border,#responsibilityModal .border,[id^="editFacultyModal"] .border{border-color:#394866!important}
@media(max-width:767.98px){#addFacultyModal .modal-dialog,#responsibilityModal .modal-dialog,[id^="viewFacultyModal"] .modal-dialog,[id^="editFacultyModal"] .modal-dialog{max-width:calc(100vw - 16px);margin:8px auto}#addFacultyModal .modal-body,#responsibilityModal .modal-body,[id^="viewFacultyModal"] .modal-body,[id^="editFacultyModal"] .modal-body{max-height:calc(100vh - 170px);padding:16px!important}#addFacultyModal .modal-footer,#responsibilityModal .modal-footer,[id^="viewFacultyModal"] .modal-footer,[id^="editFacultyModal"] .modal-footer{padding:12px 16px!important}}
</style>

<?php
require_once __DIR__ . '/includes/footer.php';