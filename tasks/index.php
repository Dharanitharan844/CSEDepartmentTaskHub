<?php
/**
 * CSE Department TaskHub - Department Tasks Directory
 * 
 * PHP version 8.2+
 * Displays department tasks, categories, deadlines, assignment states,
 * and quick navigation to submission or delegation actions.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth.php';

// Route Guard: Must be authenticated
require_login();

$userId = current_user_id();
$pageTitle = 'Department Tasks';
$activeNav = 'tasks';

// -----------------------------------------------------------------------------
// Permanently delete a cancelled task (HOD/Admin only).
// Related rows are handled by database foreign-key rules; if a restrictive
// relationship prevents deletion, the transaction is rolled back safely.
// -----------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_cancelled_task') {
    if (!is_hod() && !is_admin()) {
        set_flash('danger', 'Access denied. Only HOD/Admin can delete tasks.');
        redirect('tasks/index.php');
    }

    if (!validate_csrf_token($_POST['csrf_token'] ?? null)) {
        set_flash('danger', 'Security verification failed. Please refresh the page and try again.');
        redirect('tasks/index.php');
    }

    $taskId = filter_input(INPUT_POST, 'task_id', FILTER_VALIDATE_INT);
    if (!$taskId || $taskId < 1) {
        set_flash('danger', 'Invalid task selected.');
        redirect('tasks/index.php');
    }

    try {
        $pdo = get_db_connection();
        $pdo->beginTransaction();

        // Lock the record and ensure only cancelled tasks can be permanently deleted.
        $check = $pdo->prepare("SELECT id, title, status FROM tasks WHERE id = :id FOR UPDATE");
        $check->execute([':id' => $taskId]);
        $taskToDelete = $check->fetch(PDO::FETCH_ASSOC);

        if (!$taskToDelete) {
            throw new RuntimeException('Task not found. It may already have been deleted.');
        }

        if (strtolower((string)$taskToDelete['status']) !== 'cancelled') {
            throw new RuntimeException('Only cancelled tasks can be permanently deleted. Cancel the task first.');
        }

        $delete = $pdo->prepare("DELETE FROM tasks WHERE id = :id AND status = 'cancelled'");
        $delete->execute([':id' => $taskId]);

        if ($delete->rowCount() !== 1) {
            throw new RuntimeException('The cancelled task could not be deleted. Please refresh and try again.');
        }

        $pdo->commit();

        try {
            log_activity('delete_cancelled_task', 'task', (int)$taskId, [
                'title' => (string)$taskToDelete['title'],
                'status' => 'cancelled'
            ]);
        } catch (Throwable $logException) {
            // Audit logging must not turn a successful delete into a failed response.
            error_log('Task deletion audit log failed: ' . $logException->getMessage());
        }

        set_flash('success', 'Cancelled task "' . (string)$taskToDelete['title'] . '" was permanently deleted.');
    } catch (Throwable $exception) {
        if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log('Cancelled task deletion failed for task ' . (int)$taskId . ': ' . $exception->getMessage());

        if ($exception instanceof RuntimeException) {
            set_flash('danger', $exception->getMessage());
        } else {
            set_flash(
                'danger',
                'The task could not be deleted because related records may still reference it. No changes were made. Check the database foreign-key relationships before retrying.'
            );
        }
    }

    redirect('tasks/index.php');
}

$searchQuery    = sanitize_input($_GET['q'] ?? '');
$categoryFilter = sanitize_input($_GET['category'] ?? '');
$statusFilter   = sanitize_input($_GET['status'] ?? '');
$responsibilityFilter = filter_input(INPUT_GET, 'responsibility', FILTER_VALIDATE_INT) ?: 0;

$sql = "
    SELECT 
        t.id AS task_id,
        t.title,
        t.description,
        t.category,
        t.priority,
        t.status,
        t.due_date,
        t.created_at,
        u_creator.full_name AS created_by_name,
        COUNT(DISTINCT ta.id) AS assigned_count,
        GROUP_CONCAT(DISTINCT u_fac.full_name SEPARATOR ', ') AS assigned_faculty_names,
        MAX(CASE WHEN ta.assigned_to = :uid THEN ta.id ELSE NULL END) AS current_user_assignment_id
    FROM tasks t
    JOIN users u_creator ON t.created_by = u_creator.id
    LEFT JOIN task_assignments ta ON ta.task_id = t.id
    LEFT JOIN users u_fac ON ta.assigned_to = u_fac.id
    WHERE 1=1
";

$params = [':uid' => $userId];

$isHodOrAdmin = is_hod() || is_admin();

// Faculty must only see tasks assigned to their own account.
// HOD/Admin can continue to see the department-wide task directory.
if (!$isHodOrAdmin) {
    $sql .= " AND t.status <> 'cancelled'";
    $sql .= " AND EXISTS (
        SELECT 1
        FROM task_assignments ta_own
        WHERE ta_own.task_id = t.id
          AND ta_own.assigned_to = :faculty_user_id
    )";
    $params[':faculty_user_id'] = $userId;
}

if ($searchQuery !== '') {
    $sql .= " AND (t.title LIKE :q1 OR t.description LIKE :q2 OR t.category LIKE :q3)";
    $params[':q1'] = "%{$searchQuery}%";
    $params[':q2'] = "%{$searchQuery}%";
    $params[':q3'] = "%{$searchQuery}%";
}

if ($categoryFilter !== '') {
    $sql .= " AND t.category = :category";
    $params[':category'] = $categoryFilter;
}

if ($statusFilter !== '') {
    $sql .= " AND t.status = :status";
    $params[':status'] = $statusFilter;
}

// Filter tasks by a responsibility held by at least one assigned faculty member.
// EXISTS avoids duplicating task rows and changing assignment counts.
if ($responsibilityFilter > 0) {
    $sql .= " AND EXISTS (
        SELECT 1
        FROM task_assignments ta_resp
        JOIN faculty_profiles fp_resp ON fp_resp.user_id = ta_resp.assigned_to
        JOIN faculty_roles fr_resp ON fr_resp.faculty_id = fp_resp.id
        WHERE ta_resp.task_id = t.id
          AND fr_resp.responsibility_id = :responsibility_id
    )";
    $params[':responsibility_id'] = $responsibilityFilter;
}

// Keep faculty task ordering consistent with the HOD dashboard:
 // High priority first, then Medium, then Low. Newest tasks first within each priority.
$sql .= " GROUP BY t.id
          ORDER BY
              CASE LOWER(COALESCE(t.priority, ''))
                  WHEN 'high' THEN 1
                  WHEN 'medium' THEN 2
                  WHEN 'low' THEN 3
                  ELSE 4
              END ASC,
              t.created_at DESC";

$tasks = db_fetch_all($sql, $params);

// Categories for filter dropdown
$categories = ['Accreditation', 'Examination', 'Infrastructure', 'Curriculum', 'Student Affairs', 'Admissions', 'General'];

// Load real portfolio titles from the existing responsibilities table.
$responsibilities = db_fetch_all("SELECT id, display_name FROM responsibilities ORDER BY display_name ASC");

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
    <div>
        <h1 class="h3 fw-bold mb-1">Department Tasks Directory</h1>
        <p class="text-secondary small mb-0">
            Overview of departmental mandates, deadlines, priorities, and faculty delegations.
        </p>
    </div>
    <div class="d-flex align-items-center gap-2">
        <?php if (is_hod() || is_admin()): ?>
            <a href="<?= base_url('tasks/assign.php') ?>" class="btn btn-primary btn-sm shadow-sm">
                <i class="bi bi-clipboard2-plus me-1"></i> Assign New Task
            </a>
        <?php endif; ?>
        <?php if (!is_hod()): ?>
            <a href="<?= base_url('submissions/index.php') ?>" class="btn btn-outline-secondary btn-sm shadow-sm">
                <i class="bi bi-file-earmark-arrow-up me-1"></i> My Deliverables
            </a>
        <?php endif; ?>
    </div>
</div>

<!-- Search & Filters -->
<div class="tasks-filter-card card shadow-sm mb-4">
    <div class="card-body p-3">
        <form action="<?= base_url('tasks/index.php') ?>" method="GET" class="row g-2 align-items-center">
            <div class="col-md-6 col-lg-3">
                <div class="input-group input-group-sm">
                    <span class="input-group-text border-end-0"><i class="bi bi-search text-secondary"></i></span>
                    <input type="text" name="q" class="form-control border-start-0" placeholder="Search tasks by title, keyword, or category..." value="<?= e($searchQuery) ?>">
                </div>
            </div>
            <div class="col-md-6 col-lg-2">
                <select name="category" class="form-select form-select-sm">
                    <option value="">All Categories</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= $cat ?>" <?= ($categoryFilter === $cat) ? 'selected' : '' ?>><?= $cat ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-6 col-lg-2">
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Statuses</option>
                    <option value="assigned" <?= ($statusFilter === 'assigned') ? 'selected' : '' ?>>Assigned</option>
                    <option value="in_progress" <?= ($statusFilter === 'in_progress') ? 'selected' : '' ?>>In Progress</option>
                    <option value="under_review" <?= ($statusFilter === 'under_review') ? 'selected' : '' ?>>Under Review</option>
                    <option value="completed" <?= ($statusFilter === 'completed') ? 'selected' : '' ?>>Completed</option>
                    <?php if (is_hod() || is_admin()): ?>
                        <option value="cancelled" <?= ($statusFilter === 'cancelled') ? 'selected' : '' ?>>Cancelled</option>
                    <?php endif; ?>
                </select>
            </div>
            <div class="col-md-6 col-lg-3">
                <select name="responsibility" class="form-select form-select-sm" aria-label="Filter by faculty responsibility">
                    <option value="">All Responsibilities</option>
                    <?php foreach ($responsibilities as $resp): ?>
                        <option value="<?= (int)$resp['id'] ?>" <?= ($responsibilityFilter === (int)$resp['id']) ? 'selected' : '' ?>><?= e($resp['display_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-6 col-lg-2 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-dark w-100">Filter</button>
                <?php if ($searchQuery !== '' || $categoryFilter !== '' || $statusFilter !== '' || $responsibilityFilter > 0): ?>
                    <a href="<?= base_url('tasks/index.php') ?>" class="btn btn-sm btn-outline-secondary" title="Clear Filters"><i class="bi bi-x-lg"></i></a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>


<!-- Scoped Task Badge Styles for Directory -->
<style>
/* Base Badge */
.department-task-grid .task-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 3px 9px;
    font-size: 0.72rem;
    font-weight: 600;
    line-height: 1.25;
    border-radius: 6px;
    letter-spacing: 0.02em;
    white-space: nowrap;
    border: 1px solid transparent !important;
}

/* Category Badges */
.department-task-grid .task-badge-category { background-color: #475569 !important; color: #ffffff !important; border-color: #475569 !important; }
.department-task-grid .task-badge.task-cat-curriculum, .department-task-grid .task-cat-curriculum { background-color: #7c3aed !important; color: #ffffff !important; border-color: #7c3aed !important; }
.department-task-grid .task-badge.task-cat-examination, .department-task-grid .task-cat-examination { background-color: #2563eb !important; color: #ffffff !important; border-color: #2563eb !important; }
.department-task-grid .task-badge.task-cat-accreditation, .department-task-grid .task-cat-accreditation { background-color: #059669 !important; color: #ffffff !important; border-color: #059669 !important; }
.department-task-grid .task-badge.task-cat-infrastructure, .department-task-grid .task-cat-infrastructure { background-color: #0891b2 !important; color: #ffffff !important; border-color: #0891b2 !important; }
.department-task-grid .task-badge.task-cat-student-affairs, .department-task-grid .task-badge.task-cat-student_affairs, .department-task-grid .task-cat-student-affairs { background-color: #e11d48 !important; color: #ffffff !important; border-color: #e11d48 !important; }
.department-task-grid .task-badge.task-cat-admissions, .department-task-grid .task-cat-admissions { background-color: #ea580c !important; color: #ffffff !important; border-color: #ea580c !important; }
.department-task-grid .task-badge.task-cat-general, .department-task-grid .task-cat-general { background-color: #475569 !important; color: #ffffff !important; border-color: #475569 !important; }

/* Priority Badges */
.department-task-grid .task-badge-priority { background-color: #64748b !important; color: #ffffff !important; border-color: #64748b !important; }
.department-task-grid .task-badge.task-pri-urgent, .department-task-grid .task-pri-urgent { background-color: #dc2626 !important; color: #ffffff !important; border-color: #dc2626 !important; }
.department-task-grid .task-badge.task-pri-high, .department-task-grid .task-pri-high { background-color: #f97316 !important; color: #ffffff !important; border-color: #f97316 !important; }
.department-task-grid .task-badge.task-pri-medium, .department-task-grid .task-pri-medium { background-color: #facc15 !important; color: #0f172a !important; border-color: #facc15 !important; font-weight: 700 !important; }
.department-task-grid .task-badge.task-pri-low, .department-task-grid .task-pri-low { background-color: #64748b !important; color: #ffffff !important; border-color: #64748b !important; }

/* Task Status Badges */
.department-task-grid .task-badge-status { background-color: #64748b !important; color: #ffffff !important; border-color: #64748b !important; }
.department-task-grid .task-badge.task-stat-assigned, .department-task-grid .task-stat-assigned { background-color: #0284c7 !important; color: #ffffff !important; border-color: #0284c7 !important; }
.department-task-grid .task-badge.task-stat-completed, .department-task-grid .task-stat-completed { background-color: #16a34a !important; color: #ffffff !important; border-color: #16a34a !important; }
.department-task-grid .task-badge.task-stat-cancelled, .department-task-grid .task-stat-cancelled { background-color: #dc2626 !important; color: #ffffff !important; border-color: #dc2626 !important; }
.department-task-grid .task-badge.task-stat-in-progress, .department-task-grid .task-badge.task-stat-in_progress, .department-task-grid .task-stat-in-progress, .department-task-grid .task-stat-in_progress { background-color: #06b6d4 !important; color: #082f49 !important; border-color: #06b6d4 !important; font-weight: 700 !important; }
.department-task-grid .task-badge.task-stat-under-review, .department-task-grid .task-badge.task-stat-under_review, .department-task-grid .task-stat-under-review, .department-task-grid .task-stat-under_review { background-color: #d97706 !important; color: #ffffff !important; border-color: #d97706 !important; }
.department-task-grid .task-badge.task-stat-draft, .department-task-grid .task-stat-draft, .department-task-grid .task-badge.task-stat-pending, .department-task-grid .task-stat-pending { background-color: #64748b !important; color: #ffffff !important; border-color: #64748b !important; }
</style>

<!-- Modern Department Task Cards -->
<div class="department-task-grid">

    <?php if (empty($tasks)): ?>

        <div class="department-task-empty">
            <i class="bi bi-folder-x fs-1"></i>
            <h5 class="mt-3">No Department Tasks Found</h5>
            <p class="text-secondary mb-0">
                Try changing your search or filters.
            </p>
        </div>

    <?php else: ?>

        <?php foreach ($tasks as $idx => $t): ?>
            <?php
                $canViewTask = $isHodOrAdmin || !empty($t['current_user_assignment_id']);

                $rawCategory = trim((string) ($t['category'] ?? 'General'));
                $catSlug = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', $rawCategory));

                $priority = strtolower(trim((string) ($t['priority'] ?? 'medium')));
                $priorityClass = in_array($priority, ['urgent', 'high', 'medium', 'low'], true) ? $priority : 'medium';

                $status = strtolower(trim((string) ($t['status'] ?? 'assigned')));
                $statusLabels = [
                    'assigned'     => 'Assigned',
                    'in_progress'  => 'In Progress',
                    'under_review' => 'Under Review',
                    'completed'    => 'Completed',
                    'cancelled'    => 'Cancelled'
                ];
                $statusLabel = $statusLabels[$status] ?? ucwords(str_replace('_', ' ', $status));
                $statusSlug = str_replace('_', '-', $status);
            ?>

            <article class="department-task-item">

                <!-- Top Row: Category Badge (Left) | Priority Badge (Right) -->
                <div class="department-task-item-top">
                    <span class="task-badge task-badge-category task-cat-<?= e($catSlug) ?>">
                        <?= e($rawCategory) ?>
                    </span>

                    <span class="task-badge task-badge-priority task-pri-<?= e($priorityClass) ?>">
                        <?= e(ucfirst($priorityClass)) ?>
                    </span>
                </div>

                <!-- Middle Section: Task Title + Deadline -->
                <div class="department-task-item-middle">
                    <h3 class="department-task-item-title">
                        <?php if ($canViewTask): ?>
                            <a href="<?= base_url('tasks/view.php?id=' . (int)$t['task_id']) ?>" title="<?= e($t['title']) ?>">
                                <?= e($t['title']) ?>
                            </a>
                        <?php else: ?>
                            <span title="<?= e($t['title']) ?>">
                                <?= e($t['title']) ?>
                            </span>
                        <?php endif; ?>
                    </h3>

                    <div class="department-task-item-deadline">
                        <i class="bi bi-calendar3"></i>
                        <span class="deadline-label">Deadline:</span>
                        <span class="deadline-date">
                            <?= !empty($t['due_date']) ? e(format_date($t['due_date'])) : 'No deadline' ?>
                        </span>
                    </div>
                </div>

                <!-- Bottom Row: Task Status (Left) | Action Buttons (Right) -->
                <div class="department-task-item-bottom">
                    <span class="task-badge task-badge-status task-stat-<?= e($statusSlug) ?>">
                        <?= e($statusLabel) ?>
                    </span>

                    <div class="department-task-item-actions">
                        <!-- View -->
                        <?php if ($canViewTask): ?>
                            <a
                                href="<?= base_url('tasks/view.php?id=' . (int)$t['task_id']) ?>"
                                class="task-action-btn task-action-view"
                                title="View Task"
                                aria-label="View Task"
                            >
                                <i class="bi bi-eye"></i>
                            </a>
                        <?php endif; ?>

                        <!-- Edit -->
                        <?php if ($isHodOrAdmin): ?>
                            <a
                                href="<?= base_url('tasks/edit.php?id=' . (int)$t['task_id']) ?>"
                                class="task-action-btn task-action-edit"
                                title="Edit Task"
                                aria-label="Edit Task"
                            >
                                <i class="bi bi-pencil"></i>
                            </a>
                        <?php endif; ?>

                        <!-- Delete Cancelled Task -->
                        <?php if ($isHodOrAdmin && $status === 'cancelled'): ?>
                            <form
                                method="POST"
                                action="<?= base_url('tasks/index.php') ?>"
                                class="d-inline"
                                onsubmit="return confirm('Permanently delete this cancelled task and its related task records? This action cannot be undone.');"
                            >
                                <?= csrf_field() ?>
                                <input
                                    type="hidden"
                                    name="action"
                                    value="delete_cancelled_task"
                                >
                                <input
                                    type="hidden"
                                    name="task_id"
                                    value="<?= (int)$t['task_id'] ?>"
                                >
                                <button
                                    type="submit"
                                    class="task-action-btn task-action-delete"
                                    title="Delete Cancelled Task"
                                    aria-label="Delete Cancelled Task"
                                >
                                    <i class="bi bi-trash3"></i>
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>

            </article>

        <?php endforeach; ?>

    <?php endif; ?>

</div>
<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>