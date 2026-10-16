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
        COUNT(ta.id) AS assigned_count,
        GROUP_CONCAT(u_fac.full_name SEPARATOR ', ') AS assigned_faculty_names,
        MAX(CASE WHEN ta.assigned_to = :uid THEN ta.id ELSE NULL END) AS current_user_assignment_id
    FROM tasks t
    JOIN users u_creator ON t.created_by = u_creator.id
    LEFT JOIN task_assignments ta ON ta.task_id = t.id
    LEFT JOIN users u_fac ON ta.assigned_to = u_fac.id
    WHERE 1=1
";

$params = [':uid' => $userId];

// HOD/Admin retain the cancelled-task record; faculty only see active tasks.
if (!is_hod() && !is_admin()) {
    $sql .= " AND t.status <> 'cancelled'";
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

$sql .= " GROUP BY t.id ORDER BY t.created_at DESC";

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
<div class="card shadow-sm border-0 mb-4">
    <div class="card-body p-3">
        <form action="<?= base_url('tasks/index.php') ?>" method="GET" class="row g-2 align-items-center">
            <div class="col-md-6 col-lg-3">
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-white border-end-0"><i class="bi bi-search text-muted"></i></span>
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
                    <a href="<?= base_url('tasks/index.php') ?>" class="btn btn-sm btn-light border"><i class="bi bi-x"></i></a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<!-- Tasks Table -->
<div class="card shadow-sm border-0">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light text-uppercase small" style="font-size: 0.72rem; letter-spacing: 0.05em;">
                    <tr>
                        <th style="width: 40px;" class="text-center">#</th>
                        <th>Task Title &amp; Details</th>
                        <th style="width: 140px;">Category</th>
                        <th style="width: 100px;">Priority</th>
                        <th style="width: 150px;">Target Deadline</th>
                        <th style="width: 180px;">Assigned Faculty</th>
                        <th style="width: 120px;">Status</th>
                        <th style="width: 140px;" class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($tasks)): ?>
                        <tr>
                            <td colspan="8" class="text-center py-5 text-muted">
                                <i class="bi bi-folder-x fs-2 d-block mb-2"></i>
                                No department tasks found matching your criteria.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php 
                        $isHodOrAdmin = is_hod() || is_admin();
                        foreach ($tasks as $idx => $t): 
                            $canViewTask = $isHodOrAdmin || !empty($t['current_user_assignment_id']);
                        ?>
                        <tr>
                            <td class="text-center text-muted small"><?= $idx + 1 ?></td>
                            <td>
                                <?php if ($canViewTask): ?>
                                    <a href="<?= base_url('tasks/view.php?id=' . $t['task_id']) ?>" class="fw-bold text-dark text-decoration-none">
                                        <?= e($t['title']) ?>
                                    </a>
                                <?php else: ?>
                                    <div class="fw-bold text-dark"><?= e($t['title']) ?></div>
                                <?php endif; ?>
                                <?php if (!empty($t['description'])): ?>
                                    <div class="text-muted small text-truncate" style="max-width: 380px;">
                                        <?= e($t['description']) ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge bg-light text-dark border small"><?= e($t['category']) ?></span>
                            </td>
                            <td><?= priority_badge($t['priority']) ?></td>
                            <td class="small">
                                <div class="fw-semibold text-dark"><?= e(format_date($t['due_date'])) ?></div>
                                <span class="text-muted" style="font-size: 0.75rem;"><?= e(time_ago($t['due_date'])) ?></span>
                            </td>
                            <td class="small">
                                <?php if ((int)$t['assigned_count'] === 0): ?>
                                    <span class="text-muted fst-italic">None</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary-subtle text-secondary-emphasis" title="<?= e($t['assigned_faculty_names'] ?? '') ?>">
                                        <i class="bi bi-people-fill me-1"></i><?= $t['assigned_count'] ?> assigned
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td><?= status_badge($t['status']) ?></td>
                            <td class="text-end">
                                <div class="d-flex align-items-center justify-content-end gap-1">
                                    <?php if ($canViewTask): ?>
                                        <a href="<?= base_url('tasks/view.php?id=' . $t['task_id']) ?>" class="btn btn-sm btn-outline-secondary py-1 px-2" style="font-size: 0.78rem;" title="View Task Details">
                                            <i class="bi bi-eye"></i>
                                        </a>
                                    <?php endif; ?>
                                    <?php if ($isHodOrAdmin): ?>
                                        <a href="<?= base_url('tasks/edit.php?id=' . $t['task_id']) ?>" class="btn btn-sm btn-outline-primary py-1 px-2" style="font-size: 0.78rem;" title="Edit Task">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                    <?php endif; ?>
                                    <?php if (!empty($t['current_user_assignment_id']) && $t['status'] !== 'cancelled'): ?>
                                        <a href="<?= base_url('submissions/submit.php?assignment_id=' . $t['current_user_assignment_id']) ?>" class="btn btn-sm btn-primary py-1 px-2" style="font-size: 0.78rem;" title="Submit Work">
                                            <i class="bi bi-file-earmark-arrow-up"></i>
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

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
