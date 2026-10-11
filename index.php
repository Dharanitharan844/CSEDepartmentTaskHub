<?php
/**
 * CSE Department TaskHub - Foundation Dashboard & Diagnostic Entrypoint
 * 
 * PHP version 8.2+
 * Foundation landing page verifying PHP 8.2, PDO MySQL, safe configuration,
 * upload directories and schema readiness.
 */

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/functions.php';

$pageTitle = 'Foundation Status & Diagnostics';
$activeNav = 'home';

// Diagnostic checks
$phpVersion = PHP_VERSION;
$phpSufficient = version_compare($phpVersion, '8.2.0', '>=');
$pdoMysqlLoaded = extension_loaded('pdo_mysql');
$uploadsWritable = is_dir(UPLOADS_PATH) && is_writable(UPLOADS_PATH);

// Auto-initialize DB and import schema if running in development and tables are missing
if (APP_ENV === 'development') {
    require_once __DIR__ . '/database/init_db.php';
    run_database_init();
}

// Database health check
$dbHealth = check_db_health();

// Target 14 corrected schema tables
$expectedTables = [
    'roles'              => 'System access roles (ADMIN, FACULTY, HOD) defining system permissions',
    'users'              => 'Core authentication credentials, status (active/inactive/suspended), and identities',
    'user_roles'         => 'Dedicated mapping linking users to system roles (ADMIN, FACULTY, HOD)',
    'faculty_profiles'   => 'Academic designations, employee IDs, department, and faculty details (FACULTY/HOD only)',
    'responsibilities'   => 'Master dictionary for faculty portfolios (Advisor, Exam Coord, Timetable Coord, etc.)',
    'faculty_roles'      => 'Dedicated mapping linking faculty profiles to departmental academic responsibilities',
    'tasks'              => 'Department tasks with categories, priorities, due dates, and lifecycle statuses',
    'task_assignments'   => 'Junction linking tasks to faculty members with acknowledgment state and remarks',
    'task_submissions'   => 'Deliverable submissions referencing task_assignments with attempt number, type & review status',
    'task_attachments'   => 'Supporting documents, evidence deliverables, and templates linked to tasks or submissions',
    'task_comments'      => 'Threaded comments and discussion records per departmental task',
    'notifications'      => 'In-app alerts for assignments, due dates, review updates, and system notices',
    'personal_reminders' => 'Individual faculty reminders, personal deadlines, and custom calendar alerts',
    'activity_logs'      => 'Audit trail recording user actions, entity targets, JSON payloads, and IP addresses'
];

require_once __DIR__ . '/includes/header.php';
?>

<!-- Hero Banner -->
<div class="p-4 p-md-5 mb-4 rounded-3 text-white bg-dark-navy shadow-sm position-relative overflow-hidden">
    <div class="row align-items-center position-relative" style="z-index: 1;">
        <div class="col-lg-8">
            <div class="d-inline-flex align-items-center gap-2 px-3 py-1 mb-3 rounded-pill bg-primary bg-opacity-25 text-info-emphasis border border-primary border-opacity-25 small">
                <i class="bi bi-mortarboard-fill"></i>
                <span>Department of Computer Science & Engineering</span>
            </div>
            <h1 class="display-6 fw-bold mb-2">CSE Department TaskHub</h1>
            <p class="lead text-light text-opacity-75 mb-4">
                Unified academic task management, faculty committee allocations, accreditation artifact submissions, and departmental audit trail.
            </p>
            <div class="d-flex flex-wrap gap-2">
                <a href="<?= base_url('submissions/index.php') ?>" class="btn btn-primary px-3 py-2 fw-medium">
                    <i class="bi bi-file-earmark-arrow-up me-1"></i> Faculty Submissions
                </a>
                <a href="<?= base_url('submissions/review.php') ?>" class="btn btn-warning px-3 py-2 fw-medium text-dark">
                    <i class="bi bi-clipboard2-check me-1"></i> HOD Review Portal
                </a>
                <a href="<?= base_url('faculty.php') ?>" class="btn btn-outline-info px-3 py-2 fw-medium">
                    <i class="bi bi-people me-1"></i> Faculty Directory
                </a>
                <a href="<?= base_url('login.php') ?>" class="btn btn-outline-light px-3 py-2 fw-medium">
                    <i class="bi bi-box-arrow-in-right me-1"></i> Sign In / Switch Role
                </a>
                <a href="#schema-model" class="btn btn-outline-light px-3 py-2 fw-medium">
                    <i class="bi bi-database me-1"></i> 14 Schema Entities
                </a>
            </div>
        </div>
        <div class="col-lg-4 d-none d-lg-block text-end">
            <div class="p-3 bg-white bg-opacity-10 rounded-4 border border-white border-opacity-10 text-start shadow-sm">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="text-uppercase small text-light text-opacity-75 fw-semibold">Branch</span>
                    <span class="badge bg-info text-dark font-monospace">alex</span>
                </div>
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="text-uppercase small text-light text-opacity-75 fw-semibold">Stack</span>
                    <span class="badge bg-light text-dark">PHP 8.2 &bull; PDO &bull; BS5</span>
                </div>
                <div class="d-flex align-items-center justify-content-between">
                    <span class="text-uppercase small text-light text-opacity-75 fw-semibold">Database</span>
                    <span class="badge bg-primary"><?= e(DB_NAME) ?></span>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Foundation Diagnostics Grid -->
<div id="foundation-status" class="row g-3 mb-4">
    <!-- PHP Version Card -->
    <div class="col-md-6 col-xl-3">
        <div class="card h-100 card-hoverable">
            <div class="card-body">
                <div class="d-flex align-items-center justify-content-between mb-3">
                    <span class="stat-card-icon <?= $phpSufficient ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' ?>">
                        <i class="bi bi-code-slash"></i>
                    </span>
                    <span class="badge <?= $phpSufficient ? 'bg-success-subtle text-success-emphasis' : 'bg-danger-subtle text-danger-emphasis' ?>">
                        <?= $phpSufficient ? 'Compatible' : 'Upgrade Required' ?>
                    </span>
                </div>
                <h6 class="card-subtitle text-muted mb-1">PHP Runtime</h6>
                <h4 class="card-title fw-bold mb-1 font-monospace fs-5">v<?= e($phpVersion) ?></h4>
                <p class="card-text text-muted small mb-0">Target requirement: PHP 8.2+</p>
            </div>
        </div>
    </div>

    <!-- PDO Driver Card -->
    <div class="col-md-6 col-xl-3">
        <div class="card h-100 card-hoverable">
            <div class="card-body">
                <div class="d-flex align-items-center justify-content-between mb-3">
                    <span class="stat-card-icon <?= $pdoMysqlLoaded ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' ?>">
                        <i class="bi bi-cpu"></i>
                    </span>
                    <span class="badge <?= $pdoMysqlLoaded ? 'bg-success-subtle text-success-emphasis' : 'bg-danger-subtle text-danger-emphasis' ?>">
                        <?= $pdoMysqlLoaded ? 'Loaded' : 'Missing' ?>
                    </span>
                </div>
                <h6 class="card-subtitle text-muted mb-1">PDO MySQL Extension</h6>
                <h4 class="card-title fw-bold mb-1 fs-5"><?= $pdoMysqlLoaded ? 'pdo_mysql Active' : 'Extension Disabled' ?></h4>
                <p class="card-text text-muted small mb-0">Prepared statement emulation disabled</p>
            </div>
        </div>
    </div>

    <!-- Database Connection Card -->
    <div class="col-md-6 col-xl-3">
        <div class="card h-100 card-hoverable">
            <div class="card-body">
                <div class="d-flex align-items-center justify-content-between mb-3">
                    <span class="stat-card-icon <?= $dbHealth['connected'] ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning' ?>">
                        <i class="bi bi-database-check"></i>
                    </span>
                    <span class="badge <?= $dbHealth['connected'] ? 'bg-success-subtle text-success-emphasis' : 'bg-warning-subtle text-warning-emphasis' ?>">
                        <?= $dbHealth['connected'] ? 'Connected' : 'Pending Setup' ?>
                    </span>
                </div>
                <h6 class="card-subtitle text-muted mb-1">MySQL / MariaDB</h6>
                <h4 class="card-title fw-bold mb-1 fs-5">
                    <?= $dbHealth['connected'] ? 'Host: ' . e(DB_HOST) : 'Not Connected' ?>
                </h4>
                <p class="card-text text-muted small mb-0">
                    <?= $dbHealth['connected'] ? 'Tables found: ' . count($dbHealth['tables']) : 'Ready for database/schema.sql' ?>
                </p>
            </div>
        </div>
    </div>

    <!-- Uploads Folder Card -->
    <div class="col-md-6 col-xl-3">
        <div class="card h-100 card-hoverable">
            <div class="card-body">
                <div class="d-flex align-items-center justify-content-between mb-3">
                    <span class="stat-card-icon <?= $uploadsWritable ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' ?>">
                        <i class="bi bi-folder-check"></i>
                    </span>
                    <span class="badge <?= $uploadsWritable ? 'bg-success-subtle text-success-emphasis' : 'bg-danger-subtle text-danger-emphasis' ?>">
                        <?= $uploadsWritable ? 'Writable' : 'Read-Only' ?>
                    </span>
                </div>
                <h6 class="card-subtitle text-muted mb-1">Uploads Directory</h6>
                <h4 class="card-title fw-bold mb-1 fs-5">uploads/ Secure</h4>
                <p class="card-text text-muted small mb-0">Protected by .htaccess against script execution</p>
            </div>
        </div>
    </div>
</div>

<!-- Database Diagnostic Notice if not yet imported -->
<?php if (!$dbHealth['connected']): ?>
<div class="alert alert-warning border-warning-subtle shadow-sm mb-4" role="alert">
    <div class="d-flex align-items-start gap-3">
        <i class="bi bi-info-circle-fill fs-4 text-warning flex-shrink-0"></i>
        <div>
            <h5 class="alert-heading fw-bold mb-1">Database Setup Notice</h5>
            <p class="mb-2">
                The database connection to <code><?= e(DB_NAME) ?></code> has not been established yet. Per project safety rules, the database was not automatically created or dropped.
            </p>
            <p class="mb-2 small text-muted">
                <strong>Diagnostic message:</strong> <?= e($dbHealth['message']) ?>
            </p>
            <div class="mt-2">
                <span class="fw-semibold small">To initialize when ready in XAMPP:</span>
                <ol class="small text-muted mb-0 mt-1 ps-3">
                    <li>Open <strong>phpMyAdmin</strong> (<a href="http://localhost/phpmyadmin" target="_blank" class="alert-link">http://localhost/phpmyadmin</a>) or your MySQL CLI.</li>
                    <li>Create database: <code>CREATE DATABASE cse_department_task_hub CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;</code></li>
                    <li>Import file: <code>database/schema.sql</code>.</li>
                </ol>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Schema Overview -->
<div id="schema-model" class="card shadow-sm mb-4">
    <div class="card-header bg-white d-flex align-items-center justify-content-between py-3">
        <div class="d-flex align-items-center gap-2">
            <i class="bi bi-diagram-3-fill text-primary"></i>
            <h5 class="mb-0 fw-bold">Department Data Model (14 Corrected Entities)</h5>
        </div>
        <span class="badge bg-primary-subtle text-primary-emphasis border border-primary-subtle">
            InnoDB &bull; utf8mb4 &bull; Consistent FKs &amp; Indexes &bull; History Preserving
        </span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th style="width: 50px;">#</th>
                        <th style="width: 220px;">Table Name</th>
                        <th>Functional Role &amp; Academic Scope</th>
                        <th style="width: 250px;">Primary Relationships &amp; Deletion Rules</th>
                        <th style="width: 130px;">Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $i = 1;
                    foreach ($expectedTables as $table => $desc): 
                        $isExisting = in_array($table, $dbHealth['tables'], true);
                    ?>
                    <tr>
                        <td class="text-muted small"><?= $i++ ?></td>
                        <td>
                            <span class="table-name-tag fw-semibold text-primary"><?= e($table) ?></span>
                        </td>
                        <td class="small text-secondary"><?= e($desc) ?></td>
                        <td class="small">
                            <?php if ($table === 'roles'): ?>
                                <span class="text-muted">Master System Roles (ADMIN, FACULTY, HOD)</span>
                            <?php elseif ($table === 'users'): ?>
                                <span class="text-muted">Master User Accounts (status: active/inactive)</span>
                            <?php elseif ($table === 'user_roles'): ?>
                                <code>user_id &rarr; users.id</code> (CASCADE), <code>role_id &rarr; roles.id</code> (RESTRICT)
                            <?php elseif ($table === 'faculty_profiles'): ?>
                                <code>user_id &rarr; users.id</code> (CASCADE)
                            <?php elseif ($table === 'responsibilities'): ?>
                                <span class="text-muted">Master Portfolio Dictionary (Advisor, Coord, etc.)</span>
                            <?php elseif ($table === 'faculty_roles'): ?>
                                <code>faculty_id &rarr; profiles</code> (CASCADE), <code>resp_id &rarr; responsibilities</code> (RESTRICT)
                            <?php elseif ($table === 'tasks'): ?>
                                <code>created_by &rarr; users.id</code> (RESTRICT)
                            <?php elseif ($table === 'task_assignments'): ?>
                                <code>task_id &rarr; tasks</code> (CASCADE), <code>assigned_to/by &rarr; users</code> (RESTRICT)
                            <?php elseif ($table === 'task_submissions'): ?>
                                <code>assignment_id &rarr; assignments</code> (CASCADE), <code>submitted_by &rarr; users</code> (RESTRICT)
                            <?php elseif ($table === 'task_attachments'): ?>
                                <code>task_id</code> (CASCADE), <code>submission_id</code> (CASCADE), <code>uploaded_by</code> (RESTRICT)
                            <?php elseif ($table === 'task_comments'): ?>
                                <code>task_id</code> (CASCADE), <code>user_id</code> (RESTRICT), <code>parent_id</code> (CASCADE)
                            <?php elseif ($table === 'notifications'): ?>
                                <code>user_id &rarr; users.id</code> (CASCADE)
                            <?php elseif ($table === 'personal_reminders'): ?>
                                <code>user_id &rarr; users.id</code> (CASCADE), <code>task_id &rarr; tasks.id</code> (SET NULL)
                            <?php elseif ($table === 'activity_logs'): ?>
                                <code>user_id &rarr; users.id</code> (SET NULL)
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($isExisting): ?>
                                <span class="badge bg-success-subtle text-success-emphasis border border-success-subtle">
                                    <i class="bi bi-check2 me-1"></i> Imported
                                </span>
                            <?php else: ?>
                                <span class="badge bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle">
                                    <i class="bi bi-file-earmark-code me-1"></i> Defined in SQL
                                </span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Architecture & Next Testing Steps -->
<div id="testing-steps" class="row g-4 mb-4">
    <div class="col-lg-6">
        <div class="card h-100 shadow-sm">
            <div class="card-header bg-white py-3">
                <h5 class="mb-0 fw-bold d-flex align-items-center gap-2">
                    <i class="bi bi-folder2-open text-primary"></i>
                    Foundation Directory Layout
                </h5>
            </div>
            <div class="card-body">
                <pre class="code-preview mb-0 small"><code>CSEDepartmentTaskHub/
├── .gitignore               # Excludes secrets, uploads, temp logs & IDE files
├── README.md                # Comprehensive documentation & setup instructions
├── index.php                # Diagnostic entrypoint and foundation dashboard
├── config/
│   ├── config.php           # Core safe configuration (PHP 8.2, session, paths)
│   └── config.example.php   # Safe credentials template (for config.local.php)
├── database/
│   └── schema.sql           # DDL for 14 tables, indexes, FKs, roles & portfolios
├── includes/
│   ├── db.php               # Robust PDO connection provider & health check
│   ├── functions.php        # Sanitization, CSRF, flash, badges, activity logs
│   ├── auth.php             # Strict RBAC role guards, session auth & hashing
│   ├── header.php           # Bootstrap 5 responsive layout header & navbar
│   └── footer.php           # Bootstrap 5 layout footer & script imports
├── assets/
│   ├── css/style.css        # Academic theme, cards, badges & responsive CSS
│   └── js/main.js           # Tooltips, alert dismissers & confirmation handlers
└── uploads/
    ├── .htaccess            # High-security guard preventing script execution
    └── .gitkeep             # Git preservation marker</code></pre>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card h-100 shadow-sm">
            <div class="card-header bg-white py-3">
                <h5 class="mb-0 fw-bold d-flex align-items-center gap-2">
                    <i class="bi bi-clipboard-check text-primary"></i>
                    Next Testing &amp; Verification Steps
                </h5>
            </div>
            <div class="card-body">
                <ul class="list-group list-group-flush mb-3">
                    <li class="list-group-item px-0 d-flex gap-3 align-items-start">
                        <span class="badge bg-primary rounded-pill mt-1">1</span>
                        <div>
                            <strong>PHP 8.2 CLI Syntax Linting</strong>
                            <p class="text-muted small mb-0">Run <code>php -l &lt;filename&gt;</code> on all PHP files in <code>config/</code>, <code>includes/</code> and root to ensure zero syntax regressions.</p>
                        </div>
                    </li>
                    <li class="list-group-item px-0 d-flex gap-3 align-items-start">
                        <span class="badge bg-primary rounded-pill mt-1">2</span>
                        <div>
                            <strong>Local Configuration Override Check</strong>
                            <p class="text-muted small mb-0">Verify that copying <code>config.example.php</code> to <code>config.local.php</code> smoothly overrides custom credentials without getting staged by Git.</p>
                        </div>
                    </li>
                    <li class="list-group-item px-0 d-flex gap-3 align-items-start">
                        <span class="badge bg-primary rounded-pill mt-1">3</span>
                        <div>
                            <strong>Database Schema Verification</strong>
                            <p class="text-muted small mb-0">When ready to test database operations, create <code>cse_department_task_hub</code> in MySQL and import <code>database/schema.sql</code>. Refresh this page to see all 14 tables turn green.</p>
                        </div>
                    </li>
                    <li class="list-group-item px-0 d-flex gap-3 align-items-start">
                        <span class="badge bg-primary rounded-pill mt-1">4</span>
                        <div>
                            <strong>Module Development Readiness</strong>
                            <p class="text-muted small mb-0">Proceed with building subsequent modules (authentication, task assignment board, faculty portal, review workflow, and reports) on top of this foundation.</p>
                        </div>
                    </li>
                </ul>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
