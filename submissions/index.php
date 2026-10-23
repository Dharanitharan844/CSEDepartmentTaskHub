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
    $sql .= " AND (t.title LIKE :q1 OR t.description LIKE :q2 OR t.category LIKE :q3)";
    $params[':q1'] = "%{$searchQuery}%";
    $params[':q2'] = "%{$searchQuery}%";
    $params[':q3'] = "%{$searchQuery}%";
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

<!-- Deliverables Section Header -->
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <h5 class="fw-bold mb-0 text-dark d-flex align-items-center gap-2">
        <i class="bi bi-list-task text-primary"></i>
        Assigned Deliverables
        <span class="badge bg-secondary-subtle text-secondary-emphasis rounded-pill" style="font-size: 0.75rem;">
            <?= count($assignments) ?>
        </span>
    </h5>
    <span class="badge bg-light text-secondary border">
        Logged in: <?= e(current_user()['full_name'] ?? 'Faculty') ?>
    </span>
</div>

<!-- Scoped Styles for Faculty Assigned Deliverables Grid -->
<style>
/* Base Badge */
.faculty-deliverables-grid .task-badge {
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
.faculty-deliverables-grid .task-badge-category { background-color: #475569 !important; color: #ffffff !important; border-color: #475569 !important; }
.faculty-deliverables-grid .task-badge.task-cat-curriculum, .faculty-deliverables-grid .task-cat-curriculum { background-color: #7c3aed !important; color: #ffffff !important; border-color: #7c3aed !important; }
.faculty-deliverables-grid .task-badge.task-cat-examination, .faculty-deliverables-grid .task-cat-examination { background-color: #2563eb !important; color: #ffffff !important; border-color: #2563eb !important; }
.faculty-deliverables-grid .task-badge.task-cat-accreditation, .faculty-deliverables-grid .task-cat-accreditation { background-color: #059669 !important; color: #ffffff !important; border-color: #059669 !important; }
.faculty-deliverables-grid .task-badge.task-cat-infrastructure, .faculty-deliverables-grid .task-cat-infrastructure { background-color: #0891b2 !important; color: #ffffff !important; border-color: #0891b2 !important; }
.faculty-deliverables-grid .task-badge.task-cat-student-affairs, .faculty-deliverables-grid .task-badge.task-cat-student_affairs, .faculty-deliverables-grid .task-cat-student-affairs { background-color: #e11d48 !important; color: #ffffff !important; border-color: #e11d48 !important; }
.faculty-deliverables-grid .task-badge.task-cat-admissions, .faculty-deliverables-grid .task-cat-admissions { background-color: #ea580c !important; color: #ffffff !important; border-color: #ea580c !important; }
.faculty-deliverables-grid .task-badge.task-cat-general, .faculty-deliverables-grid .task-cat-general { background-color: #475569 !important; color: #ffffff !important; border-color: #475569 !important; }

/* Priority Badges */
.faculty-deliverables-grid .task-badge-priority { background-color: #64748b !important; color: #ffffff !important; border-color: #64748b !important; }
.faculty-deliverables-grid .task-badge.task-pri-urgent, .faculty-deliverables-grid .task-pri-urgent { background-color: #dc2626 !important; color: #ffffff !important; border-color: #dc2626 !important; }
.faculty-deliverables-grid .task-badge.task-pri-high, .faculty-deliverables-grid .task-pri-high { background-color: #f97316 !important; color: #ffffff !important; border-color: #f97316 !important; }
.faculty-deliverables-grid .task-badge.task-pri-medium, .faculty-deliverables-grid .task-pri-medium { background-color: #facc15 !important; color: #0f172a !important; border-color: #facc15 !important; font-weight: 700 !important; }
.faculty-deliverables-grid .task-badge.task-pri-low, .faculty-deliverables-grid .task-pri-low { background-color: #64748b !important; color: #ffffff !important; border-color: #64748b !important; }

/* Status Badges */
.faculty-deliverables-grid .task-badge.task-status-not-submitted { background-color: #dc2626 !important; color: #ffffff !important; border-color: #dc2626 !important; }
.faculty-deliverables-grid .task-badge.task-status-pending-review { background-color: #d97706 !important; color: #ffffff !important; border-color: #d97706 !important; }
.faculty-deliverables-grid .task-badge.task-status-approved { background-color: #16a34a !important; color: #ffffff !important; border-color: #16a34a !important; }
.faculty-deliverables-grid .task-badge.task-status-completed { background-color: #16a34a !important; color: #ffffff !important; border-color: #16a34a !important; }
.faculty-deliverables-grid .task-badge.task-status-revision-required { background-color: #ea580c !important; color: #ffffff !important; border-color: #ea580c !important; }
.faculty-deliverables-grid .task-badge.task-status-partial { background-color: #d97706 !important; color: #ffffff !important; border-color: #d97706 !important; }
.faculty-deliverables-grid .task-badge.task-status-not-completed { background-color: #dc2626 !important; color: #ffffff !important; border-color: #dc2626 !important; }

/* Attempt Badge */
.faculty-deliverables-grid .task-badge.task-badge-attempt { background-color: #1a2e47 !important; color: #cbd5e1 !important; border-color: #30425a !important; font-weight: 500; }

/* Overdue Tag */
.faculty-deliverables-grid .task-overdue-tag {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 2px 7px;
    font-size: 0.7rem;
    font-weight: 700;
    line-height: 1.2;
    border-radius: 4px;
    background-color: rgba(220, 38, 38, 0.2);
    color: #f87171;
    border: 1px solid rgba(220, 38, 38, 0.4);
    margin-left: 6px;
    white-space: nowrap;
}

/* Card Sizing & Bottom Layout */
.faculty-deliverables-grid.department-task-grid .department-task-item { height: auto; min-height: 220px; }
.faculty-deliverables-grid .department-task-item-bottom {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    flex-wrap: wrap;
    padding-top: 10px;
    border-top: 1px solid #23374d;
}
.faculty-deliverables-grid .faculty-card-status-group {
    display: flex;
    align-items: center;
    gap: 6px;
    flex-wrap: wrap;
}
.faculty-deliverables-grid .faculty-card-actions {
    display: inline-flex;
    align-items: center;
    gap: 6px;
}
.faculty-deliverables-grid .faculty-card-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 5px;
    padding: 5px 12px;
    font-size: 0.76rem;
    font-weight: 600;
    line-height: 1.3;
    border-radius: 6px;
    text-decoration: none;
    transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
    white-space: nowrap;
    cursor: pointer;
}
.faculty-deliverables-grid .faculty-card-btn-primary { background-color: #2563eb; color: #ffffff; border: 1px solid #3b82f6; }
.faculty-deliverables-grid .faculty-card-btn-primary:hover { background-color: #1d4ed8; color: #ffffff; border-color: #60a5fa; }
.faculty-deliverables-grid .faculty-card-btn-revision { background-color: #ea580c; color: #ffffff; border: 1px solid #f97316; }
.faculty-deliverables-grid .faculty-card-btn-revision:hover { background-color: #c2410c; color: #ffffff; border-color: #fb923c; }
.faculty-deliverables-grid .faculty-card-btn-outline { background-color: #1a2e47; color: #cbd5e1; border: 1px solid #30425a; }
.faculty-deliverables-grid .faculty-card-btn-outline:hover { background-color: #243c5d; color: #ffffff; border-color: #476389; }
.faculty-deliverables-grid .faculty-card-btn-icon { padding: 5px 8px; }
</style>

<!-- Modern Faculty Deliverables Cards -->
<div class="department-task-grid faculty-deliverables-grid">
    <?php if (empty($assignments)): ?>
        <div class="department-task-empty">
            <i class="bi bi-folder-x fs-1"></i>
            <h5 class="mt-3">No Assigned Deliverables Found</h5>
            <p class="text-secondary mb-0">
                <?php if ($searchQuery !== '' || ($categoryFilter !== '' && $categoryFilter !== 'all') || ($statusFilter !== '' && $statusFilter !== 'all')): ?>
                    No tasks matched your active filter criteria. Try resetting filters.
                <?php else: ?>
                    You currently have no tasks allocated by the Head of Department.
                <?php endif; ?>
            </p>
        </div>
    <?php else: ?>
        <?php foreach ($assignments as $row): 
            $hasSubmitted    = !empty($row['latest_submission_id']);
            $reviewStatus    = strtoupper(trim((string)($row['latest_review_status'] ?? '')));
            $needsRevision   = ($reviewStatus === 'REVISION_REQUIRED');
            $isPendingReview = ($reviewStatus === 'PENDING_REVIEW');
            $isApproved      = ($reviewStatus === 'APPROVED');
            
            $isOverdue = (!empty($row['due_date']) && strtotime($row['due_date']) < time() && !$isApproved);

            $rawCategory = trim((string)($row['task_category'] ?? 'General'));
            $catSlug = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', $rawCategory));

            $priority = strtolower(trim((string)($row['task_priority'] ?? 'medium')));
            $priorityClass = in_array($priority, ['urgent', 'high', 'medium', 'low'], true) ? $priority : 'medium';

            $isCompleted = ($isApproved && strtoupper(trim((string)($row['latest_submission_type'] ?? ''))) === 'COMPLETED')
                        || strtolower(trim((string)($row['task_status'] ?? ''))) === 'completed'
                        || strtolower(trim((string)($row['assignment_status'] ?? ''))) === 'completed';

            $submissionType = strtoupper(trim((string)($row['latest_submission_type'] ?? '')));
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

                <!-- Middle Section: Task Title + Deadline + Overdue Indicator -->
                <div class="department-task-item-middle">
                    <h3 class="department-task-item-title">
                        <a href="<?= base_url('tasks/view.php?id=' . (int)$row['task_id']) ?>" title="<?= e($row['task_title']) ?>">
                            <?= e($row['task_title']) ?>
                        </a>
                    </h3>

                    <div class="department-task-item-deadline">
                        <i class="bi bi-calendar3"></i>
                        <span class="deadline-label">Deadline:</span>
                        <span class="deadline-date <?= $isOverdue ? 'text-danger fw-semibold' : '' ?>">
                            <?= !empty($row['due_date']) ? e(format_date($row['due_date'])) : 'No deadline' ?>
                        </span>
                        <?php if ($isOverdue): ?>
                            <span class="task-overdue-tag">
                                <i class="bi bi-exclamation-triangle-fill"></i> Overdue
                            </span>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Bottom Row: Submission/Review Status Badge + Attempt Number + Action Button -->
                <div class="department-task-item-bottom">
                    <div class="faculty-card-status-group">
                        <?php if (!$hasSubmitted): ?>
                            <span class="task-badge task-status-not-submitted">Not Submitted</span>
                        <?php else: ?>
                            <?php if ($isApproved): ?>
                                <span class="task-badge task-status-approved">Approved</span>
                                <?php if ($isCompleted): ?>
                                    <span class="task-badge task-status-completed">Completed</span>
                                <?php endif; ?>
                            <?php elseif ($isPendingReview): ?>
                                <span class="task-badge task-status-pending-review">Pending Review</span>
                                <?php if ($submissionType === 'PARTIAL'): ?>
                                    <span class="task-badge task-status-partial">Partial</span>
                                <?php elseif ($submissionType === 'NOT_COMPLETED'): ?>
                                    <span class="task-badge task-status-not-completed">Not Completed</span>
                                <?php endif; ?>
                            <?php elseif ($needsRevision): ?>
                                <span class="task-badge task-status-revision-required">Revision Required</span>
                            <?php else: ?>
                                <span class="task-badge task-status-pending-review"><?= e(ucwords(str_replace('_', ' ', strtolower($reviewStatus)))) ?></span>
                            <?php endif; ?>

                            <span class="task-badge task-badge-attempt">
                                Attempt #<?= (int)$row['latest_attempt'] ?>
                            </span>
                        <?php endif; ?>
                    </div>

                    <div class="faculty-card-actions">
                        <?php if (!$hasSubmitted): ?>
                            <a href="<?= base_url('submissions/submit.php?assignment_id=' . (int)$row['assignment_id']) ?>" 
                               class="faculty-card-btn faculty-card-btn-primary" 
                               title="Submit Work">
                                <i class="bi bi-upload"></i> Submit Work
                            </a>
                        <?php elseif ($needsRevision): ?>
                            <a href="<?= base_url('submissions/submit.php?assignment_id=' . (int)$row['assignment_id']) ?>" 
                               class="faculty-card-btn faculty-card-btn-revision" 
                               title="Submit Revision">
                                <i class="bi bi-arrow-clockwise"></i> Submit Revision
                            </a>
                            <a href="<?= base_url('submissions/history.php?assignment_id=' . (int)$row['assignment_id']) ?>" 
                               class="faculty-card-btn faculty-card-btn-outline faculty-card-btn-icon" 
                               title="View Review Feedback & History"
                               aria-label="View Review Feedback & History">
                                <i class="bi bi-clock-history"></i>
                            </a>
                        <?php else: ?>
                            <a href="<?= base_url('submissions/history.php?assignment_id=' . (int)$row['assignment_id']) ?>" 
                               class="faculty-card-btn faculty-card-btn-outline" 
                               title="View Details & History">
                                <i class="bi bi-eye"></i> View Details
                            </a>
                        <?php endif; ?>
                    </div>
                </div>

            </article>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
