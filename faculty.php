<?php
/**
 * CSE Department TaskHub - Dedicated Faculty Directory
 * 
 * PHP version 8.2+
 * Displays departmental faculty records retrieved via PDO prepared statements,
 * including academic designations, employee IDs, departmental portfolios,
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
// 1. Handle Profile / Status Updates (HOD and Administrator Only)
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
    $designation   = sanitize_input($_POST['designation'] ?? '');
    $department    = sanitize_input($_POST['department'] ?? 'Computer Science and Engineering');
    $phone         = sanitize_input($_POST['phone'] ?? '');
    $officeRoom    = sanitize_input($_POST['office_room'] ?? '');
    $qualification = sanitize_input($_POST['qualification'] ?? '');
    $specialization= sanitize_input($_POST['specialization'] ?? '');
    $statusInput   = sanitize_input($_POST['status'] ?? 'active');
    $status        = in_array($statusInput, ['active', 'inactive', 'suspended'], true) ? $statusInput : 'active';

    if ($targetUserId <= 0) {
        set_flash('danger', 'Invalid faculty user specified.');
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

        // 2. Update user status in users table
        $updateUserStmt = $pdo->prepare("UPDATE users SET status = :status WHERE id = :uid");
        $updateUserStmt->execute([
            ':status' => $status,
            ':uid'    => $targetUserId
        ]);

        // 3. Update or Insert faculty profile in faculty_profiles table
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
            $empIdDefault = 'CSE-FAC-' . str_pad((string)$targetUserId, 2, '0', STR_PAD_LEFT);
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

        $pdo->commit();

        log_activity('update_faculty_profile', 'faculty_profile', $targetUserId, [
            'updated_by'  => $currentUserId,
            'target_name' => $targetUser['full_name'],
            'status'      => $status,
            'designation' => $designation
        ]);

        set_flash('success', 'Faculty profile for ' . e($targetUser['full_name']) . ' updated successfully.');
    } catch (PDOException $e) {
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
$statusFilter   = sanitize_input($_GET['status'] ?? '');
$roleFilter     = sanitize_input($_GET['role'] ?? '');
$respFilter     = sanitize_input($_GET['resp'] ?? '');
$sortBy         = sanitize_input($_GET['sort'] ?? 'name');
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

    $taskCountRow = db_fetch_one("SELECT COUNT(*) AS c FROM task_assignments");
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
            <a href="<?= base_url('tasks/assign.php') ?>" class="btn btn-primary btn-sm shadow-sm">
                <i class="bi bi-clipboard2-plus me-1"></i> Assign Department Task
            </a>
        <?php endif; ?>
        <a href="<?= base_url('faculty.php') ?>" class="btn btn-outline-secondary btn-sm shadow-sm" title="Reset all views">
            <i class="bi bi-arrow-clockwise me-1"></i> Refresh
        </a>
    </div>
</div>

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
                    <option value="name" <?= ($sortBy === 'name') ? 'selected' : '' ?>>Sort: Name</option>
                    <option value="empid" <?= ($sortBy === 'empid') ? 'selected' : '' ?>>Sort: Employee ID</option>
                    <option value="desig" <?= ($sortBy === 'desig') ? 'selected' : '' ?>>Sort: Designation</option>
                    <option value="tasks" <?= ($sortBy === 'tasks') ? 'selected' : '' ?>>Sort: Tasks Assigned</option>
                </select>
            </div>

            <!-- Buttons -->
            <div class="col-12 col-lg-1 d-flex gap-1 justify-content-end">
                <button type="submit" class="btn btn-primary btn-sm flex-grow-1" title="Apply Filters">
                    <i class="bi bi-funnel"></i>
                </button>
                <?php if ($searchQuery !== '' || $deptFilter !== '' || $desigFilter !== '' || $statusFilter !== '' || $roleFilter !== '' || $respFilter !== '' || $sortBy !== 'name'): ?>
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
                            $formattedId = '#FAC-' . str_pad((string)($profileId > 0 ? $profileId : $userId), 2, '0', STR_PAD_LEFT);
                            $rolesList   = explode(', ', $faculty['system_roles'] ?? 'FACULTY');
                            $isHodMember = in_array('HOD', $rolesList, true);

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
                                    <?= e($faculty['employee_id']) ?>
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
                                                        <dd class="col-sm-7 fw-semibold font-monospace"><?= e($faculty['employee_id']) ?></dd>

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
                                                    Updating credentials for <strong><?= e($faculty['full_name']) ?></strong> (<?= e($faculty['employee_id']) ?>)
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

                                            <div class="modal-footer bg-light py-2">
                                                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                                                <button type="submit" class="btn btn-primary btn-sm">
                                                    <i class="bi bi-save me-1"></i> Save Changes
                                                </button>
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

<?php
require_once __DIR__ . '/includes/footer.php';
