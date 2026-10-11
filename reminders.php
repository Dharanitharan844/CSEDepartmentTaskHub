<?php
/**
 * CSE Department TaskHub - Faculty Personal Reminders Portal
 * 
 * PHP version 8.2+
 * Enables authenticated faculty members to create, view, organize, and manage
 * personal deadlines, reminders, and calendar alerts with optional task linkage.
 * Reminders are categorized into Upcoming, Overdue, and Completed states.
 */

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';

// Route Guard: Must be authenticated
require_login();

$userId = current_user_id();
$pageTitle = 'Personal Reminders & Calendar Alerts';
$activeNav = 'reminders';

$errors = [];
$filter = sanitize_input($_GET['filter'] ?? 'all');
if (!in_array($filter, ['all', 'upcoming', 'overdue', 'completed'], true)) {
    $filter = 'all';
}

// -----------------------------------------------------------------------------
// 1. Handle CSRF-Protected POST Actions (Create, Complete, Dismiss, Reopen, Delete)
// -----------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? null;
    if (!validate_csrf_token($submittedToken)) {
        set_flash('danger', 'Security verification failed (CSRF token mismatch). Please refresh and try again.');
        redirect('reminders.php');
    }

    $action = sanitize_input($_POST['action'] ?? '');
    $reminderId = (int)($_POST['reminder_id'] ?? 0);

    // --- Action: Create Reminder ---
    if ($action === 'create') {
        $title       = sanitize_input($_POST['title'] ?? '');
        $note        = trim($_POST['note'] ?? '');
        $remindAtRaw = trim($_POST['remind_at'] ?? '');
        $taskIdRaw   = (int)($_POST['task_id'] ?? 0);

        if ($title === '') {
            $errors[] = 'Reminder title is required.';
        } elseif (mb_strlen($title) > 255) {
            $errors[] = 'Reminder title cannot exceed 255 characters.';
        }

        $formattedRemindAt = null;
        if ($remindAtRaw === '') {
            $errors[] = 'Reminder date and time is required.';
        } else {
            try {
                $dt = new DateTime($remindAtRaw);
                $formattedRemindAt = $dt->format('Y-m-d H:i:s');
            } catch (Exception) {
                $errors[] = 'Invalid date and time format specified.';
            }
        }

        // Validate optional task linkage
        $validatedTaskId = null;
        if ($taskIdRaw > 0) {
            $isHodOrAdmin = is_hod() || is_admin();
            if ($isHodOrAdmin) {
                $taskCheck = db_fetch_one("SELECT id FROM tasks WHERE id = :tid", [':tid' => $taskIdRaw]);
            } else {
                $taskCheck = db_fetch_one("
                    SELECT t.id 
                    FROM tasks t 
                    JOIN task_assignments ta ON ta.task_id = t.id 
                    WHERE t.id = :tid AND ta.assigned_to = :uid
                ", [':tid' => $taskIdRaw, ':uid' => $userId]);
            }

            if ($taskCheck) {
                $validatedTaskId = $taskIdRaw;
            } else {
                $errors[] = 'The selected task does not exist or is not assigned to you.';
            }
        }

        if (empty($errors)) {
            try {
                $insertSql = "
                    INSERT INTO personal_reminders (user_id, task_id, title, note, remind_at, status, created_at)
                    VALUES (:uid, :tid, :title, :note, :remind_at, 'pending', NOW())
                ";
                db_query($insertSql, [
                    ':uid'       => $userId,
                    ':tid'       => $validatedTaskId,
                    ':title'     => $title,
                    ':note'      => $note !== '' ? $note : null,
                    ':remind_at' => $formattedRemindAt
                ]);

                set_flash('success', 'Personal reminder created successfully.');
                redirect('reminders.php');
            } catch (Throwable $e) {
                $errors[] = 'Failed to create reminder: ' . $e->getMessage();
            }
        }
    }

    // --- Action: Mark Completed ---
    elseif ($action === 'complete' && $reminderId > 0) {
        $rem = db_fetch_one("SELECT id FROM personal_reminders WHERE id = :id AND user_id = :uid", [':id' => $reminderId, ':uid' => $userId]);
        if (!$rem) {
            set_flash('danger', 'Reminder not found or permission denied.');
        } else {
            $updateSql = "
                UPDATE personal_reminders 
                SET status = 'completed', updated_at = NOW() 
                WHERE id = :id AND user_id = :uid
            ";
            db_query($updateSql, [':id' => $reminderId, ':uid' => $userId]);
            set_flash('success', 'Reminder marked as completed.');
        }
        redirect('reminders.php');
    }

    // --- Action: Dismiss Reminder ---
    elseif ($action === 'dismiss' && $reminderId > 0) {
        $rem = db_fetch_one("SELECT id FROM personal_reminders WHERE id = :id AND user_id = :uid", [':id' => $reminderId, ':uid' => $userId]);
        if (!$rem) {
            set_flash('danger', 'Reminder not found or permission denied.');
        } else {
            $updateSql = "
                UPDATE personal_reminders 
                SET status = 'dismissed', updated_at = NOW() 
                WHERE id = :id AND user_id = :uid
            ";
            db_query($updateSql, [':id' => $reminderId, ':uid' => $userId]);
            set_flash('info', 'Reminder dismissed.');
        }
        redirect('reminders.php');
    }

    // --- Action: Reopen (Return to Pending) ---
    elseif ($action === 'reopen' && $reminderId > 0) {
        $rem = db_fetch_one("SELECT id FROM personal_reminders WHERE id = :id AND user_id = :uid", [':id' => $reminderId, ':uid' => $userId]);
        if (!$rem) {
            set_flash('danger', 'Reminder not found or permission denied.');
        } else {
            $updateSql = "
                UPDATE personal_reminders 
                SET status = 'pending', updated_at = NOW() 
                WHERE id = :id AND user_id = :uid
            ";
            db_query($updateSql, [':id' => $reminderId, ':uid' => $userId]);
            set_flash('success', 'Reminder restored to pending status.');
        }
        redirect('reminders.php');
    }

    // --- Action: Delete Reminder ---
    elseif ($action === 'delete' && $reminderId > 0) {
        $rem = db_fetch_one("SELECT id FROM personal_reminders WHERE id = :id AND user_id = :uid", [':id' => $reminderId, ':uid' => $userId]);
        if (!$rem) {
            set_flash('danger', 'Reminder not found or permission denied.');
        } else {
            $deleteSql = "
                DELETE FROM personal_reminders 
                WHERE id = :id AND user_id = :uid
            ";
            db_query($deleteSql, [':id' => $reminderId, ':uid' => $userId]);
            set_flash('success', 'Reminder deleted permanently.');
        }
        redirect('reminders.php');
    }
}

// -----------------------------------------------------------------------------
// 2. Fetch User's Assigned Tasks for Dropdown Linkage
// -----------------------------------------------------------------------------
$isHodOrAdmin = is_hod() || is_admin();
if ($isHodOrAdmin) {
    $tasksSql = "
        SELECT id, title, category, priority, due_date 
        FROM tasks 
        WHERE status NOT IN ('completed', 'cancelled')
        ORDER BY due_date ASC
    ";
    $assignableTasks = db_fetch_all($tasksSql);
} else {
    $tasksSql = "
        SELECT t.id, t.title, t.category, t.priority, t.due_date 
        FROM tasks t
        JOIN task_assignments ta ON ta.task_id = t.id
        WHERE ta.assigned_to = :uid
          AND t.status NOT IN ('completed', 'cancelled')
        ORDER BY t.due_date ASC
    ";
    $assignableTasks = db_fetch_all($tasksSql, [':uid' => $userId]);
}

// -----------------------------------------------------------------------------
// 3. Fetch User's Reminders with Strict Isolation
// -----------------------------------------------------------------------------
$remindersSql = "
    SELECT 
        r.*,
        t.title AS task_title,
        t.due_date AS task_due_date,
        t.category AS task_category,
        t.priority AS task_priority
    FROM personal_reminders r
    LEFT JOIN tasks t ON r.task_id = t.id
    WHERE r.user_id = :uid
    ORDER BY 
        CASE 
            WHEN r.status = 'pending' AND r.remind_at < NOW() THEN 1
            WHEN r.status = 'pending' THEN 2
            ELSE 3
        END,
        r.remind_at ASC
";
$allReminders = db_fetch_all($remindersSql, [':uid' => $userId]);

// -----------------------------------------------------------------------------
// 4. Categorize Reminders: Upcoming, Overdue, and Completed
// -----------------------------------------------------------------------------
$nowTimestamp = time();
$upcomingReminders  = [];
$overdueReminders   = [];
$completedReminders = [];

foreach ($allReminders as $rem) {
    $remindTimestamp = !empty($rem['remind_at']) ? strtotime($rem['remind_at']) : 0;
    $status = $rem['status'];

    if ($status === 'completed' || $status === 'dismissed') {
        $completedReminders[] = $rem;
    } elseif ($status === 'pending') {
        if ($remindTimestamp < $nowTimestamp) {
            $overdueReminders[] = $rem;
        } else {
            $upcomingReminders[] = $rem;
        }
    }
}

$countTotal     = count($allReminders);
$countUpcoming  = count($upcomingReminders);
$countOverdue   = count($overdueReminders);
$countCompleted = count($completedReminders);

// Select which list to display based on active filter
$displayReminders = match ($filter) {
    'upcoming'  => $upcomingReminders,
    'overdue'   => $overdueReminders,
    'completed' => $completedReminders,
    default     => $allReminders
};

require_once __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center mb-5">
    <div class="col-lg-11">
        <!-- Page Header -->
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
            <div>
                <div class="d-flex align-items-center gap-2 mb-1">
                    <span class="d-inline-flex align-items-center justify-content-center bg-primary bg-opacity-10 text-primary rounded-3 p-2">
                        <i class="bi bi-alarm-fill fs-4"></i>
                    </span>
                    <h1 class="h3 fw-bold mb-0">Personal Reminders &amp; Calendar Alerts</h1>
                </div>
                <p class="text-secondary small mb-0">
                    Track individual deadlines, preparation notes, and custom alerts linked to your academic responsibilities.
                </p>
            </div>
            <div class="d-flex align-items-center gap-2">
                <button type="button" class="btn btn-primary btn-sm shadow-sm" data-bs-toggle="modal" data-bs-target="#createReminderModal" id="btn-open-create-modal">
                    <i class="bi bi-plus-circle me-1"></i> New Reminder
                </button>
                <a href="<?= base_url('submissions/index.php') ?>" class="btn btn-outline-secondary btn-sm shadow-sm">
                    <i class="bi bi-kanban me-1"></i> My Tasks
                </a>
            </div>
        </div>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger shadow-sm border-0 mb-4" role="alert">
                <div class="d-flex align-items-center gap-2 mb-2">
                    <i class="bi bi-exclamation-octagon-fill fs-5"></i>
                    <strong>Please correct the following:</strong>
                </div>
                <ul class="mb-0 ps-3 small">
                    <?php foreach ($errors as $err): ?>
                        <li><?= e($err) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <!-- KPI Summary Cards -->
        <div class="row g-3 mb-4">
            <div class="col-sm-6 col-md-3">
                <div class="card shadow-sm border-0 h-100">
                    <div class="card-body p-3 d-flex align-items-center gap-3">
                        <div class="rounded-3 bg-primary bg-opacity-10 text-primary p-3 d-flex align-items-center justify-content-center" style="width: 48px; height: 48px;">
                            <i class="bi bi-calendar-event fs-4"></i>
                        </div>
                        <div>
                            <div class="text-muted small text-uppercase fw-semibold" style="font-size: 0.7rem; letter-spacing: 0.05em;">Upcoming</div>
                            <h4 class="fw-bold mb-0 text-primary"><?= $countUpcoming ?></h4>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-sm-6 col-md-3">
                <div class="card shadow-sm border-0 h-100">
                    <div class="card-body p-3 d-flex align-items-center gap-3">
                        <div class="rounded-3 bg-danger bg-opacity-10 text-danger p-3 d-flex align-items-center justify-content-center" style="width: 48px; height: 48px;">
                            <i class="bi bi-exclamation-triangle fs-4"></i>
                        </div>
                        <div>
                            <div class="text-muted small text-uppercase fw-semibold" style="font-size: 0.7rem; letter-spacing: 0.05em;">Overdue</div>
                            <h4 class="fw-bold mb-0 <?= $countOverdue > 0 ? 'text-danger' : 'text-dark' ?>"><?= $countOverdue ?></h4>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-sm-6 col-md-3">
                <div class="card shadow-sm border-0 h-100">
                    <div class="card-body p-3 d-flex align-items-center gap-3">
                        <div class="rounded-3 bg-success bg-opacity-10 text-success p-3 d-flex align-items-center justify-content-center" style="width: 48px; height: 48px;">
                            <i class="bi bi-check-circle fs-4"></i>
                        </div>
                        <div>
                            <div class="text-muted small text-uppercase fw-semibold" style="font-size: 0.7rem; letter-spacing: 0.05em;">Completed</div>
                            <h4 class="fw-bold mb-0 text-success"><?= $countCompleted ?></h4>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-sm-6 col-md-3">
                <div class="card shadow-sm border-0 h-100">
                    <div class="card-body p-3 d-flex align-items-center gap-3">
                        <div class="rounded-3 bg-secondary bg-opacity-10 text-secondary p-3 d-flex align-items-center justify-content-center" style="width: 48px; height: 48px;">
                            <i class="bi bi-card-checklist fs-4"></i>
                        </div>
                        <div>
                            <div class="text-muted small text-uppercase fw-semibold" style="font-size: 0.7rem; letter-spacing: 0.05em;">Total Saved</div>
                            <h4 class="fw-bold mb-0 text-dark"><?= $countTotal ?></h4>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Filter Tabs & Main Feed Card -->
        <div class="card shadow-sm border-0 mb-4 overflow-hidden">
            <div class="card-header bg-white py-2 px-3 border-bottom d-flex flex-wrap align-items-center justify-content-between gap-2">
                <ul class="nav nav-pills card-header-pills">
                    <li class="nav-item">
                        <a class="nav-link <?= ($filter === 'all') ? 'active fw-semibold' : 'text-secondary' ?>" href="<?= base_url('reminders.php?filter=all') ?>" id="tab-all">
                            All <span class="badge <?= ($filter === 'all') ? 'bg-light text-dark' : 'bg-secondary-subtle text-secondary' ?> ms-1"><?= $countTotal ?></span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= ($filter === 'upcoming') ? 'active fw-semibold' : 'text-secondary' ?>" href="<?= base_url('reminders.php?filter=upcoming') ?>" id="tab-upcoming">
                            Upcoming <span class="badge <?= ($filter === 'upcoming') ? 'bg-light text-dark' : 'bg-primary-subtle text-primary' ?> ms-1"><?= $countUpcoming ?></span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= ($filter === 'overdue') ? 'active fw-semibold text-danger' : 'text-secondary' ?>" href="<?= base_url('reminders.php?filter=overdue') ?>" id="tab-overdue">
                            Overdue <span class="badge <?= ($filter === 'overdue') ? 'bg-danger text-white' : ($countOverdue > 0 ? 'bg-danger text-white' : 'bg-secondary-subtle text-secondary') ?> ms-1"><?= $countOverdue ?></span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= ($filter === 'completed') ? 'active fw-semibold' : 'text-secondary' ?>" href="<?= base_url('reminders.php?filter=completed') ?>" id="tab-completed">
                            Completed <span class="badge <?= ($filter === 'completed') ? 'bg-light text-dark' : 'bg-success-subtle text-success' ?> ms-1"><?= $countCompleted ?></span>
                        </a>
                    </li>
                </ul>

                <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#createReminderModal">
                    <i class="bi bi-alarm me-1"></i> Add Alert
                </button>
            </div>

            <!-- Reminders List -->
            <div class="card-body p-0">
                <?php if (empty($displayReminders)): ?>
                    <div class="text-center py-5">
                        <div class="d-inline-flex align-items-center justify-content-center bg-light rounded-circle p-4 mb-3 text-muted">
                            <i class="bi bi-calendar-check fs-1"></i>
                        </div>
                        <h5 class="fw-semibold text-secondary mb-1">No reminders found</h5>
                        <p class="text-muted small mb-3">
                            <?php if ($filter === 'overdue'): ?>
                                Excellent! You do not have any overdue reminders.
                            <?php elseif ($filter === 'upcoming'): ?>
                                You have no upcoming reminders scheduled right now.
                            <?php elseif ($filter === 'completed'): ?>
                                Completed reminders will be archived here.
                            <?php else: ?>
                                You haven't created any personal reminders yet. Set one up to stay ahead of upcoming academic deadlines!
                            <?php endif; ?>
                        </p>
                        <button type="button" class="btn btn-primary btn-sm shadow-sm" data-bs-toggle="modal" data-bs-target="#createReminderModal">
                            <i class="bi bi-plus-circle me-1"></i> Create First Reminder
                        </button>
                    </div>
                <?php else: ?>
                    <div class="list-group list-group-flush" id="reminders-list">
                        <?php foreach ($displayReminders as $rem): 
                            $isCompleted = ($rem['status'] === 'completed');
                            $isDismissed = ($rem['status'] === 'dismissed');
                            $isDone      = ($isCompleted || $isDismissed);
                            $remindTime  = !empty($rem['remind_at']) ? strtotime($rem['remind_at']) : 0;
                            $isOverdue   = (!$isDone && $remindTime < $nowTimestamp);

                            // State styling
                            if ($isDone) {
                                $borderClass = 'bg-light text-muted opacity-75';
                                $badgeHtml = $isCompleted 
                                    ? '<span class="badge bg-success-subtle text-success border border-success-subtle"><i class="bi bi-check-circle me-1"></i>Completed</span>'
                                    : '<span class="badge bg-secondary-subtle text-secondary border"><i class="bi bi-dash-circle me-1"></i>Dismissed</span>';
                                $iconClass = 'bi-check-all text-success bg-success-subtle';
                            } elseif ($isOverdue) {
                                $borderClass = 'bg-danger bg-opacity-10 border-start border-4 border-danger';
                                $badgeHtml = '<span class="badge bg-danger text-white"><i class="bi bi-exclamation-triangle-fill me-1"></i>Overdue</span>';
                                $iconClass = 'bi-alarm-fill text-danger bg-danger-subtle';
                            } else {
                                $borderClass = 'bg-white border-start border-4 border-primary';
                                $badgeHtml = '<span class="badge bg-primary-subtle text-primary border border-primary-subtle"><i class="bi bi-clock me-1"></i>Upcoming</span>';
                                $iconClass = 'bi-alarm text-primary bg-primary-subtle';
                            }
                        ?>
                        <div class="list-group-item p-3 border-bottom <?= $borderClass ?>" id="reminder-item-<?= $rem['id'] ?>">
                            <div class="d-flex align-items-start gap-3">
                                <!-- Status Icon -->
                                <div class="rounded-circle d-flex align-items-center justify-content-center p-2 mt-1 <?= $iconClass ?>" style="width: 40px; height: 40px; min-width: 40px;">
                                    <i class="bi <?= $iconClass ?> fs-5"></i>
                                </div>

                                <!-- Body Content -->
                                <div class="flex-grow-1">
                                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-1">
                                        <div class="d-flex align-items-center gap-2">
                                            <h6 class="mb-0 fw-bold <?= $isDone ? 'text-decoration-line-through text-secondary' : 'text-dark' ?>">
                                                <?= e($rem['title']) ?>
                                            </h6>
                                            <?= $badgeHtml ?>
                                        </div>
                                        <div class="small <?= $isOverdue ? 'text-danger fw-semibold' : 'text-muted' ?>">
                                            <i class="bi bi-calendar3 me-1"></i>
                                            <?= format_datetime($rem['remind_at'], 'M d, Y h:i A') ?>
                                            <span class="badge <?= $isOverdue ? 'bg-danger-subtle text-danger' : 'bg-light text-secondary border' ?> ms-1" style="font-size: 0.72rem;">
                                                <?= time_ago($rem['remind_at']) ?>
                                            </span>
                                        </div>
                                    </div>

                                    <!-- Note text if provided -->
                                    <?php if (!empty($rem['note'])): ?>
                                        <p class="small text-secondary mb-2 fst-italic" style="white-space: pre-line;">
                                            <?= e($rem['note']) ?>
                                        </p>
                                    <?php endif; ?>

                                    <!-- Bottom Meta & Actions Row -->
                                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pt-2 border-top border-light">
                                        <!-- Linked Task info -->
                                        <div>
                                            <?php if (!empty($rem['task_id'])): ?>
                                                <a href="<?= base_url('tasks/view.php?id=' . $rem['task_id']) ?>" class="badge bg-light text-dark border text-decoration-none" title="Linked Department Task">
                                                    <i class="bi bi-kanban me-1 text-primary"></i>
                                                    Task: <?= e($rem['task_title'] ?? ('Task #' . $rem['task_id'])) ?>
                                                    <?php if (!empty($rem['task_due_date'])): ?>
                                                        &bull; Due <?= format_date($rem['task_due_date']) ?>
                                                    <?php endif; ?>
                                                </a>
                                            <?php else: ?>
                                                <span class="text-muted small fst-italic" style="font-size: 0.75rem;">
                                                    <i class="bi bi-pin-angle me-1"></i> Personal Note
                                                </span>
                                            <?php endif; ?>
                                        </div>

                                        <!-- Interactive POST Actions -->
                                        <div class="d-flex align-items-center gap-1">
                                            <?php if (!$isDone): ?>
                                                <!-- Complete Button -->
                                                <form action="<?= base_url('reminders.php') ?>" method="POST" class="d-inline">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="action" value="complete">
                                                    <input type="hidden" name="reminder_id" value="<?= $rem['id'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-success py-1 px-2 fw-medium" style="font-size: 0.75rem;" title="Mark as Completed">
                                                        <i class="bi bi-check2-circle me-1"></i> Complete
                                                    </button>
                                                </form>

                                                <!-- Dismiss Button -->
                                                <form action="<?= base_url('reminders.php') ?>" method="POST" class="d-inline">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="action" value="dismiss">
                                                    <input type="hidden" name="reminder_id" value="<?= $rem['id'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-secondary py-1 px-2" style="font-size: 0.75rem;" title="Dismiss Reminder">
                                                        <i class="bi bi-bell-slash"></i> Dismiss
                                                    </button>
                                                </form>
                                            <?php else: ?>
                                                <!-- Reopen Button -->
                                                <form action="<?= base_url('reminders.php') ?>" method="POST" class="d-inline">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="action" value="reopen">
                                                    <input type="hidden" name="reminder_id" value="<?= $rem['id'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-primary py-1 px-2" style="font-size: 0.75rem;" title="Restore to Pending">
                                                        <i class="bi bi-arrow-counterclockwise me-1"></i> Reopen
                                                    </button>
                                                </form>
                                            <?php endif; ?>

                                            <!-- Delete Button with Confirmation -->
                                            <form action="<?= base_url('reminders.php') ?>" method="POST" class="d-inline" onsubmit="return confirm('Delete this personal reminder permanently?');">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="reminder_id" value="<?= $rem['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger py-1 px-2" style="font-size: 0.75rem;" title="Delete Permanently">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Modal: Create Personal Reminder -->
<div class="modal fade" id="createReminderModal" tabindex="-1" aria-labelledby="createReminderModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-dark-navy text-white">
                <h5 class="modal-title fw-bold" id="createReminderModalLabel">
                    <i class="bi bi-alarm-fill text-primary me-2"></i>New Personal Reminder
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form action="<?= base_url('reminders.php') ?>" method="POST" id="createReminderForm">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create">

                <div class="modal-body p-4">
                    <!-- Title Input -->
                    <div class="mb-3">
                        <label for="reminder_title" class="form-label fw-semibold">
                            Reminder Title <span class="text-danger">*</span>
                        </label>
                        <input 
                            type="text" 
                            class="form-control" 
                            id="reminder_title" 
                            name="title" 
                            required 
                            maxlength="255" 
                            placeholder="e.g. Compile Annexure B for NBA Criterion 5"
                        >
                    </div>

                    <!-- Date & Time Input -->
                    <div class="mb-3">
                        <label for="reminder_datetime" class="form-label fw-semibold">
                            Remind Date &amp; Time <span class="text-danger">*</span>
                        </label>
                        <input 
                            type="datetime-local" 
                            class="form-control" 
                            id="reminder_datetime" 
                            name="remind_at" 
                            required 
                            value="<?= date('Y-m-d\TH:i', strtotime('+1 day 09:00')) ?>"
                        >
                        <div class="form-text text-muted">
                            When should this reminder be flagged as due?
                        </div>
                    </div>

                    <!-- Optional Linked Task Dropdown -->
                    <div class="mb-3">
                        <label for="linked_task_id" class="form-label fw-semibold">
                            Link to Department Task <span class="text-muted fw-normal">(Optional)</span>
                        </label>
                        <select class="form-select" id="linked_task_id" name="task_id">
                            <option value="">— No specific task linked (Personal note) —</option>
                            <?php foreach ($assignableTasks as $at): ?>
                                <option value="<?= $at['id'] ?>">
                                    #<?= $at['id'] ?>: <?= e($at['title']) ?> (Due <?= format_date($at['due_date']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text text-muted">
                            Associates this reminder with a task allocated to your profile.
                        </div>
                    </div>

                    <!-- Optional Notes -->
                    <div class="mb-2">
                        <label for="reminder_note" class="form-label fw-semibold">
                            Notes &amp; Checklist <span class="text-muted fw-normal">(Optional)</span>
                        </label>
                        <textarea 
                            class="form-control" 
                            id="reminder_note" 
                            name="note" 
                            rows="3" 
                            placeholder="Add reference links, notes, or sub-tasks..."
                        ></textarea>
                    </div>
                </div>

                <div class="modal-footer bg-light px-4 py-3">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary fw-semibold px-4" id="btn-save-reminder">
                        <i class="bi bi-check2-circle me-1"></i> Save Reminder
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
