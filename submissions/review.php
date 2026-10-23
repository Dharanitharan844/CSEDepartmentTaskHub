<?php
/**
 * CSE Department TaskHub - HOD Evaluation & Review Portal
 * 
 * PHP version 8.2+
 * Enables Head of Department (HOD) and Administrators to inspect
 * faculty deliverables, review reflections, download evidence files,
 * approve submissions, or request revisions with specific feedback.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth.php';

// Strict RBAC Guard: Only HOD or System Admin permitted
require_role(['HOD', 'ADMIN']);

$userId = current_user_id();
$pageTitle = 'HOD Deliverable Evaluation Portal';
$activeNav = 'review';

// 1. Handle Review POST Action
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submission_id'])) {
    $submittedToken = $_POST['csrf_token'] ?? null;
    if (!validate_csrf_token($submittedToken)) {
        set_flash('danger', 'Invalid security token (CSRF). Please refresh and try again.');
        redirect('submissions/review.php');
    }

    $submissionId = (int)$_POST['submission_id'];
    $reviewDecision = strtoupper(trim($_POST['review_decision'] ?? ''));
    $reviewFeedback = trim($_POST['review_feedback'] ?? '');

    if ($submissionId <= 0 || !in_array($reviewDecision, ['APPROVED', 'REVISION_REQUIRED'], true)) {
        set_flash('danger', 'Invalid review action or submission ID specified.');
        redirect('submissions/review.php');
    }

    if ($reviewDecision === 'REVISION_REQUIRED' && $reviewFeedback === '') {
        set_flash('danger', 'You must provide specific correction instructions/feedback when requesting a revision.');
        redirect('submissions/review.php?highlight=' . $submissionId);
    }

    // Fetch target submission
    $sub = db_fetch_one("
        SELECT 
            ts.*,
            t.id AS task_id,
            t.title AS task_title,
            ta.id AS assignment_id,
            ta.assigned_to AS faculty_id,
            u_faculty.full_name AS faculty_name
        FROM task_submissions ts
        JOIN tasks t ON ts.task_id = t.id
        JOIN task_assignments ta ON ts.assignment_id = ta.id
        JOIN users u_faculty ON ta.assigned_to = u_faculty.id
        WHERE ts.id = :sid
    ", [':sid' => $submissionId]);

    if (!$sub) {
        set_flash('danger', 'The specified submission was not found.');
        redirect('submissions/review.php');
    }

    try {
        $pdo = get_db_connection();
        $pdo->beginTransaction();

        // Update task_submissions
        $pdo->prepare("
            UPDATE task_submissions 
            SET 
                review_status = :rstat,
                reviewed_by = :reviewer,
                reviewed_at = NOW(),
                review_feedback = :feedback,
                updated_at = NOW()
            WHERE id = :sid
        ")->execute([
            ':rstat'    => $reviewDecision,
            ':reviewer' => $userId,
            ':feedback' => $reviewFeedback ?: null,
            ':sid'      => $submissionId
        ]);

        if ($reviewDecision === 'APPROVED') {
            // Mark task and assignment as completed
            $pdo->prepare("UPDATE tasks SET status = 'completed', completed_at = NOW(), updated_at = NOW() WHERE id = :tid")
                ->execute([':tid' => (int)$sub['task_id']]);

            $pdo->prepare("UPDATE task_assignments SET status = 'completed', completed_at = NOW() WHERE id = :aid")
                ->execute([':aid' => (int)$sub['assignment_id']]);

            $actionMessage = "Submission #{$submissionId} for {$sub['faculty_name']} was APPROVED successfully.";
            $notifTitle = "Deliverable Approved: {$sub['task_title']}";
            $notifMsg   = "Your deliverable for '{$sub['task_title']}' has been reviewed and APPROVED by the Head of Department." . ($reviewFeedback ? " Remarks: {$reviewFeedback}" : "");
            $actionUrl  = 'submissions/history.php?assignment_id=' . (int)$sub['assignment_id'];

        } else {
            // Revision Required: return task and assignment to in_progress
            $pdo->prepare("UPDATE tasks SET status = 'in_progress', updated_at = NOW() WHERE id = :tid")
                ->execute([':tid' => (int)$sub['task_id']]);

            $pdo->prepare("UPDATE task_assignments SET status = 'in_progress' WHERE id = :aid")
                ->execute([':aid' => (int)$sub['assignment_id']]);

            $actionMessage = "Revision requested for {$sub['faculty_name']}. The faculty member has been notified to submit corrections.";
            $notifTitle = "Corrections Requested: {$sub['task_title']}";
            $notifMsg   = "HOD evaluated Attempt #{$sub['attempt_number']} and requested revisions. Feedback: {$reviewFeedback}";
            $actionUrl  = 'submissions/submit.php?assignment_id=' . (int)$sub['assignment_id'];
        }

        // Audit Log
        log_activity(
            'submission_review',
            'task_submissions',
            $submissionId,
            [
                'decision'     => $reviewDecision,
                'faculty_id'   => (int)$sub['faculty_id'],
                'task_id'      => (int)$sub['task_id'],
                'attempt'      => (int)$sub['attempt_number'],
                'has_feedback' => ($reviewFeedback !== '')
            ],
            $userId
        );

        // Commit database transaction BEFORE remote network notifications
        $pdo->commit();

        // Dispatch 3-channel notification outside the database transaction
        $notificationDeliveryIssue = false;
        try {
            $notifResult = notify_user(
                (int)$sub['faculty_id'],
                $notifTitle,
                $notifMsg,
                'submission_reviewed',
                'task_submissions',
                $submissionId,
                [
                    'action_url' => $actionUrl
                ]
            );

            if (($notifResult['email']['status'] ?? '') === 'failed') {
                $notificationDeliveryIssue = true;
            }
        } catch (Throwable $notifEx) {
            error_log("[CSEDepartmentTaskHub] Notification failure for review on submission {$submissionId}: " . $notifEx->getMessage());
            $notificationDeliveryIssue = true;
        }

        if ($notificationDeliveryIssue) {
            set_flash('warning', "{$actionMessage} Note: Email delivery could not be completed, but the evaluation has been saved.");
        } else {
            set_flash('success', $actionMessage);
        }
        redirect('submissions/review.php');

    } catch (Throwable $e) {
        if (isset($pdo) && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        set_flash('danger', 'Error updating evaluation: ' . $e->getMessage());
        redirect('submissions/review.php');
    }
}

// 2. Fetch Metrics for Review Dashboard
$stats = db_fetch_one("
    SELECT
        /* Count only the latest attempt for each assignment. */
        COUNT(CASE
            WHEN latest.review_status NOT IN ('PENDING_REVIEW', 'REVISION_REQUIRED')
            THEN 1
        END) AS total_submissions,
        COUNT(CASE
            WHEN latest.review_status = 'PENDING_REVIEW'
            THEN 1
        END) AS pending_count,
        COUNT(CASE
            WHEN latest.review_status = 'APPROVED'
            THEN 1
        END) AS approved_count,
        COUNT(CASE
            WHEN latest.review_status = 'REVISION_REQUIRED'
            THEN 1
        END) AS revision_count
    FROM task_submissions latest
    INNER JOIN (
        SELECT assignment_id, MAX(attempt_number) AS latest_attempt
        FROM task_submissions
        GROUP BY assignment_id
    ) latest_attempts
        ON latest_attempts.assignment_id = latest.assignment_id
       AND latest_attempts.latest_attempt = latest.attempt_number
") ?: ['total_submissions' => 0, 'pending_count' => 0, 'approved_count' => 0, 'revision_count' => 0];

// 3. Search and Filter Criteria
$searchQuery  = sanitize_input($_GET['q'] ?? '');
$statusFilter = sanitize_input($_GET['status'] ?? 'PENDING_REVIEW');
$typeFilter   = sanitize_input($_GET['type'] ?? 'all');
$highlightId  = (int)($_GET['highlight'] ?? 0);

$sql = "
    SELECT 
        ts.*,
        t.id AS task_id,
        t.title AS task_title,
        t.category AS task_category,
        t.priority AS task_priority,
        t.due_date,
        ta.id AS assignment_id,
        u_faculty.id AS faculty_id,
        u_faculty.full_name AS faculty_name,
        u_faculty.email AS faculty_email,
        fp.employee_id AS faculty_emp_id,
        fp.designation AS faculty_designation,
        u_reviewer.full_name AS reviewer_name,
        (SELECT COUNT(*) FROM task_attachments WHERE submission_id = ts.id) AS attachment_count
    FROM task_submissions ts
    JOIN tasks t ON ts.task_id = t.id
    JOIN task_assignments ta ON ts.assignment_id = ta.id
    JOIN users u_faculty ON ta.assigned_to = u_faculty.id
    LEFT JOIN faculty_profiles fp ON fp.user_id = u_faculty.id
    LEFT JOIN users u_reviewer ON ts.reviewed_by = u_reviewer.id
    WHERE 1=1
";

$params = [];

if ($statusFilter !== 'all' && $statusFilter !== '') {
    $sql .= " AND ts.review_status = :rstat";
    $params[':rstat'] = $statusFilter;
}

if ($typeFilter !== 'all' && $typeFilter !== '') {
    $sql .= " AND ts.submission_type = :stype";
    $params[':stype'] = $typeFilter;
}

if ($searchQuery !== '') {
    $sql .= " AND (t.title LIKE :q OR u_faculty.full_name LIKE :q OR t.category LIKE :q)";
    $params[':q'] = "%{$searchQuery}%";
}

$sql .= " ORDER BY ts.submitted_at DESC";

$submissions = db_fetch_all($sql, $params);

// Fetch attachments for all listed submissions
$subIds = array_column($submissions, 'id');
$attachmentsBySub = [];
if (!empty($subIds)) {
    $inPlaceholders = implode(',', array_fill(0, count($subIds), '?'));
    $attachments = db_fetch_all("
        SELECT * 
        FROM task_attachments 
        WHERE submission_id IN ({$inPlaceholders})
        ORDER BY id ASC
    ", $subIds);

    foreach ($attachments as $att) {
        $attachmentsBySub[$att['submission_id']][] = $att;
    }
}

require_once dirname(__DIR__) . '/includes/header.php';
?>

<!-- Title & Navigation Bar -->
<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
    <div>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-1 small">
                <li class="breadcrumb-item"><a href="<?= base_url() ?>" class="text-decoration-none">Home</a></li>
                <li class="breadcrumb-item active" aria-current="page">HOD Evaluation</li>
            </ol>
        </nav>
        <h2 class="fw-bold mb-1 d-flex align-items-center gap-2">
            <i class="bi bi-clipboard2-check-fill text-primary"></i>
            Head of Department Evaluation Portal
        </h2>
        <p class="text-secondary mb-0 small">
            Review submitted departmental deliverables, inspect supporting artifacts, evaluate reflections, and issue approvals or revision requests.
        </p>
    </div>

    <div>
        <a href="<?= base_url('index.php') ?>" class="btn btn-outline-secondary btn-sm rounded-pill px-3 shadow-sm">
            <i class="bi bi-speedometer2 me-1"></i> Dashboard
        </a>
    </div>
</div>

<!-- Evaluation Statistics Grid -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <a href="<?= base_url('submissions/review.php?status=PENDING_REVIEW') ?>" class="text-decoration-none">
            <div class="card h-100 card-hoverable border-0 shadow-sm bg-white <?= ($statusFilter === 'PENDING_REVIEW') ? 'border-bottom border-warning border-4' : '' ?>">
                <div class="card-body p-3">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="text-secondary small fw-semibold">Pending Review</span>
                        <span class="stat-card-icon bg-warning-subtle text-warning" style="width: 36px; height: 36px; font-size: 1.1rem;">
                            <i class="bi bi-hourglass-split"></i>
                        </span>
                    </div>
                    <div class="h3 fw-bold mb-0 text-warning"><?= (int)$stats['pending_count'] ?></div>
                    <small class="text-muted" style="font-size: 0.75rem;">Awaiting evaluator action</small>
                </div>
            </div>
        </a>
    </div>

    <div class="col-6 col-md-3">
        <a href="<?= base_url('submissions/review.php?status=APPROVED') ?>" class="text-decoration-none">
            <div class="card h-100 card-hoverable border-0 shadow-sm bg-white <?= ($statusFilter === 'APPROVED') ? 'border-bottom border-success border-4' : '' ?>">
                <div class="card-body p-3">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="text-secondary small fw-semibold">Approved</span>
                        <span class="stat-card-icon bg-success-subtle text-success" style="width: 36px; height: 36px; font-size: 1.1rem;">
                            <i class="bi bi-check2-circle"></i>
                        </span>
                    </div>
                    <div class="h3 fw-bold mb-0 text-success"><?= (int)$stats['approved_count'] ?></div>
                    <small class="text-muted" style="font-size: 0.75rem;">Accepted deliverables</small>
                </div>
            </div>
        </a>
    </div>

    <div class="col-6 col-md-3">
        <a href="<?= base_url('submissions/review.php?status=REVISION_REQUIRED') ?>" class="text-decoration-none">
            <div class="card h-100 card-hoverable border-0 shadow-sm bg-white <?= ($statusFilter === 'REVISION_REQUIRED') ? 'border-bottom border-danger border-4' : '' ?>">
                <div class="card-body p-3">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="text-secondary small fw-semibold">Revisions Requested</span>
                        <span class="stat-card-icon bg-danger-subtle text-danger" style="width: 36px; height: 36px; font-size: 1.1rem;">
                            <i class="bi bi-arrow-repeat"></i>
                        </span>
                    </div>
                    <div class="h3 fw-bold mb-0 text-danger"><?= (int)$stats['revision_count'] ?></div>
                    <small class="text-muted" style="font-size: 0.75rem;">Sent back for corrections</small>
                </div>
            </div>
        </a>
    </div>

    <div class="col-6 col-md-3">
        <a href="<?= base_url('submissions/review.php?status=all') ?>" class="text-decoration-none">
            <div class="card h-100 card-hoverable border-0 shadow-sm bg-white <?= ($statusFilter === 'all') ? 'border-bottom border-primary border-4' : '' ?>">
                <div class="card-body p-3">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="text-secondary small fw-semibold">Total Submissions</span>
                        <span class="stat-card-icon bg-primary-subtle text-primary" style="width: 36px; height: 36px; font-size: 1.1rem;">
                            <i class="bi bi-layers-fill"></i>
                        </span>
                    </div>
                    <div class="h3 fw-bold mb-0 text-dark"><?= (int)$stats['total_submissions'] ?></div>
                    <small class="text-muted" style="font-size: 0.75rem;">All logged attempts</small>
                </div>
            </div>
        </a>
    </div>
</div>

<!-- Filters and Search Toolbar -->
<div class="card border-0 shadow-sm rounded-3 mb-4 bg-white">
    <div class="card-body p-3">
        <form method="GET" action="<?= base_url('submissions/review.php') ?>" class="row g-2 align-items-center">
            
            <div class="col-12 col-md-5">
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-light text-secondary border-end-0">
                        <i class="bi bi-search"></i>
                    </span>
                    <input type="text" name="q" class="form-control border-start-0" placeholder="Search by faculty name, task title, category..." value="<?= e($searchQuery) ?>">
                </div>
            </div>

            <div class="col-6 col-md-3">
                <select name="status" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="PENDING_REVIEW" <?= ($statusFilter === 'PENDING_REVIEW') ? 'selected' : '' ?>>Pending Review (Action Required)</option>
                    <option value="APPROVED" <?= ($statusFilter === 'APPROVED') ? 'selected' : '' ?>>Approved Deliverables</option>
                    <option value="REVISION_REQUIRED" <?= ($statusFilter === 'REVISION_REQUIRED') ? 'selected' : '' ?>>Revision Required</option>
                    <option value="all" <?= ($statusFilter === 'all') ? 'selected' : '' ?>>All Review States</option>
                </select>
            </div>

            <div class="col-6 col-md-2">
                <select name="type" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="all" <?= ($typeFilter === 'all') ? 'selected' : '' ?>>All Types</option>
                    <option value="COMPLETED" <?= ($typeFilter === 'COMPLETED') ? 'selected' : '' ?>>Completed</option>
                    <option value="PARTIAL" <?= ($typeFilter === 'PARTIAL') ? 'selected' : '' ?>>Partial Work</option>
                    <option value="NOT_COMPLETED" <?= ($typeFilter === 'NOT_COMPLETED') ? 'selected' : '' ?>>Not Completed</option>
                </select>
            </div>

            <div class="col-12 col-md-2 text-md-end">
                <div class="btn-group btn-group-sm w-100">
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-funnel"></i> Filter
                    </button>
                    <a href="<?= base_url('submissions/review.php') ?>" class="btn btn-outline-secondary" title="Reset Filters">
                        <i class="bi bi-arrow-clockwise"></i>
                    </a>
                </div>
            </div>

        </form>
    </div>
</div>

<!-- Evaluation Queue -->
<div class="card border-0 shadow-sm rounded-3 overflow-hidden bg-white mb-4">
    <div class="card-header bg-white py-3 px-4 border-bottom d-flex align-items-center justify-content-between">
        <h6 class="mb-0 fw-bold text-dark d-flex align-items-center gap-2">
            <i class="bi bi-list-check text-primary"></i>
            Department Submissions Queue (<?= count($submissions) ?>)
        </h6>
        <span class="badge bg-light text-secondary border">
            Evaluator: <?= e(current_user()['full_name'] ?? 'HOD') ?>
        </span>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th scope="col" style="width: 28%;">Task &amp; Category</th>
                    <th scope="col" style="width: 22%;">Faculty Member</th>
                    <th scope="col" style="width: 14%;">Submission Type</th>
                    <th scope="col" style="width: 12%;">Submitted At</th>
                    <th scope="col" style="width: 12%;">Status</th>
                    <th scope="col" class="text-end" style="width: 12%;">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($submissions)): ?>
                    <tr>
                        <td colspan="6" class="text-center py-5">
                            <div class="py-4">
                                <i class="bi bi-clipboard2-check text-secondary fs-1 d-block mb-3"></i>
                                <h6 class="fw-semibold text-dark">No Submissions Found in Queue</h6>
                                <p class="text-muted small mb-0">
                                    <?php if ($statusFilter === 'PENDING_REVIEW'): ?>
                                        Excellent! There are currently no submissions pending your evaluation.
                                    <?php else: ?>
                                        No deliverable records matched your current filter criteria.
                                    <?php endif; ?>
                                </p>
                            </div>
                        </td>
                    </tr>
                <?php else: ?>
                   <?php foreach ($submissions as $sub):
    $subId = (int)$sub['id'];
    $isPending = ($sub['review_status'] === 'PENDING_REVIEW');
    $isHighlighted = ($highlightId === $subId);

    $priority = strtolower(trim((string) ($sub['task_priority'] ?? 'medium')));

    if (strpos($priority, 'urgent') !== false) {
        $priorityClass = 'urgent';
    } elseif (strpos($priority, 'high') !== false) {
        $priorityClass = 'high';
    } elseif (strpos($priority, 'low') !== false) {
        $priorityClass = 'low';
    } else {
        $priorityClass = 'medium';
    }
?>
    <tr class="priority-row-<?= $priorityClass ?>" id="row-sub-<?= $subId ?>">
                            <td>
                                <div class="d-flex flex-column">
                                    <div class="d-flex align-items-center gap-1 mb-1">
                                        <span class="badge bg-secondary-subtle text-secondary-emphasis" style="font-size: 0.68rem;">
                                            <?= e($sub['task_category']) ?>
                                        </span>
                                        <?= priority_badge($sub['task_priority']) ?>
                                    </div>
                                    <span class="fw-bold text-dark text-truncate d-inline-block" style="max-width: 320px;" title="<?= e($sub['task_title']) ?>">
                                        <?= e($sub['task_title']) ?>
                                    </span>
                                    <small class="text-muted">
                                        Deadline: <?= format_datetime($sub['due_date'], 'M d, Y') ?>
                                    </small>
                                </div>
                            </td>

                            <td>
                                <div class="d-flex flex-column">
                                    <span class="fw-semibold text-dark">
                                        <i class="bi bi-person text-secondary me-1"></i>
                                        <?= e($sub['faculty_name']) ?>
                                    </span>
                                    <small class="text-muted" style="font-size: 0.75rem;">
                                        <?= e($sub['faculty_designation'] ?? 'Faculty Member') ?> &bull; <?= e($sub['faculty_emp_id'] ?? 'ID: N/A') ?>
                                    </small>
                                </div>
                            </td>

                            <td>
                                <div class="d-flex flex-column gap-1">
                                    <div><?= submission_type_badge($sub['submission_type']) ?></div>
                                    <span class="badge bg-dark-subtle text-dark border px-2 py-0" style="font-size: 0.68rem;">
                                        Attempt #<?= (int)$sub['attempt_number'] ?>
                                    </span>
                                </div>
                            </td>

                            <td>
                                <div class="d-flex flex-column">
                                    <span class="small fw-semibold text-dark">
                                        <?= format_datetime($sub['submitted_at'], 'M d, Y') ?>
                                    </span>
                                    <small class="text-muted" style="font-size: 0.72rem;">
                                        <?= time_ago($sub['submitted_at']) ?>
                                    </small>
                                </div>
                            </td>

                            <td>
                                <?= review_status_badge($sub['review_status']) ?>
                            </td>

                            <td class="text-end">
                                <button type="button" class="btn btn-sm <?= $isPending ? 'btn-primary' : 'btn-outline-secondary' ?> rounded-pill px-3 shadow-sm" data-bs-toggle="modal" data-bs-target="#modalReview<?= $subId ?>">
                                    <i class="bi <?= $isPending ? 'bi-pencil-square' : 'bi-eye' ?> me-1"></i>
                                    <?= $isPending ? 'Evaluate' : 'View' ?>
                                </button>
                            </td>
                        </tr>

                        <!-- Evaluation Modal for this Submission -->
                        <div class="modal fade" id="modalReview<?= $subId ?>" tabindex="-1" aria-labelledby="modalLabel<?= $subId ?>" aria-hidden="true">
                            <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
                                <div class="modal-content border-0 shadow">
                                    <div class="modal-header bg-dark-navy text-white py-3 px-4">
                                        <div>
                                            <h5 class="modal-title fw-bold" id="modalLabel<?= $subId ?>">
                                                <i class="bi bi-clipboard-check text-primary me-2"></i>
                                                Evaluate Deliverable &bull; Attempt #<?= (int)$sub['attempt_number'] ?>
                                            </h5>
                                            <small class="text-light text-opacity-75">
                                                Task: <?= e($sub['task_title']) ?> &bull; Submitter: <?= e($sub['faculty_name']) ?>
                                            </small>
                                        </div>
                                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                    </div>

                                    <div class="modal-body p-4">
                                        
                                        <!-- Top Summary Pill -->
                                        <div class="d-flex flex-wrap align-items-center justify-content-between p-3 bg-light rounded-3 mb-4 gap-2 border">
                                            <div class="d-flex align-items-center gap-2">
                                                <span><strong>Submission Type:</strong></span>
                                                <?= submission_type_badge($sub['submission_type']) ?>
                                            </div>
                                            <div class="d-flex align-items-center gap-2">
                                                <span><strong>Status:</strong></span>
                                                <?= review_status_badge($sub['review_status']) ?>
                                            </div>
                                            <div class="small text-muted">
                                                Submitted: <?= format_datetime($sub['submitted_at'], 'M d, Y h:i A') ?>
                                            </div>
                                        </div>

                                        <!-- Reflections Section -->
                                        <?php if ($sub['submission_type'] === 'COMPLETED'): ?>
                                            <div class="mb-4">
                                                <h6 class="fw-bold text-dark mb-2">Deliverable Description &amp; Results:</h6>
                                                <div class="p-3 bg-body-tertiary rounded border small text-dark">
                                                    <?= nl2br(e($sub['completion_description'] ?: 'No deliverable description provided.')) ?>
                                                </div>
                                            </div>

                                        <?php elseif ($sub['submission_type'] === 'PARTIAL'): ?>
                                            <?php if (!empty($sub['completion_description'])): ?>
                                                <div class="mb-3">
                                                    <h6 class="fw-bold text-dark mb-2">Completed Portions Summary:</h6>
                                                    <div class="p-3 bg-body-tertiary rounded border small text-dark">
                                                        <?= nl2br(e($sub['completion_description'])) ?>
                                                    </div>
                                                </div>
                                            <?php endif; ?>

                                            <div class="mb-4">
                                                <h6 class="fw-bold text-warning-emphasis mb-2">
                                                    <i class="bi bi-pie-chart-fill text-warning me-1"></i>
                                                    Partial Work Explanation, Remaining Items &amp; Obstacles:
                                                </h6>
                                                <div class="p-3 bg-warning-subtle rounded border border-warning-subtle small text-dark">
                                                    <?= nl2br(e($sub['partial_work_explanation'] ?: 'No detailed explanation provided.')) ?>
                                                </div>
                                            </div>

                                        <?php elseif ($sub['submission_type'] === 'NOT_COMPLETED'): ?>
                                            <div class="mb-4">
                                                <h6 class="fw-bold text-danger mb-2">
                                                    <i class="bi bi-exclamation-triangle-fill text-danger me-1"></i>
                                                    Reason for Non-Completion &amp; Justification:
                                                </h6>
                                                <div class="p-3 bg-danger-subtle rounded border border-danger-subtle small text-dark">
                                                    <?= nl2br(e($sub['non_completion_reason'] ?: 'No formal explanation provided.')) ?>
                                                </div>
                                            </div>
                                        <?php endif; ?>

                                        <!-- Supporting Attachments List -->
                                        <?php 
                                            $modalAttachments = $attachmentsBySub[$subId] ?? [];
                                        ?>
                                        <div class="mb-4">
                                            <h6 class="fw-bold text-dark mb-2">
                                                <i class="bi bi-paperclip text-primary me-1"></i>
                                                Attached Evidence Documents (<?= count($modalAttachments) ?>)
                                            </h6>
                                            <?php if (empty($modalAttachments)): ?>
                                                <p class="text-muted small mb-0 italic">No file attachments were included with this submission.</p>
                                            <?php else: ?>
                                                <div class="list-group list-group-flush border rounded-3">
                                                    <?php foreach ($modalAttachments as $att): 
                                                        $sizeKb = round((int)$att['file_size'] / 1024, 1);
                                                        $isLarge = $sizeKb > 1024;
                                                        $sizeFormatted = $isLarge ? round($sizeKb / 1024, 2) . ' MB' : $sizeKb . ' KB';
                                                    ?>
                                                        <div class="list-group-item d-flex align-items-center justify-content-between p-3">
                                                            <div class="d-flex align-items-center gap-2 overflow-hidden me-2">
                                                                <i class="bi bi-file-earmark-arrow-down-fill text-primary fs-4"></i>
                                                                <div class="text-truncate">
                                                                    <span class="fw-semibold text-dark d-block text-truncate" title="<?= e($att['original_name']) ?>">
                                                                        <?= e($att['original_name']) ?>
                                                                    </span>
                                                                    <small class="text-muted" style="font-size: 0.72rem;">
                                                                        <?= $sizeFormatted ?> &bull; <?= e($att['mime_type']) ?>
                                                                    </small>
                                                                </div>
                                                            </div>
                                                            <div>
                                                                <a href="<?= base_url('submissions/download.php?id=' . $att['id']) ?>" 
                                                                   class="btn btn-outline-primary btn-sm rounded-pill px-3 shadow-sm"
                                                                   title="Download File">
                                                                    <i class="bi bi-download me-1"></i> Download
                                                                </a>
                                                            </div>
                                                        </div>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>

                                        <hr class="text-secondary-subtle my-4">

                                        <!-- Review Decision Form -->
                                        <form method="POST" action="review.php" class="needs-validation" novalidate>
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="submission_id" value="<?= $subId ?>">

                                            <h6 class="fw-bold text-dark mb-3">
                                                <i class="bi bi-award text-primary me-1"></i>
                                                Evaluator Evaluation &amp; Decision
                                            </h6>

                                            <div class="row g-3 mb-3">
                                                <div class="col-md-6">
                                                    <label class="card h-100 p-3 border rounded-3 cursor-pointer <?= ($sub['review_status'] === 'APPROVED') ? 'border-success bg-success bg-opacity-10' : '' ?>" for="actionApprove<?= $subId ?>">
                                                        <div class="d-flex align-items-start gap-2">
                                                            <input class="form-check-input mt-1" type="radio" name="review_decision" id="actionApprove<?= $subId ?>" value="APPROVED" <?= ($sub['review_status'] === 'APPROVED' || $sub['review_status'] === 'PENDING_REVIEW') ? 'checked' : '' ?>>
                                                            <div>
                                                                <strong class="d-block text-success">
                                                                    <i class="bi bi-check-circle-fill me-1"></i> Approve Deliverable
                                                                </strong>
                                                                <small class="text-muted d-block" style="font-size: 0.75rem;">
                                                                    Deliverable fulfills requirements. Marks task and assignment as completed.
                                                                </small>
                                                            </div>
                                                        </div>
                                                    </label>
                                                </div>

                                                <div class="col-md-6">
                                                    <label class="card h-100 p-3 border rounded-3 cursor-pointer <?= ($sub['review_status'] === 'REVISION_REQUIRED') ? 'border-danger bg-danger bg-opacity-10' : '' ?>" for="actionRevision<?= $subId ?>">
                                                        <div class="d-flex align-items-start gap-2">
                                                            <input class="form-check-input mt-1" type="radio" name="review_decision" id="actionRevision<?= $subId ?>" value="REVISION_REQUIRED" <?= ($sub['review_status'] === 'REVISION_REQUIRED') ? 'checked' : '' ?>>
                                                            <div>
                                                                <strong class="d-block text-danger">
                                                                    <i class="bi bi-arrow-repeat me-1"></i> Request Corrections
                                                                </strong>
                                                                <small class="text-muted d-block" style="font-size: 0.75rem;">
                                                                    Deliverable needs changes. Faculty is notified to submit Attempt #<?= (int)$sub['attempt_number'] + 1 ?>.
                                                                </small>
                                                            </div>
                                                        </div>
                                                    </label>
                                                </div>
                                            </div>

                                            <div class="mb-3">
                                                <label for="review_feedback_<?= $subId ?>" class="form-label fw-semibold text-dark small">
                                                    Evaluator Feedback &amp; Revision Remarks:
                                                </label>
                                                <textarea class="form-control" id="review_feedback_<?= $subId ?>" name="review_feedback" rows="3" placeholder="Enter evaluation comments, recommendations, or specific corrections requested..."><?= e($sub['review_feedback'] ?? '') ?></textarea>
                                                <small class="text-muted" style="font-size: 0.75rem;">
                                                    * Required when requesting corrections. Optional when approving.
                                                </small>
                                            </div>

                                            <div class="d-flex align-items-center justify-content-between pt-3 border-top">
                                                <a href="<?= base_url('submissions/history.php?assignment_id=' . $sub['assignment_id']) ?>" class="btn btn-outline-secondary btn-sm rounded-pill px-3">
                                                    <i class="bi bi-clock-history me-1"></i> Full Attempt History
                                                </a>
                                                <div class="d-flex gap-2">
                                                    <button type="button" class="btn btn-secondary btn-sm rounded-pill px-3" data-bs-dismiss="modal">Close</button>
                                                    <button type="submit" class="btn btn-primary btn-sm rounded-pill px-4 shadow-sm fw-semibold">
                                                        <i class="bi bi-check2-circle me-1"></i> Save Evaluation
                                                    </button>
                                                </div>
                                            </div>

                                        </form>

                                    </div>
                                </div>
                            </div>
                        </div>

                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($highlightId > 0): ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    var modalEl = document.getElementById('modalReview<?= (int)$highlightId ?>');
    if (modalEl) {
        var modal = new bootstrap.Modal(modalEl);
        modal.show();
    }
});
</script>
<?php endif; ?>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>