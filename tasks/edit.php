<?php
/**
 * CSE Department TaskHub - HOD Task Edit & Management Interface
 * 
 * PHP version 8.2+
 * Enables Head of Department (HOD) and System Administrators to:
 * 1. Modify task titles, descriptions, categories, priorities, and deadlines.
 * 2. Validate future deadlines to prevent past scheduling.
 * 3. Safely cancel eligible pending/in-progress department tasks with confirmation.
 * 4. Maintain audit logs and preserve assignment/deliverable history.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/notifications.php';

// Strict Role Guard: Only HOD or System Admin permitted to manage tasks
require_role(['HOD', 'ADMIN']);

$userId = current_user_id();
$taskId = (int)($_GET['id'] ?? ($_POST['id'] ?? 0));

if ($taskId <= 0) {
    set_flash('danger', 'Invalid task identifier specified.');
    redirect('tasks/index.php');
}

// 1. Fetch Task Details
$taskSql = "
    SELECT 
        t.*,
        u_creator.full_name AS creator_name,
        u_creator.email AS creator_email,
        COUNT(ta.id) AS assigned_count
    FROM tasks t
    JOIN users u_creator ON t.created_by = u_creator.id
    LEFT JOIN task_assignments ta ON ta.task_id = t.id
    WHERE t.id = :tid
    GROUP BY t.id
    LIMIT 1
";

$task = db_fetch_one($taskSql, [':tid' => $taskId]);

if (!$task) {
    set_flash('danger', 'The requested departmental task does not exist.');
    redirect('tasks/index.php');
}

// Check eligibility for cancellation
$isCancelled = ($task['status'] === 'cancelled');
$isCompleted = ($task['status'] === 'completed');
$isEligibleForCancellation = (!$isCancelled && !$isCompleted);

// Master categories list
$categories = ['Accreditation', 'Examination', 'Infrastructure', 'Curriculum', 'Student Affairs', 'Admissions', 'General'];

$errors = [];
$formData = [
    'title'       => $task['title'],
    'description' => $task['description'] ?? '',
    'category'    => $task['category'],
    'priority'    => $task['priority'],
    'due_date'    => !empty($task['due_date']) ? date('Y-m-d\TH:i', strtotime($task['due_date'])) : ''
];

// 2. Handle POST Actions (Edit Task or Cancel Task)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? null;
    if (!validate_csrf_token($submittedToken)) {
        $errors[] = 'Security verification failed (CSRF token mismatch). Please refresh and try again.';
    } else {
        $action = trim($_POST['action'] ?? 'update_task');

        if ($action === 'cancel_task') {
            // Task Cancellation Flow
            if ($isCompleted) {
                set_flash('danger', 'Completed tasks cannot be cancelled because deliverables have already been finalized.');
                redirect('tasks/edit.php?id=' . $taskId);
            } elseif ($isCancelled) {
                set_flash('warning', 'This task is already in a cancelled state.');
                redirect('tasks/edit.php?id=' . $taskId);
            } else {
                try {
                    $pdo = get_db_connection();
                    $pdo->beginTransaction();

                    // Update task status to cancelled
                    $updateStmt = $pdo->prepare("
                        UPDATE tasks 
                        SET status = 'cancelled', 
                            updated_at = NOW() 
                        WHERE id = :tid
                    ");
                    $updateStmt->execute([':tid' => $taskId]);

                    // Audit log
                    log_activity(
                        'task_cancel',
                        'tasks',
                        $taskId,
                        [
                            'previous_status' => $task['status'],
                            'title'           => $task['title']
                        ],
                        $userId
                    );

                    $pdo->commit();

                    // Fetch assigned faculty to dispatch cancellation in-app notification
                    $assignedFaculty = db_fetch_all("
                        SELECT u.id, u.full_name 
                        FROM task_assignments ta
                        JOIN users u ON ta.assigned_to = u.id
                        WHERE ta.task_id = :tid
                    ", [':tid' => $taskId]);

                    foreach ($assignedFaculty as $fac) {
                        try {
                            notify_user(
                                (int)$fac['id'],
                                "Task Cancelled: {$task['title']}",
                                "The departmental task '{$task['title']}' has been officially cancelled by the HOD.",
                                'system',
                                'tasks',
                                $taskId
                            );
                        } catch (Throwable) {
                            // Non-blocking notification
                        }
                    }

                    set_flash('success', "Task #{$taskId} (\"{$task['title']}\") has been cancelled successfully.");
                    redirect('tasks/view.php?id=' . $taskId);
                } catch (Throwable $e) {
                    if (isset($pdo) && $pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $errors[] = 'Database failure while cancelling task: ' . $e->getMessage();
                }
            }
        } elseif ($action === 'update_task') {
            // Task Update Flow
            $title       = sanitize_input($_POST['title'] ?? '');
            $description = trim($_POST['description'] ?? '');
            $category    = sanitize_input($_POST['category'] ?? 'General');
            $priority    = strtolower(sanitize_input($_POST['priority'] ?? 'medium'));
            $dueDateRaw  = sanitize_input($_POST['due_date'] ?? '');

            $formData = [
                'title'       => $title,
                'description' => $description,
                'category'    => $category,
                'priority'    => $priority,
                'due_date'    => $dueDateRaw
            ];

            if ($title === '') {
                $errors[] = 'Task title cannot be empty.';
            } elseif (mb_strlen($title) > 255) {
                $errors[] = 'Task title cannot exceed 255 characters.';
            }

            if (!in_array($priority, ['low', 'medium', 'high', 'urgent'], true)) {
                $errors[] = 'Please select a valid priority level.';
            }

            $formattedDueDate = null;
            if ($dueDateRaw !== '') {
                try {
                    $dt = new DateTime($dueDateRaw);
                    $formattedDueDate = $dt->format('Y-m-d H:i:s');
                    
                    // Future date validation: only warn/error if due date was modified to a past date
                    $currentDbDueDate = !empty($task['due_date']) ? (new DateTime($task['due_date']))->format('Y-m-d H:i') : '';
                    $submittedNormalized = $dt->format('Y-m-d H:i');

                    if ($submittedNormalized !== $currentDbDueDate && $dt <= new DateTime()) {
                        $errors[] = 'Target completion deadline must be set to a future date and time.';
                    }
                } catch (Exception) {
                    $errors[] = 'Invalid target completion deadline date and time format.';
                }
            } else {
                $errors[] = 'Target completion deadline is required.';
            }

            if (empty($errors)) {
                try {
                    $pdo = get_db_connection();
                    $pdo->beginTransaction();

                    $updateTaskStmt = $pdo->prepare("
                        UPDATE tasks 
                        SET title = :title,
                            description = :desc,
                            category = :cat,
                            priority = :prio,
                            due_date = :due,
                            updated_at = NOW()
                        WHERE id = :tid
                    ");

                    $updateTaskStmt->execute([
                        ':title' => $title,
                        ':desc'  => $description ?: null,
                        ':cat'   => $category,
                        ':prio'  => $priority,
                        ':due'   => $formattedDueDate,
                        ':tid'   => $taskId
                    ]);

                    log_activity(
                        'task_update',
                        'tasks',
                        $taskId,
                        [
                            'title'    => $title,
                            'priority' => $priority,
                            'due_date' => $formattedDueDate
                        ],
                        $userId
                    );

                    $pdo->commit();

                    set_flash('success', "Task #{$taskId} details have been updated successfully.");
                    redirect('tasks/view.php?id=' . $taskId);
                } catch (Throwable $e) {
                    if (isset($pdo) && $pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $errors[] = 'Failed to update task records: ' . $e->getMessage();
                }
            }
        }
    }
}

// Fetch list of currently assigned faculty for reference display
$assignedFacultyList = db_fetch_all("
    SELECT 
        ta.id AS assignment_id,
        ta.status AS assignment_status,
        u.full_name,
        u.email,
        fp.designation
    FROM task_assignments ta
    JOIN users u ON ta.assigned_to = u.id
    LEFT JOIN faculty_profiles fp ON fp.user_id = u.id
    WHERE ta.task_id = :tid
    ORDER BY u.full_name ASC
", [':tid' => $taskId]);

$pageTitle = 'Edit Task: ' . $task['title'];
$activeNav = 'tasks';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="row justify-content-center mb-5">
    <div class="col-lg-10">
        <!-- Breadcrumb Navigation -->
        <nav aria-label="breadcrumb" class="mb-3">
            <ol class="breadcrumb small">
                <li class="breadcrumb-item"><a href="<?= base_url('tasks/index.php') ?>" class="text-decoration-none">Department Tasks</a></li>
                <li class="breadcrumb-item"><a href="<?= base_url('tasks/view.php?id=' . $taskId) ?>" class="text-decoration-none"><?= e($task['title']) ?></a></li>
                <li class="breadcrumb-item active" aria-current="page">Edit &amp; Manage</li>
            </ol>
        </nav>

        <!-- Header Card -->
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
            <div>
                <h1 class="h3 fw-bold mb-1">
                    <i class="bi bi-pencil-square text-primary me-2"></i>Edit Department Task #<?= $taskId ?>
                </h1>
                <p class="text-secondary small mb-0">
                    Update task parameters, modify submission deadlines, or cancel pending delegations.
                </p>
            </div>
            <div class="d-flex align-items-center gap-2">
                <a href="<?= base_url('tasks/view.php?id=' . $taskId) ?>" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-eye me-1"></i> View Details
                </a>
                <a href="<?= base_url('tasks/index.php') ?>" class="btn btn-light border btn-sm">
                    <i class="bi bi-arrow-left me-1"></i> Back to Tasks
                </a>
            </div>
        </div>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger shadow-sm border-0 mb-4" role="alert">
                <div class="d-flex align-items-center gap-2 mb-2">
                    <i class="bi bi-exclamation-octagon-fill fs-5"></i>
                    <strong>Please correct the following errors:</strong>
                </div>
                <ul class="mb-0 ps-3 small">
                    <?php foreach ($errors as $err): ?>
                        <li><?= e($err) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?php if ($isCancelled): ?>
            <div class="alert alert-warning border-0 shadow-sm mb-4 d-flex align-items-center gap-2" role="alert">
                <i class="bi bi-slash-circle fs-4 text-warning"></i>
                <div>
                    <strong>This task has been cancelled.</strong>
                    <div class="small text-secondary">Deliverable submissions are closed. You can review past notes and details.</div>
                </div>
            </div>
        <?php elseif ($isCompleted): ?>
            <div class="alert alert-info border-0 shadow-sm mb-4 d-flex align-items-center gap-2" role="alert">
                <i class="bi bi-check-circle fs-4 text-info"></i>
                <div>
                    <strong>This task is marked completed.</strong>
                    <div class="small text-secondary">All required deliverables have been reviewed and approved. This task is not eligible for cancellation.</div>
                </div>
            </div>
        <?php endif; ?>

        <div class="row g-4">
            <!-- Main Edit Form Column -->
            <div class="col-lg-8">
                <div class="card shadow-sm border-0 mb-4">
                    <div class="card-header bg-white py-3 px-4 border-bottom">
                        <h5 class="card-title fw-bold mb-0 text-dark">
                            <i class="bi bi-card-text me-2 text-primary"></i>Task Parameters
                        </h5>
                    </div>
                    <div class="card-body p-4">
                        <form action="<?= base_url('tasks/edit.php?id=' . $taskId) ?>" method="POST" id="editTaskForm">
                            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                            <input type="hidden" name="action" value="update_task">
                            <input type="hidden" name="id" value="<?= $taskId ?>">

                            <!-- Title -->
                            <div class="mb-3">
                                <label for="title" class="form-label fw-semibold">Task Title <span class="text-danger">*</span></label>
                                <input 
                                    type="text" 
                                    class="form-control" 
                                    id="title" 
                                    name="title" 
                                    required 
                                    maxlength="255"
                                    value="<?= e($formData['title']) ?>"
                                    placeholder="e.g. NBA Tier-1 Faculty Publication Matrix Documentation"
                                >
                            </div>

                            <div class="row g-3 mb-3">
                                <!-- Category -->
                                <div class="col-md-6">
                                    <label for="category" class="form-label fw-semibold">Category <span class="text-danger">*</span></label>
                                    <select class="form-select" id="category" name="category" required>
                                        <?php foreach ($categories as $cat): ?>
                                            <option value="<?= $cat ?>" <?= ($formData['category'] === $cat) ? 'selected' : '' ?>>
                                                <?= $cat ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <!-- Priority -->
                                <div class="col-md-6">
                                    <label for="priority" class="form-label fw-semibold">Priority Level <span class="text-danger">*</span></label>
                                    <select class="form-select" id="priority" name="priority" required>
                                        <option value="low" <?= ($formData['priority'] === 'low') ? 'selected' : '' ?>>Low</option>
                                        <option value="medium" <?= ($formData['priority'] === 'medium') ? 'selected' : '' ?>>Medium</option>
                                        <option value="high" <?= ($formData['priority'] === 'high') ? 'selected' : '' ?>>High</option>
                                        <option value="urgent" <?= ($formData['priority'] === 'urgent') ? 'selected' : '' ?>>Urgent</option>
                                    </select>
                                </div>
                            </div>

                            <!-- Target Deadline -->
                            <div class="mb-3">
                                <label for="due_date" class="form-label fw-semibold">Target Completion Deadline <span class="text-danger">*</span></label>
                                <input 
                                    type="datetime-local" 
                                    class="form-control" 
                                    id="due_date" 
                                    name="due_date" 
                                    required 
                                    value="<?= e($formData['due_date']) ?>"
                                >
                                <div class="form-text text-muted">
                                    Current deadline: <?= format_datetime($task['due_date'], 'M d, Y h:i A') ?> (<?= time_ago($task['due_date']) ?>)
                                </div>
                            </div>

                            <!-- Description -->
                            <div class="mb-4">
                                <label for="description" class="form-label fw-semibold">Description &amp; Work Scope</label>
                                <textarea 
                                    class="form-control" 
                                    id="description" 
                                    name="description" 
                                    rows="5" 
                                    placeholder="Provide detailed instructions, expected format, and submission guidelines..."
                                ><?= e($formData['description']) ?></textarea>
                            </div>

                            <div class="d-flex align-items-center justify-content-between pt-3 border-top">
                                <a href="<?= base_url('tasks/view.php?id=' . $taskId) ?>" class="btn btn-outline-secondary">
                                    Cancel
                                </a>
                                <button type="submit" class="btn btn-primary px-4 fw-semibold shadow-sm" id="btnSaveTask">
                                    <i class="bi bi-check2-circle me-1"></i> Save Changes
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Danger Zone: Task Cancellation -->
                <?php if ($isEligibleForCancellation): ?>
                    <div class="card shadow-sm border border-danger border-opacity-25 mb-4">
                        <div class="card-header bg-danger bg-opacity-10 py-3 px-4 border-bottom border-danger border-opacity-25">
                            <h6 class="card-title fw-bold mb-0 text-danger">
                                <i class="bi bi-exclamation-triangle-fill me-2"></i>Department Task Cancellation
                            </h6>
                        </div>
                        <div class="card-body p-4">
                            <p class="small text-secondary mb-3">
                                Cancelling this task will stop all further deliverable submissions for allocated faculty members.
                                Existing audit logs and past attempts will be preserved.
                            </p>
                            <form 
                                action="<?= base_url('tasks/edit.php?id=' . $taskId) ?>" 
                                method="POST" 
                                id="cancelTaskForm"
                                onsubmit="return confirm('Are you sure you want to officially cancel Task #<?= $taskId ?>: <?= addslashes(e($task['title'])) ?>? This will stop further submissions.');"
                            >
                                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                <input type="hidden" name="action" value="cancel_task">
                                <input type="hidden" name="id" value="<?= $taskId ?>">

                                <button type="submit" class="btn btn-outline-danger btn-sm fw-semibold" id="btnCancelTask">
                                    <i class="bi bi-x-circle me-1"></i> Cancel This Task
                                </button>
                            </form>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Task Meta & Faculty Summary Sidebar -->
            <div class="col-lg-4">
                <div class="card shadow-sm border-0 mb-4">
                    <div class="card-header bg-white py-3 px-4 border-bottom">
                        <h6 class="card-title fw-bold mb-0 text-dark">
                            <i class="bi bi-info-circle me-2 text-primary"></i>Task Summary
                        </h6>
                    </div>
                    <div class="card-body p-3">
                        <div class="list-group list-group-flush small">
                            <div class="list-group-item d-flex justify-content-between px-0 py-2">
                                <span class="text-muted">Task ID</span>
                                <span class="font-monospace fw-bold">#<?= $taskId ?></span>
                            </div>
                            <div class="list-group-item d-flex justify-content-between px-0 py-2">
                                <span class="text-muted">Current Status</span>
                                <span><?= status_badge($task['status']) ?></span>
                            </div>
                            <div class="list-group-item d-flex justify-content-between px-0 py-2">
                                <span class="text-muted">Current Priority</span>
                                <span><?= priority_badge($task['priority']) ?></span>
                            </div>
                            <div class="list-group-item d-flex justify-content-between px-0 py-2">
                                <span class="text-muted">Created By</span>
                                <span class="fw-semibold text-dark"><?= e($task['creator_name']) ?></span>
                            </div>
                            <div class="list-group-item d-flex justify-content-between px-0 py-2">
                                <span class="text-muted">Created Date</span>
                                <span><?= format_datetime($task['created_at']) ?></span>
                            </div>
                            <div class="list-group-item d-flex justify-content-between px-0 py-2">
                                <span class="text-muted">Last Updated</span>
                                <span><?= format_datetime($task['updated_at'] ?? $task['created_at']) ?></span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Allocated Faculty List Card -->
                <div class="card shadow-sm border-0">
                    <div class="card-header bg-white py-3 px-4 border-bottom d-flex align-items-center justify-content-between">
                        <h6 class="card-title fw-bold mb-0 text-dark">
                            <i class="bi bi-people me-2 text-primary"></i>Allocated Faculty
                        </h6>
                        <span class="badge bg-primary rounded-pill"><?= count($assignedFacultyList) ?></span>
                    </div>
                    <div class="card-body p-0">
                        <?php if (empty($assignedFacultyList)): ?>
                            <div class="p-3 text-muted small text-center">
                                No faculty members currently assigned.
                            </div>
                        <?php else: ?>
                            <div class="list-group list-group-flush small">
                                <?php foreach ($assignedFacultyList as $af): ?>
                                    <div class="list-group-item px-3 py-2 d-flex justify-content-between align-items-center">
                                        <div>
                                            <div class="fw-semibold text-dark"><?= e($af['full_name']) ?></div>
                                            <div class="text-muted" style="font-size: 0.75rem;"><?= e($af['designation'] ?? 'Faculty') ?></div>
                                        </div>
                                        <span class="badge bg-light text-secondary border">
                                            <?= e($af['assignment_status']) ?>
                                        </span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
