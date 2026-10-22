<?php
/**
 * CSE Department TaskHub - Task Deliverable & Multi-Attempt History View
 * 
 * PHP version 8.2+
 * Displays complete timeline of submission attempts, partial/non-completion
 * explanations, attached evidence documents, and HOD review evaluations.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth.php';

// Authentication Guard
require_login();

$userId = current_user_id();
$assignmentId = (int)($_GET['assignment_id'] ?? 0);

if ($assignmentId <= 0) {
    set_flash('danger', 'Invalid assignment specified.');
    redirect('submissions/index.php');
}

// 1. Fetch Assignment and Task Information
$assignment = db_fetch_one("
    SELECT 
        ta.id AS assignment_id,
        ta.task_id,
        ta.assigned_to,
        ta.assigned_by,
        ta.status AS assignment_status,
        ta.remarks AS assignment_remarks,
        ta.assigned_at,
        ta.completed_at,
        t.title AS task_title,
        t.description AS task_description,
        t.category AS task_category,
        t.priority AS task_priority,
        t.status AS task_status,
        t.due_date,
        u_faculty.id AS faculty_id,
        u_faculty.full_name AS faculty_name,
        u_faculty.username AS faculty_username,
        u_faculty.email AS faculty_email,
        fp.employee_id AS faculty_emp_id,
        fp.designation AS faculty_designation,
        u_assigner.full_name AS assigner_name
    FROM task_assignments ta
    JOIN tasks t ON ta.task_id = t.id
    JOIN users u_faculty ON ta.assigned_to = u_faculty.id
    LEFT JOIN faculty_profiles fp ON fp.user_id = u_faculty.id
    JOIN users u_assigner ON ta.assigned_by = u_assigner.id
    WHERE ta.id = :aid
", [':aid' => $assignmentId]);

if (!$assignment) {
    set_flash('danger', 'Assignment not found in system records.');
    redirect('submissions/index.php');
}

// 2. Authorization Check
$isAssignedFaculty = ((int)$assignment['assigned_to'] === $userId);
$isHodOrAdmin = is_hod() || is_admin();

if (!$isAssignedFaculty && !$isHodOrAdmin) {
    set_flash('danger', 'Access denied. You do not have permission to view this submission history.');
    redirect('submissions/index.php');
}

// 3. Fetch All Submissions for This Assignment
$submissions = db_fetch_all("
    SELECT 
        ts.*,
        u_reviewer.full_name AS reviewer_name,
        u_submitter.full_name AS submitter_name
    FROM task_submissions ts
    LEFT JOIN users u_reviewer ON ts.reviewed_by = u_reviewer.id
    LEFT JOIN users u_submitter ON ts.submitted_by = u_submitter.id
    WHERE ts.assignment_id = :aid
    ORDER BY ts.attempt_number DESC
", [':aid' => $assignmentId]);

// Fetch attachments for all submissions
$submissionIds = array_column($submissions, 'id');
$attachmentsBySub = [];
if (!empty($submissionIds)) {
    $inPlaceholders = implode(',', array_fill(0, count($submissionIds), '?'));
    $attachments = db_fetch_all("
        SELECT * 
        FROM task_attachments 
        WHERE submission_id IN ({$inPlaceholders})
        ORDER BY id ASC
    ", $submissionIds);

    foreach ($attachments as $att) {
        $attachmentsBySub[$att['submission_id']][] = $att;
    }
}

$latestSub = $submissions[0] ?? null;
$needsRevision = ($latestSub && $latestSub['review_status'] === 'REVISION_REQUIRED');
$isPendingReview = ($latestSub && $latestSub['review_status'] === 'PENDING_REVIEW');
$isApproved = ($latestSub && $latestSub['review_status'] === 'APPROVED');

$pageTitle = 'Submission History & Review | ' . e($assignment['task_title']);
$activeNav = $isHodOrAdmin ? 'review' : 'submissions';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="row justify-content-center mb-5">
    <div class="col-lg-10 col-xl-9">

        <!-- Breadcrumbs -->
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-2 small">
                <li class="breadcrumb-item"><a href="<?= base_url() ?>" class="text-decoration-none">Home</a></li>
                <?php if ($isHodOrAdmin): ?>
                    <li class="breadcrumb-item"><a href="<?= base_url('submissions/review.php') ?>" class="text-decoration-none">HOD Review Portal</a></li>
                <?php else: ?>
                    <li class="breadcrumb-item"><a href="<?= base_url('submissions/index.php') ?>" class="text-decoration-none">My Submissions</a></li>
                <?php endif; ?>
                <li class="breadcrumb-item active" aria-current="page">Submission History</li>
            </ol>
        </nav>

        <!-- Top Header & Action Buttons -->
        <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
            <div>
                <h3 class="fw-bold mb-1 text-white d-flex align-items-center gap-2">
                    <i class="bi bi-clock-history text-primary"></i>
                    Deliverable Trail &amp; Evaluation
                </h3>
                <p class="text-white-50 small mb-0">
                    Audit timeline of submissions, reflection remarks, evidence attachments, and HOD feedback.
                </p>
            </div>

            <div class="d-flex align-items-center gap-2">
                <?php if ($isAssignedFaculty && $needsRevision): ?>
                    <a href="<?= base_url('submissions/submit.php?assignment_id=' . $assignmentId) ?>" class="btn btn-danger btn-sm rounded-pill px-3 shadow-sm fw-semibold">
                        <i class="bi bi-arrow-repeat me-1"></i> Submit Revised Attempt #<?= (int)$latestSub['attempt_number'] + 1 ?>
                    </a>
                <?php endif; ?>

                <?php if ($isHodOrAdmin && $isPendingReview): ?>
                    <a href="<?= base_url('submissions/review.php?highlight=' . $latestSub['id']) ?>" class="btn btn-warning btn-sm rounded-pill px-3 shadow-sm fw-semibold text-dark">
                        <i class="bi bi-award-fill me-1"></i> Review &amp; Evaluate Now
                    </a>
                <?php endif; ?>

                <a href="<?= $isHodOrAdmin ? base_url('submissions/review.php') : base_url('submissions/index.php') ?>" class="btn btn-outline-secondary btn-sm rounded-pill px-3">
                    <i class="bi bi-arrow-left me-1"></i> Back
                </a>
            </div>
        </div>

        <!-- Task & Faculty Profile Card -->
        <div class="card border-0 shadow-sm rounded-3 mb-4 bg-white overflow-hidden">
            <div class="card-header bg-dark-navy text-white py-3 px-4 d-flex align-items-center justify-content-between">
                <div class="d-flex align-items-center gap-2">
                    <span class="badge bg-primary text-white"><?= e($assignment['task_category']) ?></span>
                    <span class="fw-semibold text-truncate" style="max-width: 500px;"><?= e($assignment['task_title']) ?></span>
                </div>
                <div>
                    <?= priority_badge($assignment['task_priority']) ?>
                </div>
            </div>

            <div class="card-body p-4">
                <div class="row g-4">
                    <div class="col-md-7">
                        <label class="text-secondary small fw-semibold text-uppercase" style="font-size: 0.72rem;">Task Scope &amp; Instructions</label>
                        <p class="text-dark small mb-3">
                            <?= nl2br(e($assignment['task_description'] ?: 'No specific description provided.')) ?>
                        </p>
                        <?php if (!empty($assignment['assignment_remarks'])): ?>
                            <div class="p-2 px-3 bg-light rounded border text-muted small">
                                <strong>HOD Instructions:</strong> "<?= e($assignment['assignment_remarks']) ?>"
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="col-md-5 border-start-md ps-md-4">
                        <div class="mb-3">
                            <label class="text-secondary small fw-semibold text-uppercase" style="font-size: 0.72rem;">Assigned Faculty Member</label>
                            <div class="fw-bold text-dark">
                                <i class="bi bi-person-badge text-primary me-1"></i>
                                <?= e($assignment['faculty_name']) ?>
                            </div>
                            <small class="text-muted d-block" style="font-size: 0.75rem;">
                                <?= e($assignment['faculty_designation'] ?? 'Faculty Member') ?> &bull; <?= e($assignment['faculty_emp_id'] ?? 'ID: N/A') ?>
                            </small>
                        </div>

                        <div class="row g-2">
                            <div class="col-6">
                                <label class="text-secondary small fw-semibold text-uppercase" style="font-size: 0.72rem;">Deadline</label>
                                <div class="small fw-semibold text-danger">
                                    <?= format_datetime($assignment['due_date'], 'M d, Y') ?>
                                </div>
                            </div>
                            <div class="col-6">
                                <label class="text-secondary small fw-semibold text-uppercase" style="font-size: 0.72rem;">Lifecycle State</label>
                                <div>
                                    <?= status_badge($assignment['task_status']) ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Submissions History Section -->
        <h5 class="fw-bold text-white mb-3 d-flex align-items-center gap-2">
            <i class="bi bi-journal-text text-primary"></i>
            Submission Attempts (<?= count($submissions) ?>)
        </h5>

        <?php if (empty($submissions)): ?>
            <div class="card border-0 shadow-sm rounded-3 p-5 text-center bg-white mb-4">
                <i class="bi bi-inbox text-secondary fs-1 mb-2"></i>
                <h6 class="fw-bold text-dark">No Deliverables Submitted Yet</h6>
                <p class="text-muted small mb-3">
                    The assigned faculty member has not yet submitted deliverable documentation for this task.
                </p>
                <?php if ($isAssignedFaculty): ?>
                    <div>
                        <a href="<?= base_url('submissions/submit.php?assignment_id=' . $assignmentId) ?>" class="btn btn-primary btn-sm rounded-pill px-4">
                            <i class="bi bi-upload me-1"></i> Submit Deliverable Now
                        </a>
                    </div>
                <?php endif; ?>
            </div>
        <?php else: ?>

            <div class="d-flex flex-column gap-4 mb-4">
                <?php foreach ($submissions as $index => $sub): 
                    $subId = (int)$sub['id'];
                    $attemptNum = (int)$sub['attempt_number'];
                    $isLatestAttempt = ($index === 0);
                    $subAttachments = $attachmentsBySub[$subId] ?? [];
                ?>
                    <div class="card border-0 shadow-sm rounded-3 bg-white overflow-hidden <?= ($sub['review_status'] === 'APPROVED') ? 'border-start border-success border-4' : (($sub['review_status'] === 'REVISION_REQUIRED') ? 'border-start border-danger border-4' : 'border-start border-warning border-4') ?>">
                        
                        <!-- Attempt Header -->
                        <div class="card-header bg-light py-3 px-4 d-flex flex-wrap align-items-center justify-content-between gap-2 border-bottom">
                            <div class="d-flex align-items-center gap-2">
                                <span class="badge bg-dark text-white px-2 py-1">
                                    Attempt #<?= $attemptNum ?>
                                    <?= $isLatestAttempt ? ' (Latest)' : '' ?>
                                </span>
                                <div>
                                    <?= submission_type_badge($sub['submission_type']) ?>
                                </div>
                                <div>
                                    <?= review_status_badge($sub['review_status']) ?>
                                </div>
                            </div>

                            <div class="text-secondary small">
                                <i class="bi bi-calendar-check me-1"></i>
                                Submitted: <?= format_datetime($sub['submitted_at']) ?>
                            </div>
                        </div>

                        <div class="card-body p-4">
                            <!-- Reflection Content Based on Submission Type -->
                            <?php if ($sub['submission_type'] === 'COMPLETED'): ?>
                                <div class="mb-3">
                                    <label class="text-secondary small fw-bold text-uppercase" style="font-size: 0.72rem;">Deliverable Summary &amp; Outcomes</label>
                                    <div class="p-3 rounded border small text-dark history-summary-box">
                                        <?= nl2br(e($sub['completion_description'] ?: 'No deliverable description provided.')) ?>
                                    </div>
                                </div>

                            <?php elseif ($sub['submission_type'] === 'PARTIAL'): ?>
                                <?php if (!empty($sub['completion_description'])): ?>
                                    <div class="mb-3">
                                        <label class="text-secondary small fw-bold text-uppercase" style="font-size: 0.72rem;">Completed Portions Summary</label>
                                        <div class="p-3 bg-body-tertiary rounded border small text-dark">
                                            <?= nl2br(e($sub['completion_description'])) ?>
                                        </div>
                                    </div>
                                <?php endif; ?>

                                <div class="mb-3">
                                    <label class="text-warning-emphasis small fw-bold text-uppercase" style="font-size: 0.72rem;">
                                        <i class="bi bi-pie-chart-fill text-warning me-1"></i> Partial Work Explanation, Remaining Items &amp; Blockers
                                    </label>
                                    <div class="p-3 bg-warning-subtle rounded border border-warning-subtle small text-dark">
                                        <?= nl2br(e($sub['partial_work_explanation'] ?: 'No explanation detailed.')) ?>
                                    </div>
                                </div>

                            <?php elseif ($sub['submission_type'] === 'NOT_COMPLETED'): ?>
                                <div class="mb-3">
                                    <label class="text-danger-emphasis small fw-bold text-uppercase" style="font-size: 0.72rem;">
                                        <i class="bi bi-exclamation-octagon-fill text-danger me-1"></i> Reason for Non-Completion &amp; Formal Justification
                                    </label>
                                    <div class="p-3 bg-danger-subtle rounded border border-danger-subtle small text-dark">
                                        <?= nl2br(e($sub['non_completion_reason'] ?: 'No formal explanation provided.')) ?>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <!-- Attachments -->
                            <?php if (!empty($subAttachments)): ?>
                                <div class="mb-3">
                                    <label class="text-secondary small fw-bold text-uppercase" style="font-size: 0.72rem;">
                                        <i class="bi bi-paperclip me-1"></i> Supporting Evidence Attachments (<?= count($subAttachments) ?>)
                                    </label>
                                    <div class="row g-2">
                                        <?php foreach ($subAttachments as $att): 
                                            $sizeKb = round((int)$att['file_size'] / 1024, 1);
                                            $isLarge = $sizeKb > 1024;
                                            $sizeFormatted = $isLarge ? round($sizeKb / 1024, 2) . ' MB' : $sizeKb . ' KB';
                                        ?>
                                            <div class="col-md-6">
                                                <div class="d-flex align-items-center justify-content-between p-2 px-3 border rounded bg-light">
                                                    <div class="d-flex align-items-center gap-2 overflow-hidden me-2">
                                                        <i class="bi bi-file-earmark-check-fill text-primary fs-5"></i>
                                                        <div class="text-truncate">
                                                            <span class="small fw-semibold text-dark text-truncate d-block" title="<?= e($att['original_name']) ?>">
                                                                <?= e($att['original_name']) ?>
                                                            </span>
                                                            <small class="text-muted" style="font-size: 0.72rem;">
                                                                <?= $sizeFormatted ?> &bull; <?= e($att['mime_type']) ?>
                                                            </small>
                                                        </div>
                                                    </div>
                                                    <div>
                                                        <a href="<?= base_url('submissions/download.php?id=' . $att['id']) ?>" 
                                                           class="btn btn-outline-primary btn-sm py-1 px-2 rounded" 
                                                           title="Download Attachment">
                                                            <i class="bi bi-download"></i>
                                                        </a>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <!-- Evaluator Review Card Body -->
                            <div class="mt-4 pt-3 border-top">
                                <?php if ($sub['review_status'] === 'PENDING_REVIEW'): ?>
                                    <div class="p-3 bg-warning-subtle rounded border border-warning-subtle d-flex align-items-center justify-content-between">
                                        <div class="d-flex align-items-center gap-2 text-warning-emphasis small">
                                            <i class="bi bi-hourglass-split fs-5"></i>
                                            <span>This submission is currently in the queue awaiting review by the Head of Department.</span>
                                        </div>
                                        <?php if ($isHodOrAdmin): ?>
                                            <a href="<?= base_url('submissions/review.php?highlight=' . $subId) ?>" class="btn btn-dark btn-sm rounded-pill px-3 shadow-sm">
                                                <i class="bi bi-check2-square me-1"></i> Evaluate
                                            </a>
                                        <?php endif; ?>
                                    </div>

                                <?php elseif ($sub['review_status'] === 'APPROVED'): ?>
                                    <div class="p-3 bg-success-subtle rounded border border-success-subtle">
                                        <div class="d-flex align-items-center justify-content-between mb-2">
                                            <div class="d-flex align-items-center gap-2 text-success fw-bold small">
                                                <i class="bi bi-check-circle-fill"></i>
                                                Approved by <?= e($sub['reviewer_name'] ?: 'Head of Department') ?>
                                            </div>
                                            <small class="history-reviewed-date" style="font-size: 0.75rem;">
                                                Reviewed: <?= format_datetime($sub['reviewed_at']) ?>
                                            </small>
                                        </div>
                                        <?php if (!empty($sub['review_feedback'])): ?>
                                            <p class="small text-dark mb-0 bg-white p-2 rounded border border-success-subtle">
                                                <strong>Evaluator Remarks:</strong> <?= nl2br(e($sub['review_feedback'])) ?>
                                            </p>
                                        <?php endif; ?>
                                    </div>

                                <?php elseif ($sub['review_status'] === 'REVISION_REQUIRED'): ?>
                                    <div class="p-3 bg-danger-subtle rounded border border-danger-subtle history-revision-box">
                                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                                            <div class="d-flex align-items-center gap-2 text-danger fw-bold small">
                                                <i class="bi bi-exclamation-triangle-fill"></i>
                                                Correction Required &bull; Evaluated by <?= e($sub['reviewer_name'] ?: 'Head of Department') ?>
                                            </div>
                                            <small class="text-muted" style="font-size: 0.75rem;">
                                                Reviewed: <?= format_datetime($sub['reviewed_at']) ?>
                                            </small>
                                        </div>
                                        <p class="small text-danger-emphasis mb-2 bg-white p-2 rounded border border-danger-subtle">
                                            <strong>Correction Instructions:</strong><br>
                                            <?= nl2br(e($sub['review_feedback'] ?: 'Please revise deliverables according to instructions.')) ?>
                                        </p>

                                        <?php if ($isAssignedFaculty && $isLatestAttempt): ?>
                                            <div class="mt-2 text-end">
                                                <a href="<?= base_url('submissions/submit.php?assignment_id=' . $assignmentId) ?>" class="btn btn-danger btn-sm rounded-pill px-3 shadow-sm">
                                                    <i class="bi bi-arrow-repeat me-1"></i> Submit Attempt #<?= $attemptNum + 1 ?>
                                                </a>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </div>

                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

        <?php endif; ?>

    </div>
</div>


<style>
    /* Submission history contrast fixes for the dark TaskHub theme */
    .history-summary-box {
        background: #eaf0f8 !important;
        color: #172033 !important;
        line-height: 1.6;
        overflow-wrap: anywhere;
    }

    .history-revision-box {
        color: #7f1d1d;
        line-height: 1.5;
    }

    .history-revision-box .history-reviewed-date {
        color: #842029 !important;
        font-weight: 600;
    }

    .history-revision-box p {
        color: #172033 !important;
        line-height: 1.6;
        overflow-wrap: anywhere;
    }

    @media (max-width: 575.98px) {
        .history-revision-box .history-reviewed-date {
            display: block;
            width: 100%;
        }

        .history-revision-box .btn {
            max-width: 100%;
            white-space: normal;
        }
    }
</style>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>