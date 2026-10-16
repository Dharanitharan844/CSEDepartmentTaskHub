<?php
/**
 * CSE Department TaskHub - Faculty Submissions Dashboard
 * 
 * PHP version 8.2+
 * Allows authenticated faculty members to view assigned tasks,
 * inspection statuses, deadline indicators, submission history,
 * and launch submission/revision forms.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth.php';

// Preserve the existing role guard for authenticated users.
require_role(['FACULTY', 'HOD']);

// HOD reviews faculty submissions through the dedicated Review Portal.
if (is_hod()) {
    redirect('submissions/review.php');
}

$userId = current_user_id();
$pageTitle = 'My Assigned Tasks & Submissions';
$activeNav = 'submissions';

// 1. Fetch Metrics for Current Faculty
$statsQuery = "
    SELECT 
        COUNT(DISTINCT ta.id) AS total_assigned,
        COUNT(DISTINCT CASE WHEN latest_sub.id IS NULL OR latest_sub.review_status = 'REVISION_REQUIRED' THEN ta.id END) AS pending_action,
        COUNT(DISTINCT CASE WHEN latest_sub.review_status = 'PENDING_REVIEW' THEN ta.id END) AS under_review,
        COUNT(DISTINCT CASE WHEN latest_sub.review_status = 'APPROVED' THEN ta.id END) AS approved,
        COUNT(DISTINCT CASE WHEN latest_sub.review_status = 'REVISION_REQUIRED' THEN ta.id END) AS revision_required
    FROM task_assignments ta
    JOIN tasks t ON t.id = ta.task_id
    LEFT JOIN (
        SELECT ts1.*
        FROM task_submissions ts1
        JOIN (
            SELECT assignment_id, MAX(attempt_number) AS max_attempt
            FROM task_submissions
            GROUP BY assignment_id
        ) ts2 ON ts1.assignment_id = ts2.assignment_id AND ts1.attempt_number = ts2.max_attempt
    ) latest_sub ON latest_sub.assignment_id = ta.id
    WHERE ta.assigned_to = :uid
      AND t.status <> 'cancelled'
";
$stats = db_fetch_one($statsQuery, [':uid' => $userId]) ?: [
    'total_assigned'    => 0,
    'pending_action'    => 0,
    'under_review'      => 0,
    'approved'          => 0,
    'revision_required' => 0
];

// 2. Fetch Tasks Assigned to Current Faculty
$searchQuery = sanitize_input($_GET['q'] ?? '');
$categoryFilter = sanitize_input($_GET['category'] ?? '');
$statusFilter = sanitize_input($_GET['status'] ?? '');

$sql = "
    SELECT 
        ta.id AS assignment_id,
        ta.task_id,
        ta.status AS assignment_status,
        ta.remarks AS assignment_remarks,
        ta.assigned_at,
        t.title AS task_title,
        t.description AS task_description,
        t.category AS task_category,
        t.priority AS task_priority,
        t.status AS task_status,
        t.due_date,
        u_creator.full_name AS assigned_by_name,
        latest_sub.id AS latest_submission_id,
        latest_sub.attempt_number AS latest_attempt,
        latest_sub.submission_type AS latest_submission_type,
        latest_sub.review_status AS latest_review_status,
        latest_sub.submitted_at AS latest_submitted_at,
        latest_sub.reviewed_at AS latest_reviewed_at,
        latest_sub.review_feedback AS latest_review_feedback
    FROM task_assignments ta
    JOIN tasks t ON ta.task_id = t.id
    JOIN users u_creator ON t.created_by = u_creator.id
    LEFT JOIN (
        SELECT ts1.*
        FROM task_submissions ts1
        JOIN (
            SELECT assignment_id, MAX(attempt_number) AS max_attempt
            FROM task_submissions
            GROUP BY assignment_id
        ) ts2 ON ts1.assignment_id = ts2.assignment_id AND ts1.attempt_number = ts2.max_attempt
    ) latest_sub ON latest_sub.assignment_id = ta.id
    WHERE ta.assigned_to = :uid
      AND t.status <> 'cancelled'
";

$params = [':uid' => $userId];

if ($searchQuery !== '') {
    $sql .= " AND (t.title LIKE :q OR t.description LIKE :q OR t.category LIKE :q)";
    $params[':q'] = "%{$searchQuery}%";
}

if ($categoryFilter !== '' && $categoryFilter !== 'all') {
    $sql .= " AND t.category = :cat";
    $params[':cat'] = $categoryFilter;
}

if ($statusFilter !== '' && $statusFilter !== 'all') {
    if ($statusFilter === 'pending') {
        $sql .= " AND (latest_sub.id IS NULL)";
    } elseif ($statusFilter === 'under_review') {
        $sql .= " AND (latest_sub.review_status = 'PENDING_REVIEW')";
    } elseif ($statusFilter === 'approved') {
        $sql .= " AND (latest_sub.review_status = 'APPROVED')";
    } elseif ($statusFilter === 'revision_required') {
        $sql .= " AND (latest_sub.review_status = 'REVISION_REQUIRED')";
    }
}

$sql .= "
    ORDER BY 
        CASE 
            WHEN latest_sub.review_status = 'REVISION_REQUIRED' THEN 1
            WHEN latest_sub.id IS NULL THEN 2
            WHEN latest_sub.review_status = 'PENDING_REVIEW' THEN 3
            WHEN latest_sub.review_status = 'APPROVED' THEN 4
            ELSE 5
        END,
        t.due_date ASC
";

$assignments = db_fetch_all($sql, $params);

// Fetch available categories for filter dropdown
$categories = db_fetch_all("
    SELECT DISTINCT category 
    FROM tasks t 
    JOIN task_assignments ta ON ta.task_id = t.id 
    WHERE ta.assigned_to = :uid
      AND t.status <> 'cancelled'
    ORDER BY category ASC
", [':uid' => $userId]);

require_once dirname(__DIR__) . '/includes/header.php';
?>

<!-- Header Section -->
<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
    <div>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-1 small">
                <li class="breadcrumb-item"><a href="<?= base_url() ?>" class="text-decoration-none">Home</a></li>
                <li class="breadcrumb-item active" aria-current="page">Faculty Workspace</li>
            </ol>
        </nav>
        <h2 class="fw-bold mb-1 d-flex align-items-center gap-2">
            <i class="bi bi-person-workspace text-primary"></i>
            My Assigned Tasks &amp; Submissions
        </h2>
        <p class="text-secondary mb-0 small">
            Review departmental assignments, submit completed deliverables, provide reflections, or review evaluator feedback.
        </p>
    </div>

    <?php if (is_hod()): ?>
        <div>
            <a href="<?= base_url('submissions/review.php') ?>" class="btn btn-dark btn-sm rounded-pill px-3 shadow-sm">
                <i class="bi bi-clipboard2-check me-1"></i> Switch to HOD Review Portal
            </a>
        </div>
    <?php endif; ?>
</div>

<!-- Summary Metrics Cards -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <a href="<?= base_url('submissions/index.php') ?>" class="text-decoration-none">
            <div class="card h-100 card-hoverable border-0 shadow-sm bg-white <?= ($statusFilter === 'all' || $statusFilter === '') ? 'border-bottom border-primary border-4' : '' ?>">
                <div class="card-body p-3">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="text-secondary small fw-semibold">Assigned Tasks</span>
                        <span class="stat-card-icon bg-primary-subtle text-primary" style="width: 36px; height: 36px; font-size: 1.1rem;">
                            <i class="bi bi-kanban"></i>
                        </span>
                    </div>
                    <div class="h3 fw-bold mb-0 text-dark"><?= (int)$stats['total_assigned'] ?></div>
                    <small class="text-muted" style="font-size: 0.75rem;">Total department allocations</small>
                </div>
            </div>
        </a>
    </div>

    <div class="col-6 col-md-3">
        <a href="<?= base_url('submissions/index.php?status=pending') ?>" class="text-decoration-none">
            <div class="card h-100 card-hoverable border-0 shadow-sm bg-white <?= ($statusFilter === 'pending') ? 'border-bottom border-warning border-4' : '' ?>">
                <div class="card-body p-3">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="text-secondary small fw-semibold">Action Needed</span>
                        <span class="stat-card-icon bg-warning-subtle text-warning" style="width: 36px; height: 36px; font-size: 1.1rem;">
                            <i class="bi bi-clock-history"></i>
                        </span>
                    </div>
                    <div class="h3 fw-bold mb-0 text-warning"><?= (int)$stats['pending_action'] ?></div>
                    <small class="text-muted" style="font-size: 0.75rem;">Pending or correction required</small>
                </div>
            </div>
        </a>
    </div>

    <div class="col-6 col-md-3">
        <a href="<?= base_url('submissions/index.php?status=under_review') ?>" class="text-decoration-none">
            <div class="card h-100 card-hoverable border-0 shadow-sm bg-white <?= ($statusFilter === 'under_review') ? 'border-bottom border-info border-4' : '' ?>">
                <div class="card-body p-3">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="text-secondary small fw-semibold">Under Review</span>
                        <span class="stat-card-icon bg-info-subtle text-info" style="width: 36px; height: 36px; font-size: 1.1rem;">
                            <i class="bi bi-hourglass-split"></i>
                        </span>
                    </div>
                    <div class="h3 fw-bold mb-0 text-info"><?= (int)$stats['under_review'] ?></div>
                    <small class="text-muted" style="font-size: 0.75rem;">Awaiting HOD evaluation</small>
                </div>
            </div>
        </a>
    </div>

    <div class="col-6 col-md-3">
        <a href="<?= base_url('submissions/index.php?status=approved') ?>" class="text-decoration-none">
            <div class="card h-100 card-hoverable border-0 shadow-sm bg-white <?= ($statusFilter === 'approved') ? 'border-bottom border-success border-4' : '' ?>">
                <div class="card-body p-3">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="text-secondary small fw-semibold">Approved</span>
                        <span class="stat-card-icon bg-success-subtle text-success" style="width: 36px; height: 36px; font-size: 1.1rem;">
                            <i class="bi bi-check2-circle"></i>
                        </span>
                    </div>
                    <div class="h3 fw-bold mb-0 text-success"><?= (int)$stats['approved'] ?></div>
                    <small class="text-muted" style="font-size: 0.75rem;">Accepted deliverables</small>
                </div>
            </div>
        </a>
    </div>
</div>

<!-- Filters & Search Toolbar -->
<div class="card border-0 shadow-sm rounded-3 mb-4 bg-white">
    <div class="card-body p-3">
        <form method="GET" action="<?= base_url('submissions/index.php') ?>" class="row g-2 align-items-center">
            
            <div class="col-12 col-md-5">
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-light text-secondary border-end-0">
                        <i class="bi bi-search"></i>
                    </span>
                    <input type="text" name="q" class="form-control border-start-0" placeholder="Search by title, category, description..." value="<?= e($searchQuery) ?>">
                </div>
            </div>

            <div class="col-6 col-md-3">
                <select name="category" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="all">All Categories</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= e($cat['category']) ?>" <?= ($categoryFilter === $cat['category']) ? 'selected' : '' ?>>
                            <?= e($cat['category']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-6 col-md-2">
                <select name="status" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="all" <?= ($statusFilter === 'all' || $statusFilter === '') ? 'selected' : '' ?>>All Statuses</option>
                    <option value="pending" <?= ($statusFilter === 'pending') ? 'selected' : '' ?>>Pending Submission</option>
                    <option value="under_review" <?= ($statusFilter === 'under_review') ? 'selected' : '' ?>>Under Review</option>
                    <option value="approved" <?= ($statusFilter === 'approved') ? 'selected' : '' ?>>Approved</option>
                    <option value="revision_required" <?= ($statusFilter === 'revision_required') ? 'selected' : '' ?>>Revision Required</option>
                </select>
            </div>

            <div class="col-12 col-md-2 text-md-end">
                <div class="btn-group btn-group-sm w-100">
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-filter"></i> Filter
                    </button>
                    <?php if ($searchQuery !== '' || $categoryFilter !== '' || $statusFilter !== ''): ?>
                        <a href="<?= base_url('submissions/index.php') ?>" class="btn btn-outline-secondary" title="Reset Filters">
                            <i class="bi bi-x-circle"></i>
                        </a>
                    <?php endif; ?>
                </div>
            </div>

        </form>
    </div>
</div>

<!-- Assignments & Submissions Table -->
<div class="card border-0 shadow-sm rounded-3 overflow-hidden bg-white mb-4">
    <div class="card-header bg-white py-3 px-4 border-bottom d-flex align-items-center justify-content-between">
        <h6 class="mb-0 fw-bold text-dark d-flex align-items-center gap-2">
            <i class="bi bi-list-task text-primary"></i>
            Assigned Deliverables (<?= count($assignments) ?>)
        </h6>
        <span class="badge bg-light text-secondary border">
            Logged in: <?= e(current_user()['full_name'] ?? 'Faculty') ?>
        </span>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th scope="col" style="width: 32%;">Task Details</th>
                    <th scope="col" style="width: 12%;">Priority</th>
                    <th scope="col" style="width: 16%;">Deadline</th>
                    <th scope="col" style="width: 15%;">Review Status</th>
                    <th scope="col" style="width: 10%;">Attempt</th>
                    <th scope="col" class="text-end" style="width: 15%;">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($assignments)): ?>
                    <tr>
                        <td colspan="6" class="text-center py-5">
                            <div class="py-4">
                                <i class="bi bi-inbox text-secondary fs-1 d-block mb-3"></i>
                                <h6 class="fw-semibold text-dark">No Assigned Tasks Found</h6>
                                <p class="text-muted small mb-0">
                                    <?php if ($searchQuery !== '' || $categoryFilter !== '' || $statusFilter !== ''): ?>
                                        No tasks matched your active filter criteria. Try resetting filters.
                                    <?php else: ?>
                                        You currently have no tasks allocated by the Head of Department.
                                    <?php endif; ?>
                                </p>
                            </div>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($assignments as $row): 
                        $isOverdue = (!empty($row['due_date']) && strtotime($row['due_date']) < time() && $row['latest_review_status'] !== 'APPROVED');
                        $hasSubmitted = !empty($row['latest_submission_id']);
                        $needsRevision = ($row['latest_review_status'] === 'REVISION_REQUIRED');
                        $isPendingReview = ($row['latest_review_status'] === 'PENDING_REVIEW');
                        $isApproved = ($row['latest_review_status'] === 'APPROVED');
                    ?>
                        <tr class="<?= $needsRevision ? 'table-danger-subtle' : '' ?>">
                            <td>
                                <div class="d-flex flex-column">
                                    <div class="d-flex align-items-center gap-2 mb-1">
                                        <span class="badge bg-secondary-subtle text-secondary-emphasis" style="font-size: 0.7rem;">
                                            <?= e($row['task_category']) ?>
                                        </span>
                                        <?php if ($needsRevision): ?>
                                            <span class="badge bg-danger text-white" style="font-size: 0.68rem;">
                                                <i class="bi bi-exclamation-circle-fill me-1"></i>Correction Required
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <span class="fw-semibold text-dark">
                                        <?= e($row['task_title']) ?>
                                    </span>
                                    <small class="text-muted text-truncate d-inline-block" style="max-width: 380px;">
                                        <?= e($row['task_description'] ?? 'No additional description provided.') ?>
                                    </small>
                                </div>
                            </td>

                            <td>
                                <?= priority_badge($row['task_priority']) ?>
                            </td>

                            <td>
                                <div class="d-flex flex-column">
                                    <span class="small fw-semibold <?= $isOverdue ? 'text-danger' : 'text-dark' ?>">
                                        <?= format_datetime($row['due_date'], 'M d, Y h:i A') ?>
                                    </span>
                                    <small class="<?= $isOverdue ? 'text-danger fw-semibold' : 'text-secondary' ?>" style="font-size: 0.75rem;">
                                        <?= $isOverdue ? '<i class="bi bi-exclamation-triangle me-1"></i>Overdue' : time_ago($row['due_date']) ?>
                                    </small>
                                </div>
                            </td>

                            <td>
                                <div class="d-flex flex-column gap-1">
                                    <?php if ($hasSubmitted): ?>
                                        <div><?= review_status_badge($row['latest_review_status']) ?></div>
                                        <div><?= submission_type_badge($row['latest_submission_type']) ?></div>
                                    <?php else: ?>
                                        <span class="badge bg-light text-secondary border px-2 py-1">
                                            <i class="bi bi-dash-circle me-1"></i>Not Submitted
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </td>

                            <td>
                                <?php if ($hasSubmitted): ?>
                                    <span class="badge bg-dark-subtle text-dark border px-2 py-1">
                                        Attempt #<?= (int)$row['latest_attempt'] ?>
                                    </span>
                                <?php else: ?>
                                    <span class="text-muted small">&mdash;</span>
                                <?php endif; ?>
                            </td>

                            <td class="text-end">
                                <div class="d-inline-flex gap-1 justify-content-end">
                                    <?php if (!$hasSubmitted || $needsRevision): ?>
                                        <a href="<?= base_url('submissions/submit.php?assignment_id=' . $row['assignment_id']) ?>" 
                                           class="btn btn-sm <?= $needsRevision ? 'btn-danger' : 'btn-primary' ?> px-3 shadow-sm rounded-pill">
                                            <i class="bi <?= $needsRevision ? 'bi-arrow-clockwise' : 'bi-upload' ?> me-1"></i>
                                            <?= $needsRevision ? 'Submit Revision' : 'Submit Work' ?>
                                        </a>
                                    <?php endif; ?>

                                    <?php if ($hasSubmitted): ?>
                                        <a href="<?= base_url('submissions/history.php?assignment_id=' . $row['assignment_id']) ?>" 
                                           class="btn btn-sm btn-outline-secondary px-2 shadow-sm rounded-pill" 
                                           title="View History & Attachments">
                                            <i class="bi bi-clock-history me-1"></i>
                                            <?= ($isPendingReview || $isApproved) ? 'View Details' : 'History' ?>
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

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
