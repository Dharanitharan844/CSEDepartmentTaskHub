<?php
/**
 * CSE Department TaskHub - HOD Task Creation & Delegation Interface
 *
 * PHP version 8.2+
 * Enables HOD and Administrators to create departmental tasks,
 * assign them to eligible faculty members, and initiate notifications.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/notifications.php';

// Route Guard: HOD or System Admin
require_role(['HOD', 'ADMIN']);

$userId = current_user_id();
$pageTitle = 'Assign Department Task';
$activeNav = 'tasks';

// Fetch active faculty members.
// Exclude HOD accounts and the currently logged-in assigner.
$facultyList = db_fetch_all("
    SELECT
        u.id,
        u.full_name,
        u.email,
        fp.designation,
        fp.phone,
        fp.employee_id,
        (
            SELECT GROUP_CONCAT(DISTINCT resp.code ORDER BY resp.code SEPARATOR ',')
            FROM faculty_roles frp
            JOIN responsibilities resp ON resp.id = frp.responsibility_id
            WHERE frp.faculty_id = fp.id
        ) AS responsibility_codes
    FROM users u
    LEFT JOIN faculty_profiles fp ON fp.user_id = u.id
    WHERE u.status = 'active'
      AND u.id <> :current_user_id
      AND EXISTS (
          SELECT 1
          FROM user_roles fur
          JOIN roles fr ON fr.id = fur.role_id
          WHERE fur.user_id = u.id
            AND fr.name = 'FACULTY'
      )
      AND NOT EXISTS (
          SELECT 1
          FROM user_roles hur
          JOIN roles hr ON hr.id = hur.role_id
          WHERE hur.user_id = u.id
            AND hr.name = 'HOD'
      )
    ORDER BY u.full_name ASC
", [':current_user_id' => $userId]);

// Load actual department portfolios. "Advisor / All Faculty" is a special
// broadcast option: it intentionally displays every active faculty recipient.
$allPortfolios = db_fetch_all("
    SELECT code, display_name
    FROM responsibilities
    ORDER BY display_name ASC
");

// Advisor portfolios share the all-faculty behavior, rather than producing
// a separate filtered advisor entry with fewer recipients.
$portfolioOptions = array_values(array_filter(
    $allPortfolios,
    static function (array $portfolio): bool {
        return stripos(
            ($portfolio['display_name'] ?? '') . ' ' . ($portfolio['code'] ?? ''),
            'advisor'
        ) === false;
    }
));
$validPortfolioCodes = array_column($portfolioOptions, 'code');

// Validate submitted faculty IDs against the actual allowed list.
$allowedFacultyIds = array_map(
    'intval',
    array_column($facultyList, 'id')
);

$errors = [];

$formData = [
    'title'       => '',
    'description' => '',
    'category'    => 'Accreditation',
    'priority'    => 'medium',
    'due_date'    => date('Y-m-d\TH:i', strtotime('+5 days 17:00')),
    'faculty_ids' => [],
    'responsibility_code' => 'advisor_all',
    'remarks'     => ''
];

// Handle task assignment form
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $submittedToken = $_POST['csrf_token'] ?? null;

    if (!validate_csrf_token($submittedToken)) {
        $errors[] = 'Security verification failed (CSRF token mismatch). Please refresh and try again.';
    }

    $title = sanitize_input($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $category = sanitize_input($_POST['category'] ?? 'General');
    $priority = strtolower(
        sanitize_input($_POST['priority'] ?? 'medium')
    );

    $dueDateRaw = sanitize_input($_POST['due_date'] ?? '');

    $rawFacultyIds = (array) ($_POST['faculty_ids'] ?? []);

    $facultyIds = array_values(
        array_unique(
            array_filter(
                array_map('intval', $rawFacultyIds),
                fn($id) => $id > 0
            )
        )
    );

    $remarks = trim($_POST['remarks'] ?? '');
    $responsibilityCode = sanitize_input($_POST['responsibility_code'] ?? 'advisor_all');

    $formData = [
        'title'       => $title,
        'description' => $description,
        'category'    => $category,
        'priority'    => $priority,
        'due_date'    => $dueDateRaw,
        'faculty_ids' => $facultyIds,
        'responsibility_code' => $responsibilityCode,
        'remarks'     => $remarks
    ];

    // Validate title
    if ($title === '') {
        $errors[] = 'Task title is required.';
    } elseif (mb_strlen($title) > 255) {
        $errors[] = 'Task title cannot exceed 255 characters.';
    }

    // Validate priority
    if (!in_array(
        $priority,
        ['low', 'medium', 'high', 'urgent'],
        true
    )) {
        $errors[] = 'Please select a valid priority level.';
    }

    // Validate deadline
    $formattedDueDate = null;

    if ($dueDateRaw !== '') {
        try {
            $dt = new DateTime($dueDateRaw);
            $formattedDueDate = $dt->format('Y-m-d H:i:s');

            if ($dt <= new DateTime()) {
                $errors[] = 'Target completion deadline must be a future date and time.';
            }

        } catch (Exception) {
            $errors[] = 'Invalid target deadline date and time format.';
        }
    } else {
        $errors[] = 'A target completion deadline is required.';
    }

    // Validate portfolio selection and calculate eligible faculty on the server.
    $validPortfolio = ($responsibilityCode === 'advisor_all')
        || in_array($responsibilityCode, $validPortfolioCodes, true);

    if (!$validPortfolio) {
        $errors[] = 'Please select a valid department responsibility.';
    }

    $eligibleFacultyIds = [];
    if ($validPortfolio) {
        foreach ($facultyList as $fac) {
            $codes = array_filter(explode(',', (string) ($fac['responsibility_codes'] ?? '')));
            if ($responsibilityCode === 'advisor_all'
                || in_array($responsibilityCode, $codes, true)) {
                $eligibleFacultyIds[] = (int) $fac['id'];
            }
        }
    }

    // Keep the original active Faculty-only/HOD-exclusion validation, and
    // additionally reject recipients outside the chosen portfolio.
    if (empty($facultyIds)) {
        $errors[] = 'Please select at least one faculty member to assign this task to.';
    } elseif (array_diff($facultyIds, $allowedFacultyIds)) {
        $errors[] = 'Invalid recipient selection. Only active faculty members excluding HOD accounts can be assigned.';
    } elseif ($validPortfolio && array_diff($facultyIds, $eligibleFacultyIds)) {
        $errors[] = 'Recipient selection does not match the chosen responsibility. Select only faculty displayed for that portfolio.';
    }

    // Create task when validation passes
    if (empty($errors)) {

        $createdAssignments = [];
        $taskId = 0;

        try {

            $pdo = get_db_connection();

            $pdo->beginTransaction();

            // Insert new task
            $taskStmt = $pdo->prepare("
                INSERT INTO tasks (
                    title,
                    description,
                    category,
                    priority,
                    status,
                    due_date,
                    created_by,
                    created_at
                )
                VALUES (
                    :title,
                    :desc,
                    :cat,
                    :prio,
                    'assigned',
                    :due,
                    :by,
                    NOW()
                )
            ");

            $taskStmt->execute([
                ':title' => $title,
                ':desc'  => $description ?: null,
                ':cat'   => $category,
                ':prio'  => $priority,
                ':due'   => $formattedDueDate,
                ':by'    => $userId
            ]);

            $taskId = (int) $pdo->lastInsertId();

            // Create assignments for selected faculty
            $assignStmt = $pdo->prepare("
                INSERT INTO task_assignments (
                    task_id,
                    assigned_to,
                    assigned_by,
                    status,
                    remarks,
                    assigned_at
                )
                VALUES (
                    :tid,
                    :to,
                    :by,
                    'pending',
                    :rem,
                    NOW()
                )
            ");

            foreach ($facultyIds as $facId) {

                $assignStmt->execute([
                    ':tid' => $taskId,
                    ':to'  => $facId,
                    ':by'  => $userId,
                    ':rem' => $remarks ?: null
                ]);

                $assignmentId = (int) $pdo->lastInsertId();

                $createdAssignments[] = [
                    'assignment_id' => $assignmentId,
                    'faculty_id'    => $facId
                ];
            }

            // Maintain activity audit trail
            log_activity(
                'task_create_and_assign',
                'tasks',
                $taskId,
                [
                    'title'         => $title,
                    'faculty_count' => count($facultyIds),
                    'recipients'    => $facultyIds
                ],
                $userId
            );

            // Commit before sending external notifications
            $pdo->commit();

        } catch (Throwable $e) {

            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $errors[] = 'Failed to assign task: ' . $e->getMessage();
        }

        // Notify faculty after successful database assignment
        if ($taskId > 0 && !empty($createdAssignments)) {

            $notificationWarnings = [];

            foreach ($createdAssignments as $asgn) {

                $facId = $asgn['faculty_id'];
                $assignmentId = $asgn['assignment_id'];

                $notifTitle = "New Task Assigned: {$title}";

                $notifMsg =
                    "You have been assigned to '{$title}'. " .
                    "Category: {$category}. " .
                    "Deadline: " .
                    format_datetime($formattedDueDate) .
                    ($remarks ? ". Remarks: {$remarks}" : "");

                try {

                    $dispatchResult = notify_user(
                        $facId,
                        $notifTitle,
                        $notifMsg,
                        'task_assigned',
                        'task_assignments',
                        $assignmentId,
                        [
                            'deadline' => format_datetime(
                                $formattedDueDate
                            ),
                            'action_url' =>
                                "submissions/submit.php?assignment_id={$assignmentId}"
                        ]
                    );

                    if (
                        ($dispatchResult['email']['status'] ?? '')
                        === 'failed'
                    ) {
                        $notificationWarnings[] =
                            "Email to faculty member #{$facId} could not be delivered.";
                    }

                } catch (Throwable $notifEx) {

                    error_log(
                        "[CSEDepartmentTaskHub] Notification dispatch failure for faculty {$facId}: " .
                        $notifEx->getMessage()
                    );

                    $notificationWarnings[] =
                        "Notification could not be dispatched to faculty member #{$facId}.";
                }
            }

            if (!empty($notificationWarnings)) {

                set_flash(
                    'warning',
                    "Task '{$title}' created and assigned to " .
                    count($facultyIds) .
                    " faculty recipient(s). Note: Some notifications had delivery warnings (" .
                    implode(' ', $notificationWarnings) .
                    ")."
                );

            } else {

                set_flash(
                    'success',
                    "Task '{$title}' created and assigned to " .
                    count($facultyIds) .
                    " faculty recipient(s). Notification requests processed."
                );
            }

            redirect('tasks/index.php');
        }
    }
}

require_once dirname(__DIR__) . '/includes/header.php';
?>

<!-- TASK ASSIGNMENT PAGE -->

<div class="row justify-content-center mb-4">
    <div class="col-lg-10">

        <!-- Breadcrumb -->
        <nav aria-label="breadcrumb" class="mb-3">
            <ol class="breadcrumb small">

                <li class="breadcrumb-item">
                    <a href="<?= base_url('tasks/index.php') ?>"
                       class="text-decoration-none">
                        Tasks
                    </a>
                </li>

                <li class="breadcrumb-item active"
                    aria-current="page">
                    Assign Task
                </li>

            </ol>
        </nav>

        <!-- Page Header -->
        <div class="d-flex align-items-center justify-content-between mb-4">

            <div>
                <h1 class="h3 fw-bold mb-1">
                    Assign Department Task
                </h1>

                <p class="text-secondary small mb-0">
                    Delegate responsibilities to faculty members
                    and initiate assignment notifications.
                </p>
            </div>

            <a href="<?= base_url('tasks/index.php') ?>"
               class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-arrow-left me-1"></i>
                Back to Tasks
            </a>

        </div>

        <!-- Error Messages -->
        <?php if (!empty($errors)): ?>

            <div class="alert alert-danger shadow-sm mb-4"
                 role="alert">

                <h6 class="alert-heading fw-bold mb-2">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i>
                    Please resolve the following issues:
                </h6>

                <ul class="mb-0 ps-3 small">
                    <?php foreach ($errors as $err): ?>
                        <li><?= e($err) ?></li>
                    <?php endforeach; ?>
                </ul>

            </div>

        <?php endif; ?>

        <!-- Main Assignment Card -->
        <div class="card shadow-sm border-0">

            <div class="card-header bg-white py-3 border-bottom d-flex align-items-center justify-content-between">

                <div class="d-flex align-items-center gap-2">

                    <i class="bi bi-clipboard2-plus text-primary fs-5"></i>

                    <h5 class="mb-0 fw-bold">
                        Task Specification &amp; Delegation
                    </h5>

                </div>

                <span class="badge bg-primary-subtle text-primary border border-primary-subtle small">
                    Automatic Notifications
                </span>

            </div>

            <div class="card-body p-4">

                <form action="<?= base_url('tasks/assign.php') ?>"
                      method="POST"
                      id="form-assign-task">

                    <?= csrf_field() ?>

                    <!-- Task Title -->
                    <div class="mb-3">

                        <label for="title"
                               class="form-label fw-semibold">
                            Task Title
                            <span class="text-danger">*</span>
                        </label>

                        <input
                            type="text"
                            name="title"
                            id="title"
                            class="form-control form-control-lg"
                            placeholder="e.g. NBA Criteria 4 Attainment Compilation"
                            value="<?= e($formData['title']) ?>"
                            required
                            autofocus
                        >

                    </div>

                    <!-- Category / Priority / Deadline -->
                    <div class="row g-3 mb-3">

                        <div class="col-md-4">

                            <label for="category"
                                   class="form-label fw-semibold">
                                Academic Category
                            </label>

                            <select name="category"
                                    id="category"
                                    class="form-select">

                                <?php
                                $categories = [
                                    'Accreditation',
                                    'Examination',
                                    'Infrastructure',
                                    'Curriculum',
                                    'Student Affairs',
                                    'Admissions',
                                    'General'
                                ];

                                foreach ($categories as $cat):
                                ?>

                                    <option value="<?= e($cat) ?>"
                                        <?= $formData['category'] === $cat ? 'selected' : '' ?>>
                                        <?= e($cat) ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <div class="col-md-4">

                            <label for="priority"
                                   class="form-label fw-semibold">
                                Priority Level
                            </label>

                            <select name="priority"
                                    id="priority"
                                    class="form-select">

                                <option value="low"
                                    <?= $formData['priority'] === 'low' ? 'selected' : '' ?>>
                                    Low
                                </option>

                                <option value="medium"
                                    <?= $formData['priority'] === 'medium' ? 'selected' : '' ?>>
                                    Medium (Standard)
                                </option>

                                <option value="high"
                                    <?= $formData['priority'] === 'high' ? 'selected' : '' ?>>
                                    High
                                </option>

                                <option value="urgent"
                                    <?= $formData['priority'] === 'urgent' ? 'selected' : '' ?>>
                                    Urgent
                                </option>

                            </select>

                        </div>

                        <div class="col-md-4">

                            <label for="due_date"
                                   class="form-label fw-semibold">
                                Target Deadline
                                <span class="text-danger">*</span>
                            </label>

                            <input
                                type="datetime-local"
                                name="due_date"
                                id="due_date"
                                class="form-control"
                                value="<?= e($formData['due_date']) ?>"
                                required
                            >

                        </div>

                    </div>

                    <!-- Detailed Instructions -->
                    <div class="mb-3">

                        <label for="description"
                               class="form-label fw-semibold">
                            Detailed Instructions &amp; Scope
                        </label>

                        <textarea
                            name="description"
                            id="description"
                            rows="4"
                            class="form-control"
                            placeholder="Provide background context, specific requirements, artifact templates or deliverables required..."
                        ><?= e($formData['description']) ?></textarea>

                    </div>

                    <!-- Responsibility-based faculty recipient filter -->
                    <div class="mb-3">
                        <label for="responsibility_code" class="form-label fw-semibold">
                            Assign By Responsibility / Portfolio
                        </label>
                        <select name="responsibility_code"
                                id="responsibility_code"
                                class="form-select">
                            <option value="advisor_all" <?= $formData['responsibility_code'] === 'advisor_all' ? 'selected' : '' ?>>
                                Advisor / All Faculty
                            </option>
                            <?php foreach ($portfolioOptions as $portfolio): ?>
                                <option value="<?= e($portfolio['code']) ?>"
                                    <?= $formData['responsibility_code'] === $portfolio['code'] ? 'selected' : '' ?>>
                                    <?= e($portfolio['display_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text small">
                            Advisor shows every active faculty member. Other portfolios show only faculty
                            mapped to that responsibility. Choose the recipients below to assign the task.
                        </div>
                    </div>

                    <!-- Faculty Recipients -->
                    <div class="mb-4">

                        <div class="d-flex align-items-center justify-content-between mb-2">

                            <label class="form-label fw-semibold mb-0">
                                Assigned Faculty Recipients
                                <span class="text-danger">*</span>
                            </label>

                            <div class="btn-group btn-group-sm">

                                <button
                                    type="button"
                                    class="btn btn-outline-secondary"
                                    id="btn-select-all">
                                    Select All
                                </button>

                                <button
                                    type="button"
                                    class="btn btn-outline-secondary"
                                    id="btn-clear-all">
                                    Clear
                                </button>

                            </div>

                        </div>

                        <p id="portfolio-match-count" class="small mb-2 text-info" aria-live="polite"></p>
                        <div id="portfolio-no-match" class="alert alert-warning small py-2 d-none" role="status">
                            No active faculty member is mapped to this responsibility yet.
                            Assign the portfolio to a faculty profile before creating this task.
                        </div>

                        <div
                            class="border rounded-3 p-3 bg-light"
                            style="max-height:250px; overflow-y:auto;"
                        >

                            <?php if (empty($facultyList)): ?>

                                <p class="text-muted small mb-0">
                                    No active faculty accounts available.
                                </p>

                            <?php else: ?>

                                <div class="row g-2">

                                    <?php foreach ($facultyList as $fac):

                                        $isChecked = in_array(
                                            (int) $fac['id'],
                                            $formData['faculty_ids'],
                                            true
                                        );
                                    ?>

                                        <div class="col-md-6 portfolio-faculty-row"
                                             data-portfolio-codes="<?= e((string) ($fac['responsibility_codes'] ?? '')) ?>">

                                            <div class="form-check p-2 bg-white rounded border border-light-subtle d-flex align-items-center gap-2">

                                                <input
                                                    class="form-check-input ms-1 faculty-checkbox"
                                                    type="checkbox"
                                                    name="faculty_ids[]"
                                                    value="<?= (int) $fac['id'] ?>"
                                                    id="fac_<?= (int) $fac['id'] ?>"
                                                    <?= $isChecked ? 'checked' : '' ?>
                                                >

                                                <label
                                                    class="form-check-label w-100 cursor-pointer small"
                                                    for="fac_<?= (int) $fac['id'] ?>"
                                                >

                                                    <div class="fw-semibold text-dark">
                                                        <?= e($fac['full_name']) ?>
                                                    </div>

                                                    <div class="text-muted"
                                                         style="font-size:0.75rem;">

                                                        <?= e($fac['designation'] ?? 'Faculty') ?>

                                                        &bull;

                                                        <?= e($fac['email']) ?>

                                                        <?php if (!empty($fac['phone'])): ?>

                                                            &bull;

                                                            <i class="bi bi-phone"></i>

                                                            <?= e($fac['phone']) ?>

                                                        <?php endif; ?>

                                                    </div>

                                                </label>

                                            </div>

                                        </div>

                                    <?php endforeach; ?>

                                </div>

                            <?php endif; ?>

                        </div>

                    </div>

                    <!-- Remarks -->
                    <div class="mb-4">

                        <label for="remarks"
                               class="form-label fw-semibold">
                            Assignment Remarks / Notes
                        </label>

                        <input
                            type="text"
                            name="remarks"
                            id="remarks"
                            class="form-control"
                            placeholder="e.g. Please coordinate with the accreditation committee"
                            value="<?= e($formData['remarks']) ?>"
                        >

                        <div class="form-text small">
                            These notes will be displayed in
                            notifications sent to the faculty.
                        </div>

                    </div>

                    <!-- Notification Information -->
                    <div class="alert alert-info border-info-subtle bg-info-subtle d-flex align-items-center gap-3 py-2 px-3 mb-4 rounded-3 small">

                        <i class="bi bi-info-circle-fill text-info fs-5 flex-shrink-0"></i>

                        <div>
                            <strong>Assignment Notifications:</strong>
                            After saving the task, TaskHub initiates
                            notifications for selected faculty.
                            Email and SMS delivery depend on the
                            notification services configured in the system.
                        </div>

                    </div>

                    <!-- Submit -->
                    <div class="d-flex align-items-center justify-content-end gap-2">

                        <a href="<?= base_url('tasks/index.php') ?>"
                           class="btn btn-light border px-4">
                            Cancel
                        </a>

                        <button
                            type="submit"
                            class="btn btn-primary px-4 fw-semibold shadow-sm"
                        >
                            <i class="bi bi-send-fill me-1"></i>
                            Create Task &amp; Dispatch Notifications
                        </button>

                    </div>

                </form>

            </div>

        </div>

    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const portfolioSelect = document.getElementById('responsibility_code');
    const facultyRows = Array.from(document.querySelectorAll('.portfolio-faculty-row'));
    const matchCount = document.getElementById('portfolio-match-count');
    const noMatch = document.getElementById('portfolio-no-match');
    const selectAllBtn = document.getElementById('btn-select-all');
    const clearAllBtn = document.getElementById('btn-clear-all');

    function applyPortfolioFilter(resetSelection) {
        const code = portfolioSelect ? portfolioSelect.value : 'advisor_all';
        let eligible = 0;

        facultyRows.forEach(function (row) {
            const codes = (row.dataset.portfolioCodes || '').split(',').filter(Boolean);
            const matches = code === 'advisor_all' || codes.includes(code);
            const checkbox = row.querySelector('.faculty-checkbox');

            row.classList.toggle('d-none', !matches);
            if (checkbox) {
                if (resetSelection || !matches) checkbox.checked = false;
                checkbox.disabled = !matches;
            }
            if (matches) eligible++;
        });

        if (matchCount) {
            matchCount.textContent = eligible + ' eligible faculty member(s) shown';
        }
        if (noMatch) {
            noMatch.classList.toggle('d-none', eligible !== 0 || facultyRows.length === 0);
        }
        if (selectAllBtn) selectAllBtn.disabled = eligible === 0;
    }

    if (portfolioSelect) {
        portfolioSelect.addEventListener('change', function () {
            applyPortfolioFilter(true);
        });
    }

    if (selectAllBtn) {
        selectAllBtn.addEventListener('click', function () {
            facultyRows.forEach(function (row) {
                const cb = row.querySelector('.faculty-checkbox');
                if (cb && !cb.disabled) cb.checked = true;
            });
        });
    }

    if (clearAllBtn) {
        clearAllBtn.addEventListener('click', function () {
            facultyRows.forEach(function (row) {
                const cb = row.querySelector('.faculty-checkbox');
                if (cb) cb.checked = false;
            });
        });
    }

    // First load retains the user's choices if server-side validation failed.
    applyPortfolioFilter(false);
});
</script>

<?php
require_once dirname(__DIR__) . '/includes/footer.php';
?>
