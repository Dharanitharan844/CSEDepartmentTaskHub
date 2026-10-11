<?php
/**
 * CSE Department TaskHub - Reports & Analytics Hub
 * 
 * PHP version 8.2+
 * Role-Based Access:
 * - HOD and Administrators: Department-wide metrics, category distributions,
 *   evaluations breakdown, faculty workload & compliance matrix, and full CSV export.
 * - Faculty Members: Strictly isolated personal metrics, assigned deliverables,
 *   reflection/submission review rates, and personal CSV export.
 */

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';

// Route Guard: Must be authenticated
require_login();

$userId = current_user_id();
$currentUser = current_user();

// Secure Database-Verified Role Resolution:
// Enforce role isolation from DB so session can never grant unintended HOD/Admin scope to faculty
$userDbRoles = db_fetch_all("
    SELECT r.name 
    FROM roles r 
    JOIN user_roles ur ON ur.role_id = r.id 
    WHERE ur.user_id = :uid
", [':uid' => $userId]);
$userRoleNames = array_map('strtoupper', array_column($userDbRoles, 'name'));
$isHodOrAdmin = in_array('HOD', $userRoleNames, true) || in_array('ADMIN', $userRoleNames, true);
$userRole = in_array('HOD', $userRoleNames, true) ? 'HOD' : (in_array('ADMIN', $userRoleNames, true) ? 'ADMIN' : 'FACULTY');
$activeNav = 'reports';
$pageTitle = $isHodOrAdmin ? 'Department Reports & Analytics' : 'My Performance & Task Reports';

// -----------------------------------------------------------------------------
// 1. Sanitization & Validation of Filters
// -----------------------------------------------------------------------------
$rawStartDate = sanitize_input($_GET['start_date'] ?? '');
$rawEndDate   = sanitize_input($_GET['end_date'] ?? '');
$category     = sanitize_input($_GET['category'] ?? '');
$statusFilter = sanitize_input($_GET['status'] ?? '');
$dateType     = sanitize_input($_GET['date_type'] ?? 'due_date');
if (!in_array($dateType, ['due_date', 'created_at'], true)) {
    $dateType = 'due_date';
}

// Strict Faculty isolation: Faculty members can NEVER change faculty_id to another user
if ($isHodOrAdmin) {
    $facultyFilterId = (int)($_GET['faculty_id'] ?? 0);
} else {
    $facultyFilterId = (int)$userId;
}

$startDateSql = null;
if ($rawStartDate !== '') {
    try {
        $startDateSql = (new DateTime($rawStartDate))->format('Y-m-d 00:00:00');
    } catch (Exception) {
        $rawStartDate = '';
    }
}

$endDateSql = null;
if ($rawEndDate !== '') {
    try {
        $endDateSql = (new DateTime($rawEndDate))->format('Y-m-d 23:59:59');
    } catch (Exception) {
        $rawEndDate = '';
    }
}

// -----------------------------------------------------------------------------
// 2. Fetch Master Faculty List for Dropdown (HOD / Admin Only)
// -----------------------------------------------------------------------------
$facultyOptions = [];
if ($isHodOrAdmin) {
    $facultyOptions = db_fetch_all("
        SELECT 
            u.id, 
            u.full_name, 
            u.email, 
            fp.employee_id, 
            fp.designation 
        FROM users u
        JOIN user_roles ur ON ur.user_id = u.id
        JOIN roles r ON ur.role_id = r.id AND r.name IN ('FACULTY', 'HOD')
        LEFT JOIN faculty_profiles fp ON fp.user_id = u.id
        WHERE u.status = 'active'
        ORDER BY u.full_name ASC
    ");
}

// Available Categories Master List
$categoriesMaster = [
    'Accreditation',
    'Examination',
    'Infrastructure',
    'Curriculum',
    'Student Affairs',
    'Admissions',
    'General'
];

// -----------------------------------------------------------------------------
// 3. Build Query Filters for Tasks & Assignments
// -----------------------------------------------------------------------------
$taskDateColumn = ($dateType === 'created_at') ? 't.created_at' : 't.due_date';

// -----------------------------------------------------------------------------
// 4. Compute Metrics (KPI Calculations)
// -----------------------------------------------------------------------------
if ($isHodOrAdmin && $facultyFilterId === 0) {
    // --- Scope A: Entire Department Overview (HOD / Admin, Unfiltered by Faculty) ---
    $kpiParams = [];
    $kpiWhere = " WHERE 1=1 ";

    if ($startDateSql !== null) {
        $kpiWhere .= " AND {$taskDateColumn} >= :start_date ";
        $kpiParams[':start_date'] = $startDateSql;
    }
    if ($endDateSql !== null) {
        $kpiWhere .= " AND {$taskDateColumn} <= :end_date ";
        $kpiParams[':end_date'] = $endDateSql;
    }
    if ($category !== '') {
        $kpiWhere .= " AND t.category = :category ";
        $kpiParams[':category'] = $category;
    }

    $kpiSql = "
        SELECT 
            COUNT(DISTINCT t.id) AS total_tasks,
            COUNT(DISTINCT CASE WHEN t.status = 'completed' THEN t.id END) AS completed_tasks,
            COUNT(DISTINCT CASE WHEN t.status IN ('assigned', 'in_progress', 'under_review') AND (t.due_date IS NULL OR t.due_date >= NOW()) THEN t.id END) AS pending_tasks,
            COUNT(DISTINCT CASE WHEN t.status NOT IN ('completed', 'cancelled') AND t.due_date IS NOT NULL AND t.due_date < NOW() THEN t.id END) AS overdue_tasks,
            COUNT(DISTINCT CASE WHEN t.status = 'cancelled' THEN t.id END) AS cancelled_tasks
        FROM tasks t
        {$kpiWhere}
    ";
    $taskKpis = db_fetch_one($kpiSql, $kpiParams) ?: [
        'total_tasks'     => 0,
        'completed_tasks' => 0,
        'pending_tasks'   => 0,
        'overdue_tasks'   => 0,
        'cancelled_tasks' => 0
    ];

    // Submission Metrics across department
    $subParams = [];
    $subWhere = " WHERE 1=1 ";
    if ($startDateSql !== null) {
        $subWhere .= " AND {$taskDateColumn} >= :start_date ";
        $subParams[':start_date'] = $startDateSql;
    }
    if ($endDateSql !== null) {
        $subWhere .= " AND {$taskDateColumn} <= :end_date ";
        $subParams[':end_date'] = $endDateSql;
    }
    if ($category !== '') {
        $subWhere .= " AND t.category = :category ";
        $subParams[':category'] = $category;
    }

    $subKpiSql = "
        SELECT 
            COUNT(ts.id) AS total_submissions,
            COUNT(CASE WHEN ts.review_status = 'APPROVED' THEN 1 END) AS approved_submissions,
            COUNT(CASE WHEN ts.review_status = 'REVISION_REQUIRED' THEN 1 END) AS revision_submissions,
            COUNT(CASE WHEN ts.review_status = 'PENDING_REVIEW' THEN 1 END) AS pending_review_submissions
        FROM task_submissions ts
        JOIN tasks t ON ts.task_id = t.id
        {$subWhere}
    ";
    $subKpis = db_fetch_one($subKpiSql, $subParams) ?: [
        'total_submissions'          => 0,
        'approved_submissions'        => 0,
        'revision_submissions'        => 0,
        'pending_review_submissions' => 0
    ];

} else {
    // --- Scope B: Individual Faculty Scope (or HOD filtering on a specific faculty member) ---
    $targetFacultyId = $facultyFilterId;
    $kpiParams = [':fid' => $targetFacultyId];
    $kpiWhere = " WHERE ta.assigned_to = :fid ";

    if ($startDateSql !== null) {
        $kpiWhere .= " AND {$taskDateColumn} >= :start_date ";
        $kpiParams[':start_date'] = $startDateSql;
    }
    if ($endDateSql !== null) {
        $kpiWhere .= " AND {$taskDateColumn} <= :end_date ";
        $kpiParams[':end_date'] = $endDateSql;
    }
    if ($category !== '') {
        $kpiWhere .= " AND t.category = :category ";
        $kpiParams[':category'] = $category;
    }

    $kpiSql = "
        SELECT 
            COUNT(DISTINCT ta.id) AS total_tasks,
            COUNT(DISTINCT CASE WHEN ta.status = 'completed' OR t.status = 'completed' THEN ta.id END) AS completed_tasks,
            COUNT(DISTINCT CASE WHEN (ta.status != 'completed' AND t.status != 'completed' AND t.status != 'cancelled') AND (t.due_date IS NULL OR t.due_date >= NOW()) THEN ta.id END) AS pending_tasks,
            COUNT(DISTINCT CASE WHEN (ta.status != 'completed' AND t.status != 'completed' AND t.status != 'cancelled') AND t.due_date IS NOT NULL AND t.due_date < NOW() THEN ta.id END) AS overdue_tasks,
            COUNT(DISTINCT CASE WHEN t.status = 'cancelled' THEN ta.id END) AS cancelled_tasks
        FROM task_assignments ta
        JOIN tasks t ON ta.task_id = t.id
        {$kpiWhere}
    ";
    $taskKpis = db_fetch_one($kpiSql, $kpiParams) ?: [
        'total_tasks'     => 0,
        'completed_tasks' => 0,
        'pending_tasks'   => 0,
        'overdue_tasks'   => 0,
        'cancelled_tasks' => 0
    ];

    // Submission Metrics for this faculty member
    $subParams = [':fid' => $targetFacultyId];
    $subWhere = " WHERE ts.submitted_by = :fid ";
    if ($startDateSql !== null) {
        $subWhere .= " AND {$taskDateColumn} >= :start_date ";
        $subParams[':start_date'] = $startDateSql;
    }
    if ($endDateSql !== null) {
        $subWhere .= " AND {$taskDateColumn} <= :end_date ";
        $subParams[':end_date'] = $endDateSql;
    }
    if ($category !== '') {
        $subWhere .= " AND t.category = :category ";
        $subParams[':category'] = $category;
    }

    $subKpiSql = "
        SELECT 
            COUNT(ts.id) AS total_submissions,
            COUNT(CASE WHEN ts.review_status = 'APPROVED' THEN 1 END) AS approved_submissions,
            COUNT(CASE WHEN ts.review_status = 'REVISION_REQUIRED' THEN 1 END) AS revision_submissions,
            COUNT(CASE WHEN ts.review_status = 'PENDING_REVIEW' THEN 1 END) AS pending_review_submissions
        FROM task_submissions ts
        JOIN tasks t ON ts.task_id = t.id
        {$subWhere}
    ";
    $subKpis = db_fetch_one($subKpiSql, $subParams) ?: [
        'total_submissions'          => 0,
        'approved_submissions'        => 0,
        'revision_submissions'        => 0,
        'pending_review_submissions' => 0
    ];
}

$totalTasks      = (int)$taskKpis['total_tasks'];
$completedTasks  = (int)$taskKpis['completed_tasks'];
$pendingTasks    = (int)$taskKpis['pending_tasks'];
$overdueTasks    = (int)$taskKpis['overdue_tasks'];
$cancelledTasks  = (int)$taskKpis['cancelled_tasks'];

$totalSubmissions = (int)$subKpis['total_submissions'];
$approvedSubs     = (int)$subKpis['approved_submissions'];
$revisionSubs     = (int)$subKpis['revision_submissions'];
$pendingReviewSubs = (int)$subKpis['pending_review_submissions'];

$completionRate = ($totalTasks > 0) ? round(($completedTasks / $totalTasks) * 100, 1) : 0.0;
$approvalRate   = ($totalSubmissions > 0) ? round(($approvedSubs / $totalSubmissions) * 100, 1) : 0.0;

// -----------------------------------------------------------------------------
// 5. Category-Wise Breakdown Query
// -----------------------------------------------------------------------------
$catParams = [];
$catWhere = " WHERE 1=1 ";
if ($isHodOrAdmin && $facultyFilterId === 0) {
    if ($startDateSql !== null) {
        $catWhere .= " AND {$taskDateColumn} >= :start_date ";
        $catParams[':start_date'] = $startDateSql;
    }
    if ($endDateSql !== null) {
        $catWhere .= " AND {$taskDateColumn} <= :end_date ";
        $catParams[':end_date'] = $endDateSql;
    }
    $catSql = "
        SELECT 
            t.category,
            COUNT(DISTINCT t.id) AS total_tasks,
            COUNT(DISTINCT CASE WHEN t.status = 'completed' THEN t.id END) AS completed_tasks,
            COUNT(DISTINCT CASE WHEN t.status NOT IN ('completed', 'cancelled') AND t.due_date IS NOT NULL AND t.due_date < NOW() THEN t.id END) AS overdue_tasks
        FROM tasks t
        {$catWhere}
        GROUP BY t.category
        ORDER BY total_tasks DESC
    ";
} else {
    $catParams[':fid'] = $facultyFilterId;
    $catWhere .= " AND ta.assigned_to = :fid ";
    if ($startDateSql !== null) {
        $catWhere .= " AND {$taskDateColumn} >= :start_date ";
        $catParams[':start_date'] = $startDateSql;
    }
    if ($endDateSql !== null) {
        $catWhere .= " AND {$taskDateColumn} <= :end_date ";
        $catParams[':end_date'] = $endDateSql;
    }
    $catSql = "
        SELECT 
            t.category,
            COUNT(DISTINCT ta.id) AS total_tasks,
            COUNT(DISTINCT CASE WHEN ta.status = 'completed' OR t.status = 'completed' THEN ta.id END) AS completed_tasks,
            COUNT(DISTINCT CASE WHEN (ta.status != 'completed' AND t.status != 'completed' AND t.status != 'cancelled') AND t.due_date IS NOT NULL AND t.due_date < NOW() THEN ta.id END) AS overdue_tasks
        FROM task_assignments ta
        JOIN tasks t ON ta.task_id = t.id
        {$catWhere}
        GROUP BY t.category
        ORDER BY total_tasks DESC
    ";
}
$categoryBreakdown = db_fetch_all($catSql, $catParams);

// -----------------------------------------------------------------------------
// 6. Faculty Workload & Compliance Matrix (HOD / Admin Department-Wide Scope Only)
// -----------------------------------------------------------------------------
$facultyWorkloadMatrix = [];
if ($isHodOrAdmin && $facultyFilterId === 0) {
    $workloadParams = [];
    $workloadTaskJoin = "";
    $workloadWhere = "";

    if ($startDateSql !== null) {
        $workloadWhere .= " AND {$taskDateColumn} >= :start_date ";
        $workloadParams[':start_date'] = $startDateSql;
    }
    if ($endDateSql !== null) {
        $workloadWhere .= " AND {$taskDateColumn} <= :end_date ";
        $workloadParams[':end_date'] = $endDateSql;
    }
    if ($category !== '') {
        $workloadWhere .= " AND t.category = :category ";
        $workloadParams[':category'] = $category;
    }

    // Query each active faculty member with their assignments and deliverables in scope
    $workloadSql = "
        SELECT 
            u.id AS user_id,
            u.full_name,
            u.email,
            COALESCE(fp.employee_id, '—') AS employee_id,
            COALESCE(fp.designation, 'Faculty Member') AS designation,
            COUNT(DISTINCT ta.id) AS assigned_count,
            COUNT(DISTINCT CASE WHEN ta.status = 'completed' OR t.status = 'completed' THEN ta.id END) AS completed_count,
            COUNT(DISTINCT CASE WHEN (ta.status != 'completed' AND t.status != 'completed' AND t.status != 'cancelled') AND (t.due_date IS NULL OR t.due_date >= NOW()) THEN ta.id END) AS pending_count,
            COUNT(DISTINCT CASE WHEN (ta.status != 'completed' AND t.status != 'completed' AND t.status != 'cancelled') AND t.due_date IS NOT NULL AND t.due_date < NOW() THEN ta.id END) AS overdue_count,
            COUNT(DISTINCT ts.id) AS submissions_count,
            COUNT(DISTINCT CASE WHEN ts.review_status = 'APPROVED' THEN ts.id END) AS approved_count,
            COUNT(DISTINCT CASE WHEN ts.review_status = 'REVISION_REQUIRED' THEN ts.id END) AS revision_count
        FROM users u
        JOIN user_roles ur ON ur.user_id = u.id
        JOIN roles r ON ur.role_id = r.id AND r.name IN ('FACULTY', 'HOD')
        LEFT JOIN faculty_profiles fp ON fp.user_id = u.id
        LEFT JOIN task_assignments ta ON ta.assigned_to = u.id
        LEFT JOIN tasks t ON ta.task_id = t.id {$workloadWhere}
        LEFT JOIN task_submissions ts ON ts.assignment_id = ta.id
        WHERE u.status = 'active'
        GROUP BY u.id, u.full_name, u.email, fp.employee_id, fp.designation
        ORDER BY assigned_count DESC, u.full_name ASC
    ";
    $facultyWorkloadMatrix = db_fetch_all($workloadSql, $workloadParams);
}

// -----------------------------------------------------------------------------
// 7. Detailed Tasks / Deliverables Directory Query
// -----------------------------------------------------------------------------
$detailsParams = [];
$detailsWhere = " WHERE 1=1 ";

if ($isHodOrAdmin && $facultyFilterId === 0) {
    // All department tasks
    if ($startDateSql !== null) {
        $detailsWhere .= " AND {$taskDateColumn} >= :start_date ";
        $detailsParams[':start_date'] = $startDateSql;
    }
    if ($endDateSql !== null) {
        $detailsWhere .= " AND {$taskDateColumn} <= :end_date ";
        $detailsParams[':end_date'] = $endDateSql;
    }
    if ($category !== '') {
        $detailsWhere .= " AND t.category = :category ";
        $detailsParams[':category'] = $category;
    }
    if ($statusFilter !== '') {
        if ($statusFilter === 'completed') {
            $detailsWhere .= " AND t.status = 'completed' ";
        } elseif ($statusFilter === 'pending') {
            $detailsWhere .= " AND t.status IN ('assigned', 'in_progress', 'under_review') AND (t.due_date IS NULL OR t.due_date >= NOW()) ";
        } elseif ($statusFilter === 'overdue') {
            $detailsWhere .= " AND t.status NOT IN ('completed', 'cancelled') AND t.due_date IS NOT NULL AND t.due_date < NOW() ";
        }
    }

    $detailsSql = "
        SELECT 
            t.id AS task_id,
            t.title AS task_title,
            t.category,
            t.priority,
            t.status AS task_status,
            t.due_date,
            t.created_at,
            COUNT(DISTINCT ta.id) AS assigned_faculty_count,
            GROUP_CONCAT(DISTINCT u_fac.full_name SEPARATOR ', ') AS assigned_faculty_names,
            COUNT(DISTINCT ts.id) AS submission_count,
            SUM(CASE WHEN ts.review_status = 'APPROVED' THEN 1 ELSE 0 END) AS approved_count,
            SUM(CASE WHEN ts.review_status = 'REVISION_REQUIRED' THEN 1 ELSE 0 END) AS revision_count
        FROM tasks t
        LEFT JOIN task_assignments ta ON ta.task_id = t.id
        LEFT JOIN users u_fac ON ta.assigned_to = u_fac.id
        LEFT JOIN task_submissions ts ON ts.task_id = t.id
        {$detailsWhere}
        GROUP BY t.id
        ORDER BY t.created_at DESC
        LIMIT 100
    ";
} else {
    // Individual Faculty Scope
    $detailsParams[':fid'] = $facultyFilterId;
    $detailsWhere .= " AND ta.assigned_to = :fid ";

    if ($startDateSql !== null) {
        $detailsWhere .= " AND {$taskDateColumn} >= :start_date ";
        $detailsParams[':start_date'] = $startDateSql;
    }
    if ($endDateSql !== null) {
        $detailsWhere .= " AND {$taskDateColumn} <= :end_date ";
        $detailsParams[':end_date'] = $endDateSql;
    }
    if ($category !== '') {
        $detailsWhere .= " AND t.category = :category ";
        $detailsParams[':category'] = $category;
    }
    if ($statusFilter !== '') {
        if ($statusFilter === 'completed') {
            $detailsWhere .= " AND (ta.status = 'completed' OR t.status = 'completed') ";
        } elseif ($statusFilter === 'pending') {
            $detailsWhere .= " AND (ta.status != 'completed' AND t.status != 'completed') AND (t.due_date IS NULL OR t.due_date >= NOW()) ";
        } elseif ($statusFilter === 'overdue') {
            $detailsWhere .= " AND (ta.status != 'completed' AND t.status != 'completed') AND t.due_date IS NOT NULL AND t.due_date < NOW() ";
        }
    }

    $detailsSql = "
        SELECT 
            t.id AS task_id,
            ta.id AS assignment_id,
            t.title AS task_title,
            t.category,
            t.priority,
            t.status AS task_status,
            ta.status AS assignment_status,
            t.due_date,
            t.created_at,
            u_creator.full_name AS assigned_by_name,
            latest_sub.id AS latest_sub_id,
            latest_sub.attempt_number AS latest_attempt,
            latest_sub.submission_type,
            latest_sub.review_status,
            latest_sub.reviewed_at,
            latest_sub.review_feedback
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
        {$detailsWhere}
        ORDER BY t.due_date ASC, t.created_at DESC
        LIMIT 100
    ";
}
$tasksDetails = db_fetch_all($detailsSql, $detailsParams);

// -----------------------------------------------------------------------------
// 8. CSV Export Handler
// -----------------------------------------------------------------------------
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    while (ob_get_level()) {
        ob_end_clean();
    }

    // Set scope-specific filename
    $filenameScope = ($isHodOrAdmin && $facultyFilterId === 0) ? 'department' : 'faculty_' . $facultyFilterId;
    $filename = "cse_taskhub_report_{$filenameScope}_" . date('Ymd_His') . ".csv";

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $fp = fopen('php://output', 'w');
    if ($fp === false) {
        exit('Error initializing CSV stream.');
    }

    // Write UTF-8 BOM so Microsoft Excel handles characters seamlessly
    fprintf($fp, chr(0xEF) . chr(0xBB) . chr(0xBF));

    // Meta Header (Role and Scope Aware)
    if ($isHodOrAdmin && $facultyFilterId === 0) {
        fputcsv($fp, ['CSE Department TaskHub - Department Analytics & Performance Report']);
        fputcsv($fp, ['Generated On', date('Y-m-d H:i:s')]);
        fputcsv($fp, ['Generated By', ($currentUser['full_name'] ?? 'User') . ' (' . $userRole . ')']);
        fputcsv($fp, ['Report Scope', 'Department-Wide']);
    } else {
        fputcsv($fp, ['CSE Department TaskHub - Personal Faculty Performance & Deliverables Report']);
        fputcsv($fp, ['Generated On', date('Y-m-d H:i:s')]);
        fputcsv($fp, ['Generated By', ($currentUser['full_name'] ?? 'User') . ' (' . $userRole . ')']);
        fputcsv($fp, ['Report Scope', 'Personal Faculty Workspace (ID: ' . $userId . ')']);
    }
    fputcsv($fp, ['Date Filter Mode', ($dateType === 'created_at') ? 'Created Date' : 'Deadline (Due Date)']);
    fputcsv($fp, ['Date Range', ($rawStartDate ?: 'All Time') . ' to ' . ($rawEndDate ?: 'All Time')]);
    fputcsv($fp, ['Category Filter', $category ?: 'All Categories']);
    fputcsv($fp, ['Status Filter', $statusFilter ?: 'All Statuses']);
    fputcsv($fp, []);

    // Section 1: KPI Summary
    $summaryTitle = ($isHodOrAdmin && $facultyFilterId === 0) ? '=== EXECUTIVE SUMMARY & KPIS ===' : '=== PERSONAL PERFORMANCE SUMMARY & KPIS ===';
    fputcsv($fp, [$summaryTitle]);
    fputcsv($fp, ['Metric', 'Count / Value']);
    fputcsv($fp, ['Total Tasks', $totalTasks]);
    fputcsv($fp, ['Completed Tasks', $completedTasks]);
    fputcsv($fp, ['Pending / In-Progress Tasks', $pendingTasks]);
    fputcsv($fp, ['Overdue Tasks', $overdueTasks]);
    fputcsv($fp, ['Cancelled Tasks', $cancelledTasks]);
    fputcsv($fp, ['Task Completion Rate (%)', $completionRate . '%']);
    fputcsv($fp, ['Total Deliverables Submitted', $totalSubmissions]);
    fputcsv($fp, ['Approved Deliverables', $approvedSubs]);
    fputcsv($fp, ['Revisions Requested', $revisionSubs]);
    fputcsv($fp, ['Deliverables Pending Review', $pendingReviewSubs]);
    fputcsv($fp, ['Deliverable Approval Rate (%)', $approvalRate . '%']);
    fputcsv($fp, []);

    // Section 2: Category Breakdown
    $catBreakdownTitle = ($isHodOrAdmin && $facultyFilterId === 0) ? '=== CATEGORY-WISE BREAKDOWN ===' : '=== PERSONAL CATEGORY BREAKDOWN ===';
    fputcsv($fp, [$catBreakdownTitle]);
    fputcsv($fp, ['Category', 'Total Tasks', 'Completed Tasks', 'Overdue Tasks', 'Completion Rate (%)']);
    foreach ($categoryBreakdown as $catRow) {
        $cTotal = (int)$catRow['total_tasks'];
        $cComp  = (int)$catRow['completed_tasks'];
        $cRate  = ($cTotal > 0) ? round(($cComp / $cTotal) * 100, 1) : 0.0;
        fputcsv($fp, [
            $catRow['category'],
            $cTotal,
            $cComp,
            $catRow['overdue_tasks'],
            $cRate . '%'
        ]);
    }
    fputcsv($fp, []);

    // Section 3: Faculty Workload Matrix (STRICTLY HOD / Admin Department-Wide Scope Only)
    // Absolute Privacy Guard: Never output departmental workload data for faculty members
    if ($isHodOrAdmin && $facultyFilterId === 0 && !empty($facultyWorkloadMatrix)) {
        fputcsv($fp, ['=== FACULTY WORKLOAD & COMPLIANCE MATRIX ===']);
        fputcsv($fp, [
            'Faculty Name',
            'Employee ID',
            'Designation',
            'Assigned Tasks',
            'Completed',
            'Pending',
            'Overdue',
            'Submissions',
            'Approved',
            'Revisions Req.',
            'Compliance Rate (%)'
        ]);
        foreach ($facultyWorkloadMatrix as $fRow) {
            $fAssigned = (int)$fRow['assigned_count'];
            $fComp     = (int)$fRow['completed_count'];
            $fRate     = ($fAssigned > 0) ? round(($fComp / $fAssigned) * 100, 1) : 0.0;
            fputcsv($fp, [
                $fRow['full_name'],
                $fRow['employee_id'],
                $fRow['designation'],
                $fAssigned,
                $fComp,
                $fRow['pending_count'],
                $fRow['overdue_count'],
                $fRow['submissions_count'],
                $fRow['approved_count'],
                $fRow['revision_count'],
                $fRate . '%'
            ]);
        }
        fputcsv($fp, []);
    }

    // Section 4: Detailed Task Deliverables List
    if ($isHodOrAdmin && $facultyFilterId === 0) {
        fputcsv($fp, ['=== DEPARTMENT TASK & DELIVERABLE DIRECTORY ===']);
        fputcsv($fp, [
            'Task ID',
            'Task Title',
            'Category',
            'Priority',
            'Task Status',
            'Due Date',
            'Assigned Faculty',
            'Total Submissions',
            'Approved Submissions',
            'Revision Requests'
        ]);
        foreach ($tasksDetails as $tRow) {
            fputcsv($fp, [
                $tRow['task_id'],
                $tRow['task_title'],
                $tRow['category'],
                strtoupper($tRow['priority']),
                $tRow['task_status'],
                $tRow['due_date'] ? date('Y-m-d H:i', strtotime($tRow['due_date'])) : 'No Deadline',
                $tRow['assigned_faculty_names'] ?: 'None',
                $tRow['submission_count'],
                $tRow['approved_count'],
                $tRow['revision_count']
            ]);
        }
    } else {
        fputcsv($fp, ['=== MY ASSIGNED TASKS & DELIVERABLES ===']);
        fputcsv($fp, [
            'Task ID',
            'Assignment ID',
            'Task Title',
            'Category',
            'Priority',
            'Due Date',
            'Assignment Status',
            'Latest Attempt',
            'Submission Type',
            'Review Status',
            'Reviewed At',
            'HOD Feedback'
        ]);
        foreach ($tasksDetails as $tRow) {
            fputcsv($fp, [
                $tRow['task_id'],
                $tRow['assignment_id'],
                $tRow['task_title'],
                $tRow['category'],
                strtoupper($tRow['priority']),
                $tRow['due_date'] ? date('Y-m-d H:i', strtotime($tRow['due_date'])) : 'No Deadline',
                $tRow['assignment_status'],
                $tRow['latest_attempt'] ? '#' . $tRow['latest_attempt'] : 'Not Submitted',
                $tRow['submission_type'] ?: '—',
                $tRow['review_status'] ?: 'Awaiting Submission',
                $tRow['reviewed_at'] ? date('Y-m-d H:i', strtotime($tRow['reviewed_at'])) : '—',
                $tRow['review_feedback'] ?: '—'
            ]);
        }
    }

    fclose($fp);
    exit;
}

// -----------------------------------------------------------------------------
// 9. Render View
// -----------------------------------------------------------------------------
require_once __DIR__ . '/includes/header.php';
?>

<div class="container-fluid px-0">
    <!-- Header Title & Scope Banner -->
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
        <div>
            <div class="d-flex align-items-center gap-2 mb-1">
                <h1 class="h3 fw-bold mb-0"><?= e($pageTitle) ?></h1>
                <?php if ($isHodOrAdmin && $facultyFilterId === 0): ?>
                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2 py-1">
                        <i class="bi bi-diagram-3-fill me-1"></i> Department-Wide Scope
                    </span>
                <?php elseif ($isHodOrAdmin): ?>
                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2 py-1">
                        <i class="bi bi-person-badge-fill me-1"></i> Faculty Filtered View
                    </span>
                <?php else: ?>
                    <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle px-2 py-1">
                        <i class="bi bi-shield-check me-1"></i> Personal Workspace Scope
                    </span>
                <?php endif; ?>
            </div>
            <p class="text-secondary small mb-0">
                <?= $isHodOrAdmin 
                    ? 'Real-time department audit, accreditation progress metrics, faculty compliance rates, and evaluation analytics.' 
                    : 'Personal task performance indicators, deliverable turnaround rates, and HOD review outcome metrics.' ?>
            </p>
        </div>

        <!-- Export CSV & Action Buttons -->
        <div class="d-flex align-items-center gap-2">
            <?php 
                $exportQuery = $_GET;
                $exportQuery['export'] = 'csv';
                $exportUrl = 'reports.php?' . http_build_query($exportQuery);
            ?>
            <a href="<?= e($exportUrl) ?>" class="btn btn-success btn-sm shadow-sm d-flex align-items-center gap-2" id="btn-export-csv">
                <i class="bi bi-file-earmark-spreadsheet"></i>
                <span>Export CSV Report</span>
            </a>
            <a href="<?= base_url('reports.php') ?>" class="btn btn-outline-secondary btn-sm shadow-sm" title="Clear all active filters">
                <i class="bi bi-arrow-counterclockwise me-1"></i> Reset Filters
            </a>
        </div>
    </div>

    <?= render_flash_messages() ?>

    <!-- Filter Toolbar -->
    <div class="card shadow-sm border-0 mb-4 bg-body">
        <div class="card-body p-3">
            <form action="<?= base_url('reports.php') ?>" method="GET" class="row g-2 align-items-end">
                <div class="col-md-3 col-lg-2">
                    <label for="filter-date-type" class="form-label small fw-semibold text-secondary mb-1">Filter By</label>
                    <select name="date_type" id="filter-date-type" class="form-select form-select-sm">
                        <option value="due_date" <?= ($dateType === 'due_date') ? 'selected' : '' ?>>Target Deadline</option>
                        <option value="created_at" <?= ($dateType === 'created_at') ? 'selected' : '' ?>>Created Date</option>
                    </select>
                </div>

                <div class="col-md-3 col-lg-2">
                    <label for="filter-start-date" class="form-label small fw-semibold text-secondary mb-1">From Date</label>
                    <input type="date" name="start_date" id="filter-start-date" class="form-control form-select-sm" value="<?= e($rawStartDate) ?>">
                </div>

                <div class="col-md-3 col-lg-2">
                    <label for="filter-end-date" class="form-label small fw-semibold text-secondary mb-1">To Date</label>
                    <input type="date" name="end_date" id="filter-end-date" class="form-control form-select-sm" value="<?= e($rawEndDate) ?>">
                </div>

                <div class="col-md-3 col-lg-2">
                    <label for="filter-category" class="form-label small fw-semibold text-secondary mb-1">Category</label>
                    <select name="category" id="filter-category" class="form-select form-select-sm">
                        <option value="">All Categories</option>
                        <?php foreach ($categoriesMaster as $cat): ?>
                            <option value="<?= e($cat) ?>" <?= ($category === $cat) ? 'selected' : '' ?>><?= e($cat) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-3 col-lg-2">
                    <label for="filter-status" class="form-label small fw-semibold text-secondary mb-1">Task Status</label>
                    <select name="status" id="filter-status" class="form-select form-select-sm">
                        <option value="">All Statuses</option>
                        <option value="completed" <?= ($statusFilter === 'completed') ? 'selected' : '' ?>>Completed</option>
                        <option value="pending" <?= ($statusFilter === 'pending') ? 'selected' : '' ?>>Pending / In Progress</option>
                        <option value="overdue" <?= ($statusFilter === 'overdue') ? 'selected' : '' ?>>Overdue</option>
                    </select>
                </div>

                <?php if ($isHodOrAdmin): ?>
                <div class="col-md-6 col-lg-2">
                    <label for="filter-faculty" class="form-label small fw-semibold text-secondary mb-1">Faculty Member</label>
                    <select name="faculty_id" id="filter-faculty" class="form-select form-select-sm">
                        <option value="0">All Faculty (Dept. Wide)</option>
                        <?php foreach ($facultyOptions as $fac): ?>
                            <option value="<?= (int)$fac['id'] ?>" <?= ($facultyFilterId === (int)$fac['id']) ? 'selected' : '' ?>>
                                <?= e($fac['full_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>

                <div class="col-auto">
                    <button type="submit" class="btn btn-primary btn-sm px-3 shadow-sm" id="btn-apply-filters">
                        <i class="bi bi-funnel-fill me-1"></i> Filter
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Section 1: Executive KPI Metrics Cards -->
    <div class="row g-3 mb-4">
        <!-- Total Tasks -->
        <div class="col-sm-6 col-xl-3">
            <div class="card h-100 border-0 shadow-sm rounded-3 border-start border-primary border-4">
                <div class="card-body">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="text-muted small text-uppercase fw-bold"><?= $isHodOrAdmin && $facultyFilterId === 0 ? 'Department Tasks' : 'Assigned Tasks' ?></span>
                        <div class="rounded-circle bg-primary-subtle p-2 text-primary d-inline-flex">
                            <i class="bi bi-journal-text fs-5"></i>
                        </div>
                    </div>
                    <div class="d-flex align-items-baseline gap-2">
                        <h2 class="h3 fw-bold mb-0 text-dark" id="kpi-total-tasks"><?= $totalTasks ?></h2>
                        <span class="text-secondary small">Total Mandates</span>
                    </div>
                    <div class="mt-2 text-muted small">
                        <span class="badge bg-secondary-subtle text-secondary"><?= $cancelledTasks ?> Cancelled</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Completed Tasks -->
        <div class="col-sm-6 col-xl-3">
            <div class="card h-100 border-0 shadow-sm rounded-3 border-start border-success border-4">
                <div class="card-body">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="text-muted small text-uppercase fw-bold">Completed Tasks</span>
                        <div class="rounded-circle bg-success-subtle p-2 text-success d-inline-flex">
                            <i class="bi bi-check-circle-fill fs-5"></i>
                        </div>
                    </div>
                    <div class="d-flex align-items-baseline gap-2">
                        <h2 class="h3 fw-bold mb-0 text-success" id="kpi-completed-tasks"><?= $completedTasks ?></h2>
                        <span class="badge bg-success-subtle text-success-emphasis fw-bold" id="kpi-completion-rate"><?= $completionRate ?>% Rate</span>
                    </div>
                    <div class="progress mt-2" style="height: 6px;">
                        <div class="progress-bar bg-success" role="progressbar" style="width: <?= min(100, $completionRate) ?>%;" aria-valuenow="<?= $completionRate ?>" aria-valuemin="0" aria-valuemax="100"></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Pending / In-Progress Tasks -->
        <div class="col-sm-6 col-xl-3">
            <div class="card h-100 border-0 shadow-sm rounded-3 border-start border-warning border-4">
                <div class="card-body">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="text-muted small text-uppercase fw-bold">Pending / In Progress</span>
                        <div class="rounded-circle bg-warning-subtle p-2 text-warning d-inline-flex">
                            <i class="bi bi-hourglass-split fs-5"></i>
                        </div>
                    </div>
                    <div class="d-flex align-items-baseline gap-2">
                        <h2 class="h3 fw-bold mb-0 text-warning-emphasis" id="kpi-pending-tasks"><?= $pendingTasks ?></h2>
                        <span class="text-secondary small">Active Execution</span>
                    </div>
                    <div class="mt-2 text-muted small">
                        <span>Awaiting delivery or review</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Overdue Tasks -->
        <div class="col-sm-6 col-xl-3">
            <div class="card h-100 border-0 shadow-sm rounded-3 border-start border-danger border-4">
                <div class="card-body">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="text-muted small text-uppercase fw-bold">Overdue Tasks</span>
                        <div class="rounded-circle bg-danger-subtle p-2 text-danger d-inline-flex">
                            <i class="bi bi-exclamation-triangle-fill fs-5"></i>
                        </div>
                    </div>
                    <div class="d-flex align-items-baseline gap-2">
                        <h2 class="h3 fw-bold mb-0 text-danger" id="kpi-overdue-tasks"><?= $overdueTasks ?></h2>
                        <span class="text-danger small fw-semibold"><?= ($overdueTasks > 0) ? 'Requires Attention' : 'On Track' ?></span>
                    </div>
                    <div class="mt-2 text-muted small">
                        <span>Past scheduled deadline</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Section 2: Deliverable Review Outcomes Cards -->
    <div class="card shadow-sm border-0 mb-4 bg-body">
        <div class="card-header bg-transparent border-0 pt-3 pb-0">
            <div class="d-flex align-items-center justify-content-between">
                <h5 class="h6 fw-bold mb-0">
                    <i class="bi bi-clipboard2-check text-primary me-2"></i>Deliverable Submissions & Evaluation Analytics
                </h5>
                <span class="badge bg-primary-subtle text-primary">Approval Rate: <?= $approvalRate ?>%</span>
            </div>
        </div>
        <div class="card-body">
            <div class="row g-3 text-center">
                <div class="col-6 col-md-3 border-end">
                    <span class="text-muted small text-uppercase fw-bold d-block mb-1">Total Submissions</span>
                    <h3 class="fw-bold mb-0" id="kpi-total-subs"><?= $totalSubmissions ?></h3>
                    <small class="text-secondary">Uploaded Deliverables</small>
                </div>
                <div class="col-6 col-md-3 border-end">
                    <span class="text-success small text-uppercase fw-bold d-block mb-1">Approved</span>
                    <h3 class="fw-bold text-success mb-0" id="kpi-approved-subs"><?= $approvedSubs ?></h3>
                    <small class="text-muted">Accepted by HOD</small>
                </div>
                <div class="col-6 col-md-3 border-end">
                    <span class="text-danger small text-uppercase fw-bold d-block mb-1">Revisions Requested</span>
                    <h3 class="fw-bold text-danger mb-0" id="kpi-revision-subs"><?= $revisionSubs ?></h3>
                    <small class="text-muted">Corrections Needed</small>
                </div>
                <div class="col-6 col-md-3">
                    <span class="text-warning small text-uppercase fw-bold d-block mb-1">Pending Review</span>
                    <h3 class="fw-bold text-warning-emphasis mb-0" id="kpi-pending-subs"><?= $pendingReviewSubs ?></h3>
                    <small class="text-muted">Awaiting Evaluation</small>
                </div>
            </div>
        </div>
    </div>

    <!-- Section 3: Interactive Visual Charts -->
    <div class="row g-3 mb-4">
        <!-- Chart 1: Task Status Distribution -->
        <div class="col-md-6 col-lg-4">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-header bg-transparent border-0 pt-3">
                    <h6 class="fw-bold mb-0">
                        <i class="bi bi-pie-chart-fill text-primary me-2"></i>Task Lifecycle Status
                    </h6>
                </div>
                <div class="card-body d-flex flex-column align-items-center justify-content-center">
                    <div style="position: relative; height: 220px; width: 100%;">
                        <canvas id="chartTaskStatus"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <!-- Chart 2: Submission Review Outcomes -->
        <div class="col-md-6 col-lg-4">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-header bg-transparent border-0 pt-3">
                    <h6 class="fw-bold mb-0">
                        <i class="bi bi-bar-chart-line-fill text-success me-2"></i>Review Evaluations
                    </h6>
                </div>
                <div class="card-body d-flex flex-column align-items-center justify-content-center">
                    <div style="position: relative; height: 220px; width: 100%;">
                        <canvas id="chartSubmissionReview"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <!-- Chart 3: Category Breakdown -->
        <div class="col-md-12 col-lg-4">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-header bg-transparent border-0 pt-3">
                    <h6 class="fw-bold mb-0">
                        <i class="bi bi-diagram-2-fill text-info me-2"></i>Category Distribution
                    </h6>
                </div>
                <div class="card-body d-flex flex-column align-items-center justify-content-center">
                    <div style="position: relative; height: 220px; width: 100%;">
                        <canvas id="chartCategories"></canvas>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Section 4: Faculty Workload & Compliance Matrix (HOD / Admin Only) -->
    <?php if ($isHodOrAdmin && !empty($facultyWorkloadMatrix)): ?>
    <div class="card shadow-sm border-0 mb-4">
        <div class="card-header bg-transparent border-0 pt-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div>
                <h5 class="h6 fw-bold mb-0">
                    <i class="bi bi-people-fill text-primary me-2"></i>Faculty Workload & Compliance Matrix
                </h5>
                <small class="text-muted">Accreditation committee deliverables and task completion rates per faculty member.</small>
            </div>
            <span class="badge bg-secondary-subtle text-secondary"><?= count($facultyWorkloadMatrix) ?> Faculty Members</span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" id="table-faculty-workload">
                    <thead class="table-light small text-uppercase text-secondary">
                        <tr>
                            <th class="ps-3">Faculty Member</th>
                            <th>Emp ID</th>
                            <th>Designation</th>
                            <th class="text-center">Assigned</th>
                            <th class="text-center">Completed</th>
                            <th class="text-center">Pending</th>
                            <th class="text-center">Overdue</th>
                            <th class="text-center">Submissions</th>
                            <th class="text-center">Approved</th>
                            <th class="text-center">Revision</th>
                            <th class="text-center" style="min-width: 140px;">Compliance Rate</th>
                            <th class="pe-3 text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($facultyWorkloadMatrix as $fRow): 
                            $fAssigned = (int)$fRow['assigned_count'];
                            $fComp     = (int)$fRow['completed_count'];
                            $fPending  = (int)$fRow['pending_count'];
                            $fOverdue  = (int)$fRow['overdue_count'];
                            $fRate     = ($fAssigned > 0) ? round(($fComp / $fAssigned) * 100, 1) : 0.0;
                        ?>
                        <tr>
                            <td class="ps-3 fw-semibold">
                                <div class="d-flex align-items-center gap-2">
                                    <div class="rounded-circle bg-primary-subtle text-primary d-flex align-items-center justify-content-center" style="width: 32px; height: 32px; font-size: 0.8rem; font-weight: 700;">
                                        <?= e(strtoupper(substr($fRow['full_name'], 0, 1))) ?>
                                    </div>
                                    <div>
                                        <div><?= e($fRow['full_name']) ?></div>
                                        <small class="text-muted d-block" style="font-size: 0.75rem;"><?= e($fRow['email']) ?></small>
                                    </div>
                                </div>
                            </td>
                            <td class="font-monospace small"><?= e($fRow['employee_id']) ?></td>
                            <td class="small"><?= e($fRow['designation']) ?></td>
                            <td class="text-center fw-bold"><?= $fAssigned ?></td>
                            <td class="text-center text-success fw-bold"><?= $fComp ?></td>
                            <td class="text-center text-warning-emphasis fw-bold"><?= $fPending ?></td>
                            <td class="text-center text-danger fw-bold"><?= $fOverdue ?></td>
                            <td class="text-center"><?= (int)$fRow['submissions_count'] ?></td>
                            <td class="text-center text-success"><?= (int)$fRow['approved_count'] ?></td>
                            <td class="text-center text-danger"><?= (int)$fRow['revision_count'] ?></td>
                            <td class="text-center">
                                <div class="d-flex align-items-center gap-2 justify-content-center">
                                    <div class="progress flex-grow-1" style="height: 6px; max-width: 80px;">
                                        <div class="progress-bar <?= $fRate >= 75 ? 'bg-success' : ($fRate >= 40 ? 'bg-warning' : 'bg-danger') ?>" role="progressbar" style="width: <?= min(100, $fRate) ?>%;"></div>
                                    </div>
                                    <span class="small fw-semibold"><?= $fRate ?>%</span>
                                </div>
                            </td>
                            <td class="pe-3 text-end">
                                <a href="<?= base_url('reports.php?faculty_id=' . (int)$fRow['user_id']) ?>" class="btn btn-outline-primary btn-sm py-0 px-2" title="Filter report by this faculty member">
                                    <i class="bi bi-funnel"></i> View
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Section 5: Tasks & Deliverables Detailed Directory Table -->
    <div class="card shadow-sm border-0 mb-4">
        <div class="card-header bg-transparent border-0 pt-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div>
                <h5 class="h6 fw-bold mb-0">
                    <i class="bi bi-list-task text-primary me-2"></i>
                    <?= ($isHodOrAdmin && $facultyFilterId === 0) ? 'Department Tasks Audit Trail' : 'My Deliverables & Assigned Tasks Directory' ?>
                </h5>
                <small class="text-muted">Showing up to 100 recent matching task records.</small>
            </div>
            <span class="badge bg-light text-dark border"><?= count($tasksDetails) ?> Records</span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" id="table-tasks-details">
                    <thead class="table-light small text-uppercase text-secondary">
                        <tr>
                            <th class="ps-3">Task Title</th>
                            <th>Category</th>
                            <th>Priority</th>
                            <th>Deadline</th>
                            <?php if ($isHodOrAdmin && $facultyFilterId === 0): ?>
                                <th>Assigned Faculty</th>
                                <th>Status</th>
                                <th class="text-center">Submissions</th>
                            <?php else: ?>
                                <th>Assignment Status</th>
                                <th>Submission Status</th>
                                <th>Review Outcome</th>
                            <?php endif; ?>
                            <th class="pe-3 text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($tasksDetails)): ?>
                            <tr>
                                <td colspan="8" class="text-center py-4 text-muted">
                                    <i class="bi bi-inbox fs-3 d-block mb-1"></i>
                                    No task records matched the active filter criteria.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($tasksDetails as $row): ?>
                                <tr>
                                    <td class="ps-3 fw-semibold">
                                        <a href="<?= base_url('tasks/view.php?id=' . (int)$row['task_id']) ?>" class="text-decoration-none text-dark hover-primary">
                                            <?= e($row['task_title']) ?>
                                        </a>
                                    </td>
                                    <td><span class="badge bg-light text-secondary border"><?= e($row['category']) ?></span></td>
                                    <td><?= priority_badge($row['priority']) ?></td>
                                    <td class="small">
                                        <?php if (!empty($row['due_date'])): ?>
                                            <?= format_datetime($row['due_date']) ?>
                                            <?php if (strtotime($row['due_date']) < time() && ($row['task_status'] ?? '') !== 'completed'): ?>
                                                <span class="badge bg-danger-subtle text-danger ms-1">Overdue</span>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>

                                    <?php if ($isHodOrAdmin && $facultyFilterId === 0): ?>
                                        <td class="small text-truncate" style="max-width: 200px;" title="<?= e($row['assigned_faculty_names'] ?? '') ?>">
                                            <?= e($row['assigned_faculty_names'] ?: 'Unassigned') ?>
                                        </td>
                                        <td><?= status_badge($row['task_status']) ?></td>
                                        <td class="text-center">
                                            <span class="badge bg-primary-subtle text-primary"><?= (int)$row['submission_count'] ?></span>
                                            <?php if ((int)$row['approved_count'] > 0): ?>
                                                <span class="badge bg-success-subtle text-success ms-1"><?= (int)$row['approved_count'] ?> Appr</span>
                                            <?php endif; ?>
                                        </td>
                                    <?php else: ?>
                                        <td><?= status_badge($row['assignment_status']) ?></td>
                                        <td>
                                            <?php if (!empty($row['latest_attempt'])): ?>
                                                <span class="badge bg-info-subtle text-info-emphasis">
                                                    Attempt #<?= (int)$row['latest_attempt'] ?> (<?= e($row['submission_type']) ?>)
                                                </span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary-subtle text-secondary">Awaiting Submission</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if (!empty($row['review_status'])): ?>
                                                <?= review_status_badge($row['review_status']) ?>
                                            <?php else: ?>
                                                <span class="text-muted small">—</span>
                                            <?php endif; ?>
                                        </td>
                                    <?php endif; ?>

                                    <td class="pe-3 text-end">
                                        <a href="<?= base_url('tasks/view.php?id=' . (int)$row['task_id']) ?>" class="btn btn-outline-secondary btn-sm py-0 px-2" title="View Task Specifications">
                                            <i class="bi bi-eye"></i> View
                                        </a>
                                        <?php if (!$isHodOrAdmin && !empty($row['assignment_id'])): ?>
                                            <a href="<?= base_url('submissions/submit.php?assignment_id=' . (int)$row['assignment_id']) ?>" class="btn btn-primary btn-sm py-0 px-2 ms-1" title="Submit or Update Deliverable">
                                                <i class="bi bi-upload"></i> Deliver
                                            </a>
                                        <?php endif; ?>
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

<!-- Chart.js 4.4 CDN -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    // 1. Task Lifecycle Status Doughnut Chart
    const statusCtx = document.getElementById('chartTaskStatus');
    if (statusCtx) {
        new Chart(statusCtx, {
            type: 'doughnut',
            data: {
                labels: ['Completed', 'Pending / In Progress', 'Overdue', 'Cancelled'],
                datasets: [{
                    data: [
                        <?= $completedTasks ?>,
                        <?= $pendingTasks ?>,
                        <?= $overdueTasks ?>,
                        <?= $cancelledTasks ?>
                    ],
                    backgroundColor: ['#10b981', '#3b82f6', '#ef4444', '#64748b'],
                    borderWidth: 2,
                    borderColor: '#ffffff'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom', labels: { boxWidth: 12, font: { size: 11 } } }
                },
                cutout: '65%'
            }
        });
    }

    // 2. Review Evaluations Bar Chart
    const reviewCtx = document.getElementById('chartSubmissionReview');
    if (reviewCtx) {
        new Chart(reviewCtx, {
            type: 'bar',
            data: {
                labels: ['Approved', 'Revisions', 'Pending'],
                datasets: [{
                    label: 'Submissions',
                    data: [
                        <?= $approvedSubs ?>,
                        <?= $revisionSubs ?>,
                        <?= $pendingReviewSubs ?>
                    ],
                    backgroundColor: ['#10b981', '#ef4444', '#f59e0b'],
                    borderRadius: 6
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false }
                },
                scales: {
                    y: { beginAtZero: true, ticks: { precision: 0 } }
                }
            }
        });
    }

    // 3. Category Breakdown Bar Chart
    const catCtx = document.getElementById('chartCategories');
    if (catCtx) {
        <?php
            $catLabels = [];
            $catTotals = [];
            $catComps  = [];
            foreach ($categoryBreakdown as $cItem) {
                $catLabels[] = $cItem['category'];
                $catTotals[] = (int)$cItem['total_tasks'];
                $catComps[]  = (int)$cItem['completed_tasks'];
            }
        ?>
        new Chart(catCtx, {
            type: 'bar',
            data: {
                labels: <?= json_encode($catLabels) ?>,
                datasets: [
                    {
                        label: 'Total Tasks',
                        data: <?= json_encode($catTotals) ?>,
                        backgroundColor: '#60a5fa',
                        borderRadius: 4
                    },
                    {
                        label: 'Completed',
                        data: <?= json_encode($catComps) ?>,
                        backgroundColor: '#34d399',
                        borderRadius: 4
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom', labels: { boxWidth: 12, font: { size: 11 } } }
                },
                scales: {
                    x: { ticks: { font: { size: 10 } } },
                    y: { beginAtZero: true, ticks: { precision: 0 } }
                }
            }
        });
    }
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
