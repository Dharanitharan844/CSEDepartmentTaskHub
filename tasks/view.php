<?php
/**
 * CSE Department TaskHub - Task Detail & Assignment Overview
 * 
 * PHP version 8.2+
 * Displays comprehensive task information, target deadline, scope description,
 * guideline attachments, list of all assigned faculty members, and each
 * faculty member's deliverable submission and evaluation review status.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth.php';

// Route Guard: Must be authenticated
require_login();

$userId = current_user_id();
$taskId = (int)($_GET['id'] ?? 0);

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
        fp_creator.designation AS creator_designation
    FROM tasks t
    JOIN users u_creator ON t.created_by = u_creator.id
    LEFT JOIN faculty_profiles fp_creator ON fp_creator.user_id = u_creator.id
    WHERE t.id = :tid
    LIMIT 1
";

$task = db_fetch_one($taskSql, [':tid' => $taskId]);

if (!$task) {
    set_flash('danger', 'The requested task was not found in departmental records.');
    redirect('tasks/index.php');
}

// 2. Enforce Role-Based Access Control:
// HOD and ADMIN can view all departmental tasks.
// FACULTY can only view tasks that have been assigned to them.
$isHodOrAdmin = is_hod() || is_admin();
$currentUserAssignment = db_fetch_one("
    SELECT * 
    FROM task_assignments 
    WHERE task_id = :tid AND assigned_to = :uid 
    LIMIT 1
", [
    ':tid' => $taskId,
    ':uid' => $userId
]);

if (!$isHodOrAdmin && !$currentUserAssignment) {
    set_flash('danger', 'Access denied. You can only view details of tasks assigned to you.');
    redirect('tasks/index.php');
}

// 3. Fetch Task Attachments & Guidelines
$attachments = db_fetch_all("
    SELECT 
        a.*,
        u.full_name AS uploader_name
    FROM task_attachments a
    JOIN users u ON a.uploaded_by = u.id
    WHERE a.task_id = :tid
    ORDER BY a.created_at DESC
", [':tid' => $taskId]);

$guidelineFiles = array_filter($attachments, fn($att) => empty($att['submission_id']));
$evidenceFiles  = array_filter($attachments, fn($att) => !empty($att['submission_id']));

// 4. Fetch All Assigned Faculty & Submission Evaluation Statuses
$assignmentsSql = "
    SELECT 
        ta.id AS assignment_id,
        ta.task_id,
        ta.assigned_to,
        ta.status AS assignment_status,
        ta.remarks AS assignment_remarks,
        ta.assigned_at,
        ta.completed_at,
        u.id AS faculty_user_id,
        u.full_name AS faculty_name,
        u.email AS faculty_email,
        fp.employee_id AS faculty_emp_id,
        fp.designation AS faculty_designation,
        fp.phone AS faculty_phone,
        latest_sub.id AS latest_sub_id,
        latest_sub.attempt_number AS latest_attempt,
        latest_sub.submission_type,
        latest_sub.completion_description,
        latest_sub.review_status,
        latest_sub.submitted_at,
        latest_sub.reviewed_at,
        latest_sub.review_feedback,
        u_rev.full_name AS reviewer_name,
        (SELECT COUNT(*) FROM task_submissions WHERE assignment_id = ta.id) AS total_attempts
    FROM task_assignments ta
    JOIN users u ON ta.assigned_to = u.id
    LEFT JOIN faculty_profiles fp ON fp.user_id = u.id
    LEFT JOIN (
        SELECT ts1.*
        FROM task_submissions ts1
        JOIN (
            SELECT assignment_id, MAX(attempt_number) AS max_attempt
            FROM task_submissions
            GROUP BY assignment_id
        ) ts2 ON ts1.assignment_id = ts2.assignment_id AND ts1.attempt_number = ts2.max_attempt
    ) latest_sub ON latest_sub.assignment_id = ta.id
    LEFT JOIN users u_rev ON latest_sub.reviewed_by = u_rev.id
    WHERE ta.task_id = :tid
    ORDER BY u.full_name ASC
";

$assignments = db_fetch_all($assignmentsSql, [':tid' => $taskId]);

// Calculate summary metrics
$totalAssigned = count($assignments);
$completedCount = 0;
$pendingReviewCount = 0;
$revisionCount = 0;
$pendingSubmissionCount = 0;

foreach ($assignments as $asgn) {
    $rstat = $asgn['review_status'] ?? null;
    if ($rstat === 'APPROVED') {
        $completedCount++;
    } elseif ($rstat === 'PENDING_REVIEW') {
        $pendingReviewCount++;
    } elseif ($rstat === 'REVISION_REQUIRED') {
        $revisionCount++;
    } else {
        $pendingSubmissionCount++;
    }
}

$pageTitle = 'Task Details: ' . $task['title'];
$activeNav = 'tasks';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="row justify-content-center mb-4">
    <div class="col-lg-11">
        <!-- Navigation Breadcrumb -->
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb small mb-0">
                    <li class="breadcrumb-item"><a href="<?= base_url('tasks/index.php') ?>" class="text-decoration-none">Department Tasks</a></li>
                    <li class="breadcrumb-item active" aria-current="page"><?= e($task['title']) ?></li>
                </ol>
            </nav>
            <div class="d-flex align-items-center gap-2">
                <?php if ($isHodOrAdmin): ?>
                    <a href="<?= base_url('tasks/edit.php?id=' . $taskId) ?>" class="btn btn-outline-primary btn-sm shadow-sm">
                        <i class="bi bi-pencil-square me-1"></i> Edit / Manage Task
                    </a>
                <?php endif; ?>
                <a href="<?= base_url('tasks/index.php') ?>" class="btn btn-outline-secondary btn-sm shadow-sm">
                    <i class="bi bi-arrow-left me-1"></i> Back to Directory
                </a>
            </div>
        </div>

        <!-- Task Overview Header Card -->
        <div class="card shadow-sm border-0 mb-4 overflow-hidden">
            <div class="card-header bg-dark-navy text-white p-4 border-0">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge bg-primary bg-opacity-75 px-3 py-1 font-monospace text-uppercase" style="font-size: 0.75rem;">
                            <?= e($task['category']) ?>
                        </span>
                        <?= priority_badge($task['priority']) ?>
                        <?= status_badge($task['status']) ?>
                    </div>
                    <span class="text-light text-opacity-75 small">
                        Task #<?= $taskId ?> &bull; Created <?= format_datetime($task['created_at']) ?>
                    </span>
                </div>
                <h1 class="h3 fw-bold mb-2 text-white"><?= e($task['title']) ?></h1>
                <div class="d-flex flex-wrap align-items-center gap-4 text-light text-opacity-75 small mt-2">
                    <div>
                        <i class="bi bi-person-circle me-1"></i>
                        Assigned By: <strong><?= e($task['creator_name']) ?></strong>
                        <?php if (!empty($task['creator_designation'])): ?>
                            <span class="text-opacity-50">(<?= e($task['creator_designation']) ?>)</span>
                        <?php endif; ?>
                    </div>
                    <div>
                        <i class="bi bi-calendar-event me-1 text-warning"></i>
                        Target Deadline: <strong class="text-warning"><?= format_datetime($task['due_date'], 'M d, Y h:i A') ?></strong>
                        <span class="badge bg-dark border border-secondary ms-1"><?= time_ago($task['due_date']) ?></span>
                    </div>
                </div>
            </div>

            <!-- Task Scope & Description Body -->
            <div class="card-body p-4 bg-white">
                <div class="row g-4">
                    <div class="col-lg-8 border-end-lg">
                        <h6 class="text-uppercase fw-bold text-muted small mb-2" style="letter-spacing: 0.05em;">
                            <i class="bi bi-card-text me-1 text-primary"></i> Scope &amp; Instructions
                        </h6>
                        <div class="p-3 bg-light rounded-3 text-secondary" style="font-size: 0.95rem; line-height: 1.6;">
                            <?php if (!empty($task['description'])): ?>
                                <?= nl2br(e($task['description'])) ?>
                            <?php else: ?>
                                <span class="fst-italic text-muted">No specific written scope or instructions provided.</span>
                            <?php endif; ?>
                        </div>

                        <!-- Guideline Attachments Section -->
                        <?php if (!empty($guidelineFiles)): ?>
                            <div class="mt-4">
                                <h6 class="text-uppercase fw-bold text-muted small mb-2" style="letter-spacing: 0.05em;">
                                    <i class="bi bi-paperclip me-1 text-primary"></i> Guidelines &amp; Template Files
                                </h6>
                                <div class="list-group list-group-flush border rounded-3 overflow-hidden">
                                    <?php foreach ($guidelineFiles as $gFile): ?>
                                        <?php 
                                            $gExt = strtolower(pathinfo($gFile['original_name'], PATHINFO_EXTENSION));
                                            $isSpreadsheet = in_array($gExt, ['xlsx', 'xls', 'csv'], true);
                                        ?>
                                        <div class="list-group-item d-flex align-items-center justify-content-between p-3 bg-white">
                                            <div class="d-flex align-items-center gap-3">
                                                <i class="bi <?= $isSpreadsheet ? 'bi-file-earmark-excel-fill text-success' : 'bi-file-earmark-text text-primary' ?> fs-3"></i>
                                                <div>
                                                    <div class="fw-semibold text-dark"><?= e($gFile['original_name']) ?></div>
                                                    <small class="text-muted">
                                                        <?= format_file_size((int)$gFile['file_size']) ?> &bull; Uploaded by <?= e($gFile['uploader_name']) ?>
                                                    </small>
                                                </div>
                                            </div>
                                            <a href="<?= base_url('submissions/download.php?id=' . $gFile['id']) ?>" class="btn btn-sm <?= $isSpreadsheet ? 'btn-success fw-semibold' : 'btn-outline-primary' ?> d-inline-flex align-items-center gap-1">
                                                <i class="bi <?= $isSpreadsheet ? 'bi-cloud-arrow-down-fill' : 'bi-download' ?>"></i>
                                                <?= $isSpreadsheet ? 'Download Analysis Sheet' : 'Download' ?>
                                            </a>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Progress Summary Metrics Sidebar -->
                    <div class="col-lg-4">
                        <h6 class="text-uppercase fw-bold text-muted small mb-3" style="letter-spacing: 0.05em;">
                            <i class="bi bi-pie-chart me-1 text-primary"></i> Allocation Progress
                        </h6>
                        <div class="list-group list-group-flush border rounded-3 mb-3">
                            <div class="list-group-item d-flex justify-content-between align-items-center p-3">
                                <span><i class="bi bi-people-fill text-primary me-2"></i>Total Faculty Assigned</span>
                                <span class="badge bg-primary rounded-pill"><?= $totalAssigned ?></span>
                            </div>
                            <div class="list-group-item d-flex justify-content-between align-items-center p-3">
                                <span><i class="bi bi-check-circle-fill text-success me-2"></i>Approved Deliverables</span>
                                <span class="badge bg-success rounded-pill"><?= $completedCount ?></span>
                            </div>
                            <div class="list-group-item d-flex justify-content-between align-items-center p-3">
                                <span><i class="bi bi-clock-history text-warning me-2"></i>Under Evaluation</span>
                                <span class="badge bg-warning text-dark rounded-pill"><?= $pendingReviewCount ?></span>
                            </div>
                            <div class="list-group-item d-flex justify-content-between align-items-center p-3">
                                <span><i class="bi bi-exclamation-triangle-fill text-danger me-2"></i>Revisions Required</span>
                                <span class="badge bg-danger rounded-pill"><?= $revisionCount ?></span>
                            </div>
                            <div class="list-group-item d-flex justify-content-between align-items-center p-3">
                                <span><i class="bi bi-hourglass-split text-secondary me-2"></i>Pending Submission</span>
                                <span class="badge bg-secondary rounded-pill"><?= $pendingSubmissionCount ?></span>
                            </div>
                        </div>

                        <?php if ($currentUserAssignment): ?>
                            <div class="card bg-primary bg-opacity-10 border-primary border-opacity-25 p-3 rounded-3">
                                <div class="d-flex align-items-center gap-2 mb-2">
                                    <i class="bi bi-person-check-fill text-primary fs-5"></i>
                                    <h6 class="mb-0 fw-bold text-primary">Your Assignment Status</h6>
                                </div>
                                <p class="small text-secondary mb-3">
                                    You are assigned to this task. Submission status: 
                                    <strong><?= e($currentUserAssignment['status']) ?></strong>.
                                </p>
                                <a href="<?= base_url('submissions/submit.php?assignment_id=' . $currentUserAssignment['id']) ?>" class="btn btn-primary btn-sm w-100 fw-semibold">
                                    <i class="bi bi-file-earmark-arrow-up me-1"></i> Submit / Update Deliverable
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Assigned Faculty Allocation & Deliverable Review Table -->
        <div class="card shadow-sm border-0 mb-4 overflow-hidden">
            <div class="card-header bg-white py-3 px-4 border-bottom d-flex align-items-center justify-content-between">
                <div>
                    <h5 class="card-title fw-bold mb-0 text-dark">
                        <i class="bi bi-people me-2 text-primary"></i> Assigned Faculty &amp; Deliverable Statuses
                    </h5>
                    <small class="text-muted">Real-time tracking of submissions, revision attempts, and HOD evaluations for this task.</small>
                </div>
                <span class="badge bg-secondary-subtle text-secondary-emphasis px-3 py-2 rounded-pill font-monospace">
                    <?= $totalAssigned ?> Allocated Member<?= $totalAssigned === 1 ? '' : 's' ?>
                </span>
            </div>

            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light text-uppercase small" style="font-size: 0.72rem; letter-spacing: 0.05em;">
                            <tr>
                                <th style="width: 40px;" class="text-center">#</th>
                                <th>Faculty Member</th>
                                <th>Remarks / Notes</th>
                                <th style="width: 140px;">Deliverable State</th>
                                <th style="width: 160px;">Evaluation Status</th>
                                <th style="width: 160px;" class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($assignments)): ?>
                                <tr>
                                    <td colspan="6" class="text-center py-5 text-muted">
                                        <i class="bi bi-person-x fs-2 d-block mb-2"></i>
                                        No faculty members have been allocated to this task yet.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($assignments as $idx => $asgn): 
                                    $isSelf = ((int)$asgn['faculty_user_id'] === $userId);
                                    $rstat = $asgn['review_status'] ?? null;
                                ?>
                                    <tr class="<?= $isSelf ? 'table-primary bg-opacity-25' : '' ?>">
                                        <td class="text-center text-muted small"><?= $idx + 1 ?></td>
                                        <td>
                                            <div class="d-flex align-items-center gap-2">
                                                <i class="bi bi-person-circle fs-4 text-primary"></i>
                                                <div>
                                                    <div class="fw-bold text-dark">
                                                        <?= e($asgn['faculty_name']) ?>
                                                        <?php if ($isSelf): ?>
                                                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle ms-1" style="font-size: 0.65rem;">You</span>
                                                        <?php endif; ?>
                                                    </div>
                                                    <small class="text-muted">
                                                        <?= e($asgn['faculty_designation'] ?? 'Faculty') ?>
                                                        <?php if (!empty($asgn['faculty_emp_id'])): ?>
                                                            &bull; <?= e($asgn['faculty_emp_id']) ?>
                                                        <?php endif; ?>
                                                    </small>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="small">
                                            <?php if (!empty($asgn['assignment_remarks'])): ?>
                                                <span class="text-secondary fst-italic">"<?= e($asgn['assignment_remarks']) ?>"</span>
                                            <?php else: ?>
                                                <span class="text-muted">—</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if (!empty($asgn['latest_sub_id'])): ?>
                                                <div>
                                                    <span class="badge bg-light text-dark border small">
                                                        Attempt #<?= (int)$asgn['latest_attempt'] ?>
                                                    </span>
                                                    <span class="badge bg-info-subtle text-info-emphasis border small">
                                                        <?= e($asgn['submission_type']) ?>
                                                    </span>
                                                </div>
                                                <small class="text-muted d-block mt-1" style="font-size: 0.72rem;">
                                                    Submitted <?= format_datetime($asgn['submitted_at'], 'M d, Y') ?>
                                                </small>
                                            <?php else: ?>
                                                <span class="badge bg-secondary-subtle text-secondary small">Not Yet Submitted</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($rstat === 'APPROVED'): ?>
                                                <span class="badge bg-success-subtle text-success border border-success-subtle">
                                                    <i class="bi bi-check-circle-fill me-1"></i> Approved
                                                </span>
                                            <?php elseif ($rstat === 'REVISION_REQUIRED'): ?>
                                                <span class="badge bg-danger-subtle text-danger border border-danger-subtle">
                                                    <i class="bi bi-exclamation-triangle-fill me-1"></i> Corrections Req.
                                                </span>
                                            <?php elseif ($rstat === 'PENDING_REVIEW'): ?>
                                                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">
                                                    <i class="bi bi-hourglass-split me-1"></i> Pending Review
                                                </span>
                                            <?php else: ?>
                                                <span class="badge bg-light text-muted border">Awaiting Work</span>
                                            <?php endif; ?>

                                            <?php if (!empty($asgn['review_feedback'])): ?>
                                                <div class="mt-1 small text-muted text-truncate" style="max-width: 220px;" title="<?= e($asgn['review_feedback']) ?>">
                                                    <i class="bi bi-chat-left-quote me-1"></i> <?= e($asgn['review_feedback']) ?>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end">
                                            <div class="btn-group btn-group-sm">
                                                <?php if ($isSelf): ?>
                                                    <a href="<?= base_url('submissions/submit.php?assignment_id=' . $asgn['assignment_id']) ?>" class="btn btn-primary" title="Submit Deliverable">
                                                        <i class="bi bi-file-earmark-arrow-up me-1"></i> Submit
                                                    </a>
                                                <?php endif; ?>

                                                <?php if (!empty($asgn['latest_sub_id'])): ?>
                                                    <a href="<?= base_url('submissions/history.php?assignment_id=' . $asgn['assignment_id']) ?>" class="btn btn-outline-secondary" title="View Submission History">
                                                        <i class="bi bi-clock-history me-1"></i> History
                                                    </a>
                                                <?php endif; ?>

                                                <?php if ($isHodOrAdmin && !empty($asgn['latest_sub_id']) && $rstat === 'PENDING_REVIEW'): ?>
                                                    <a href="<?= base_url('submissions/review.php?highlight=' . $asgn['latest_sub_id']) ?>" class="btn btn-warning text-dark" title="Evaluate Deliverable">
                                                        <i class="bi bi-clipboard2-check me-1"></i> Review
                                                    </a>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
