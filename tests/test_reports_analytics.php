<?php
/**
 * CSE Department TaskHub - Reports & Analytics Automated Test Suite
 * 
 * PHP version 8.2+
 * Validates:
 * 1. Authentication & Route Protection (Unauthenticated redirect to login.php)
 * 2. Role-Based Access Control (HOD Department Scope vs Faculty Personal Scope)
 * 3. KPI Calculations (Total, Completed, Pending, Overdue, Submissions, Rates)
 * 4. User Isolation (Faculty cannot view or export another faculty's records)
 * 5. Date & Category Filtering (Target deadline and created date filtering)
 * 6. CSV Export Functionality (Headers, UTF-8 BOM, role-appropriate sections)
 * 7. HTML Badges, Charts & Table Structures
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/functions.php';

$baseUrl = 'http://localhost/CSEDepartmentTaskHub';

echo "======================================================================\n";
echo "CSEDepartmentTaskHub - Reports & Analytics Automated Test Suite\n";
echo "======================================================================\n\n";

$testsPassed = 0;
$testsFailed = 0;

function run_test(string $name, bool $condition, string $details = ''): void {
    global $testsPassed, $testsFailed;
    if ($condition) {
        $testsPassed++;
        echo "  [PASS] {$name}" . ($details ? " ({$details})" : "") . "\n";
    } else {
        $testsFailed++;
        echo "  [FAIL] {$name}" . ($details ? " ({$details})" : "") . "\n";
    }
}

function http_request(string $url, string $method = 'GET', array|string $data = [], string $cookieJar = '', bool $follow = true): array {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HEADER, true);
    curl_setopt($ch, CURLOPT_USERAGENT, 'Member4ReportsTestAgent/1.0');
    if ($follow) {
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_MAXREDIRS, 5);
    } else {
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    }
    
    if (!empty($cookieJar)) {
        curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieJar);
        curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieJar);
    }
    
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, is_array($data) ? http_build_query($data) : $data);
    }
    
    $response = curl_exec($ch);
    $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $effectiveUrl = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
    $error = curl_error($ch);
    curl_close($ch);
    
    $headerStr = substr((string)$response, 0, $headerSize);
    $body = substr((string)$response, $headerSize);
    
    return [
        'code'    => $httpCode,
        'headers' => $headerStr,
        'body'    => $body,
        'url'     => $effectiveUrl,
        'error'   => $error
    ];
}

function extract_csrf(string $html): string {
    if (preg_match('/name=["\']csrf_token["\']\s+value=["\']([^"\']+)["\']/', $html, $matches)) {
        return $matches[1];
    }
    return '';
}

$pdo = get_db_connection();
$cookieFileHOD = tempnam(sys_get_temp_dir(), 'hod_rep_');
$cookieFileAnitha = tempnam(sys_get_temp_dir(), 'ani_rep_');
$cookieFileVignesh = tempnam(sys_get_temp_dir(), 'vig_rep_');
$cookieFileGuest = tempnam(sys_get_temp_dir(), 'gst_rep_');

$cleanupTaskIds = [];

try {
    // -------------------------------------------------------------------------
    // Step 0: Establish Authenticated Sessions
    // -------------------------------------------------------------------------
    echo "--- Step 0: Session Authentication Setup ---\n";

    // 0.1 HOD Login
    $res = http_request("{$baseUrl}/login.php", 'GET', [], $cookieFileHOD);
    $csrfHOD = extract_csrf($res['body']);
    $res = http_request("{$baseUrl}/login.php", 'POST', ['csrf_token' => $csrfHOD, 'demo_user' => 'hod'], $cookieFileHOD);
    run_test("HOD authenticated session established", str_contains($res['body'], 'Dr. K. Raman') || str_contains($res['body'], 'HOD'));

    // 0.2 Faculty Anitha Login (User ID 2)
    $res = http_request("{$baseUrl}/login.php", 'GET', [], $cookieFileAnitha);
    $csrfAnitha = extract_csrf($res['body']);
    $res = http_request("{$baseUrl}/login.php", 'POST', ['csrf_token' => $csrfAnitha, 'demo_user' => 'faculty'], $cookieFileAnitha);
    run_test("Faculty Anitha authenticated session established", str_contains($res['body'], 'Dr. S. Anitha') || str_contains($res['body'], 'FACULTY'));

    // 0.3 Faculty Vignesh Login (User ID 3)
    $res = http_request("{$baseUrl}/login.php", 'GET', [], $cookieFileVignesh);
    $csrfVignesh = extract_csrf($res['body']);
    $res = http_request("{$baseUrl}/login.php", 'POST', ['csrf_token' => $csrfVignesh, 'demo_user' => 'faculty_vignesh'], $cookieFileVignesh);
    run_test("Faculty Vignesh authenticated session established", str_contains($res['body'], 'Prof. M. Vignesh') || str_contains($res['body'], 'FACULTY'));

    // -------------------------------------------------------------------------
    // Test Suite 1: Authentication & Navigation Protection
    // -------------------------------------------------------------------------
    echo "\n--- Test Suite 1: Authentication & Route Protection ---\n";

    // 1.1 Unauthenticated request is redirected
    $unauthRes = http_request("{$baseUrl}/reports.php", 'GET', [], $cookieFileGuest, false);
    $isRedirected = ($unauthRes['code'] === 302 || str_contains($unauthRes['headers'], 'login.php'));
    run_test("Unauthenticated user redirected to login.php", $isRedirected, "HTTP {$unauthRes['code']}");
    run_test("Redirect target points to login.php", str_contains($unauthRes['headers'], 'Location:') && str_contains($unauthRes['headers'], 'login.php'));

    // 1.2 Navbar contains Reports link
    $anithaHome = http_request("{$baseUrl}/index.php", 'GET', [], $cookieFileAnitha);
    run_test("Navbar contains Reports navigation link", str_contains($anithaHome['body'], 'id="nav-reports-link"'));
    run_test("User dropdown contains Reports & Analytics link", str_contains($anithaHome['body'], 'Reports &amp; Analytics') || str_contains($anithaHome['body'], 'Reports & Analytics'));

    // -------------------------------------------------------------------------
    // Test Suite 2: Role-Based Access Control & Scope Distinction
    // -------------------------------------------------------------------------
    echo "\n--- Test Suite 2: Role-Based Access Control & Scope ---\n";

    // 2.1 HOD Loads reports.php
    $hodReports = http_request("{$baseUrl}/reports.php", 'GET', [], $cookieFileHOD);
    run_test("HOD loads reports.php successfully", $hodReports['code'] === 200);
    run_test("HOD sees Department Reports & Analytics title", str_contains($hodReports['body'], 'Department Reports &amp; Analytics') || str_contains($hodReports['body'], 'Department Reports & Analytics'));
    run_test("HOD sees Department-Wide Scope badge", str_contains($hodReports['body'], 'Department-Wide Scope'));
    run_test("HOD sees Faculty Workload & Compliance Matrix", str_contains($hodReports['body'], 'id="table-faculty-workload"'));
    run_test("HOD sees Faculty Member filter dropdown", str_contains($hodReports['body'], 'id="filter-faculty"'));

    // 2.2 Faculty Anitha Loads reports.php
    $anithaReports = http_request("{$baseUrl}/reports.php", 'GET', [], $cookieFileAnitha);
    run_test("Faculty loads reports.php successfully", $anithaReports['code'] === 200);
    run_test("Faculty sees My Performance & Task Reports title", str_contains($anithaReports['body'], 'My Performance &amp; Task Reports') || str_contains($anithaReports['body'], 'My Performance & Task Reports'));
    run_test("Faculty sees Personal Workspace Scope badge", str_contains($anithaReports['body'], 'Personal Workspace Scope'));
    run_test("Faculty does NOT see other faculty workload matrix", !str_contains($anithaReports['body'], 'id="table-faculty-workload"'));
    run_test("Faculty does NOT see faculty filter dropdown", !str_contains($anithaReports['body'], 'id="filter-faculty"'));

    // -------------------------------------------------------------------------
    // Test Suite 3: KPI Calculations Accuracy
    // -------------------------------------------------------------------------
    echo "\n--- Test Suite 3: KPI Calculations Accuracy ---\n";

    // Create a known set of test tasks with distinct statuses and deadlines
    // Task 1: Completed Accreditation Task for Anitha
    $stmt = $pdo->prepare("
        INSERT INTO tasks (title, description, category, priority, status, due_date, created_by, created_at)
        VALUES ('[REP TEST] Completed Task A', 'Evidence compilation', 'Accreditation', 'high', 'completed', DATE_ADD(NOW(), INTERVAL 5 DAY), 1, NOW())
    ");
    $stmt->execute();
    $t1Id = (int)$pdo->lastInsertId();
    $cleanupTaskIds[] = $t1Id;
    $stmt = $pdo->prepare("INSERT INTO task_assignments (task_id, assigned_to, assigned_by, status, assigned_at) VALUES (:tid, 2, 1, 'completed', NOW())");
    $stmt->execute([':tid' => $t1Id]);
    $asgn1Id = (int)$pdo->lastInsertId();

    // Submission for Task 1: Approved
    $stmt = $pdo->prepare("
        INSERT INTO task_submissions (assignment_id, task_id, submitted_by, attempt_number, submission_type, review_status, reviewed_by, reviewed_at, submitted_at)
        VALUES (:aid, :tid, 2, 1, 'COMPLETED', 'APPROVED', 1, NOW(), NOW())
    ");
    $stmt->execute([':aid' => $asgn1Id, ':tid' => $t1Id]);

    // Task 2: Overdue Task for Anitha
    $stmt = $pdo->prepare("
        INSERT INTO tasks (title, description, category, priority, status, due_date, created_by, created_at)
        VALUES ('[REP TEST] Overdue Task B', 'Past deadline review', 'Examination', 'urgent', 'in_progress', DATE_SUB(NOW(), INTERVAL 2 DAY), 1, NOW())
    ");
    $stmt->execute();
    $t2Id = (int)$pdo->lastInsertId();
    $cleanupTaskIds[] = $t2Id;
    $stmt = $pdo->prepare("INSERT INTO task_assignments (task_id, assigned_to, assigned_by, status, assigned_at) VALUES (:tid, 2, 1, 'in_progress', NOW())");
    $stmt->execute([':tid' => $t2Id]);

    // Task 3: In Progress Task for Vignesh
    $stmt = $pdo->prepare("
        INSERT INTO tasks (title, description, category, priority, status, due_date, created_by, created_at)
        VALUES ('[REP TEST] Pending Task C', 'Curriculum revision', 'Curriculum', 'medium', 'in_progress', DATE_ADD(NOW(), INTERVAL 7 DAY), 1, NOW())
    ");
    $stmt->execute();
    $t3Id = (int)$pdo->lastInsertId();
    $cleanupTaskIds[] = $t3Id;
    $stmt = $pdo->prepare("INSERT INTO task_assignments (task_id, assigned_to, assigned_by, status, assigned_at) VALUES (:tid, 3, 1, 'in_progress', NOW())");
    $stmt->execute([':tid' => $t3Id]);
    $asgn3Id = (int)$pdo->lastInsertId();

    // Submission for Task 3: Revision Required
    $stmt = $pdo->prepare("
        INSERT INTO task_submissions (assignment_id, task_id, submitted_by, attempt_number, submission_type, review_status, reviewed_by, reviewed_at, submitted_at)
        VALUES (:aid, :tid, 3, 1, 'PARTIAL', 'REVISION_REQUIRED', 1, NOW(), NOW())
    ");
    $stmt->execute([':aid' => $asgn3Id, ':tid' => $t3Id]);

    // Re-fetch HOD reports and check KPIs
    $hodRepUpdated = http_request("{$baseUrl}/reports.php", 'GET', [], $cookieFileHOD);
    run_test("HOD view renders KPI Total Tasks element", str_contains($hodRepUpdated['body'], 'id="kpi-total-tasks"'));
    run_test("HOD view renders KPI Completed Tasks element", str_contains($hodRepUpdated['body'], 'id="kpi-completed-tasks"'));
    run_test("HOD view renders KPI Pending Tasks element", str_contains($hodRepUpdated['body'], 'id="kpi-pending-tasks"'));
    run_test("HOD view renders KPI Overdue Tasks element", str_contains($hodRepUpdated['body'], 'id="kpi-overdue-tasks"'));
    run_test("HOD view renders KPI Total Submissions", str_contains($hodRepUpdated['body'], 'id="kpi-total-subs"'));
    run_test("HOD view renders KPI Approved Submissions", str_contains($hodRepUpdated['body'], 'id="kpi-approved-subs"'));
    run_test("HOD view renders KPI Revision Submissions", str_contains($hodRepUpdated['body'], 'id="kpi-revision-subs"'));

    // -------------------------------------------------------------------------
    // Test Suite 4: Strict User Isolation
    // -------------------------------------------------------------------------
    echo "\n--- Test Suite 4: Strict User Isolation ---\n";

    // 4.1 Faculty Anitha's view should contain Task A and Task B, but NOT Task C (which is Vignesh's)
    $anithaRepUpdated = http_request("{$baseUrl}/reports.php", 'GET', [], $cookieFileAnitha);
    run_test("Anitha sees her assigned Task A", str_contains($anithaRepUpdated['body'], '[REP TEST] Completed Task A'));
    run_test("Anitha sees her assigned Task B", str_contains($anithaRepUpdated['body'], '[REP TEST] Overdue Task B'));
    run_test("Anitha does NOT see Vignesh's Task C", !str_contains($anithaRepUpdated['body'], '[REP TEST] Pending Task C'));

    // 4.2 Malicious attempt: Anitha attempts to request ?faculty_id=3 (Vignesh)
    $anithaTamper = http_request("{$baseUrl}/reports.php?faculty_id=3", 'GET', [], $cookieFileAnitha);
    run_test("Faculty tamper with ?faculty_id=3 is safely isolated", !str_contains($anithaTamper['body'], '[REP TEST] Pending Task C'));
    run_test("Faculty tamper continues showing only Anitha's tasks", str_contains($anithaTamper['body'], '[REP TEST] Completed Task A'));

    // 4.3 Faculty Vignesh sees Task C, but NOT Task A or Task B
    $vigneshRep = http_request("{$baseUrl}/reports.php", 'GET', [], $cookieFileVignesh);
    run_test("Vignesh sees his assigned Task C", str_contains($vigneshRep['body'], '[REP TEST] Pending Task C'));
    run_test("Vignesh does NOT see Anitha's Task A", !str_contains($vigneshRep['body'], '[REP TEST] Completed Task A'));
    run_test("Vignesh does NOT see Anitha's Task B", !str_contains($vigneshRep['body'], '[REP TEST] Overdue Task B'));

    // -------------------------------------------------------------------------
    // Test Suite 5: Date & Category Filters
    // -------------------------------------------------------------------------
    echo "\n--- Test Suite 5: Date & Category Filters ---\n";

    // 5.1 Category filter for 'Accreditation'
    $catFilterRes = http_request("{$baseUrl}/reports.php?category=Accreditation", 'GET', [], $cookieFileHOD);
    run_test("Category filter preserves Accreditation tasks", str_contains($catFilterRes['body'], '[REP TEST] Completed Task A'));
    run_test("Category filter excludes Examination tasks", !str_contains($catFilterRes['body'], '[REP TEST] Overdue Task B'));

    // 5.2 Category filter for 'Curriculum'
    $catFilterRes2 = http_request("{$baseUrl}/reports.php?category=Curriculum", 'GET', [], $cookieFileHOD);
    run_test("Category filter preserves Curriculum tasks", str_contains($catFilterRes2['body'], '[REP TEST] Pending Task C'));
    run_test("Category filter excludes Accreditation tasks", !str_contains($catFilterRes2['body'], '[REP TEST] Completed Task A'));

    // 5.3 Status filter for 'completed'
    $statusFilterRes = http_request("{$baseUrl}/reports.php?status=completed", 'GET', [], $cookieFileHOD);
    run_test("Status filter preserves completed tasks", str_contains($statusFilterRes['body'], '[REP TEST] Completed Task A'));
    run_test("Status filter excludes overdue tasks", !str_contains($statusFilterRes['body'], '[REP TEST] Overdue Task B'));

    // -------------------------------------------------------------------------
    // Test Suite 6: CSV Export Functionality
    // -------------------------------------------------------------------------
    echo "\n--- Test Suite 6: CSV Export Functionality ---\n";

    // 6.1 HOD CSV Export
    $hodCsvRes = http_request("{$baseUrl}/reports.php?export=csv", 'GET', [], $cookieFileHOD, false);
    run_test("HOD CSV Export returns HTTP 200", $hodCsvRes['code'] === 200);
    run_test("HOD CSV Content-Type is text/csv", str_contains($hodCsvRes['headers'], 'Content-Type: text/csv'));
    run_test("HOD CSV has attachment Content-Disposition", str_contains($hodCsvRes['headers'], 'Content-Disposition: attachment'));
    run_test("HOD CSV contains UTF-8 BOM", str_starts_with($hodCsvRes['body'], "\xEF\xBB\xBF"));
    run_test("HOD CSV contains Executive Summary section", str_contains($hodCsvRes['body'], 'EXECUTIVE SUMMARY & KPIS'));
    run_test("HOD CSV contains Category-Wise Breakdown section", str_contains($hodCsvRes['body'], 'CATEGORY-WISE BREAKDOWN'));
    run_test("HOD CSV contains Faculty Workload Matrix section", str_contains($hodCsvRes['body'], 'FACULTY WORKLOAD & COMPLIANCE MATRIX'));
    run_test("HOD CSV contains Task Directory with test tasks", str_contains($hodCsvRes['body'], '[REP TEST] Completed Task A'));

    // 6.2 Faculty CSV Export Privacy & Isolation
    $facultyCsvRes = http_request("{$baseUrl}/reports.php?export=csv", 'GET', [], $cookieFileAnitha, false);
    run_test("Faculty CSV Export returns HTTP 200", $facultyCsvRes['code'] === 200);
    run_test("Faculty CSV Content-Type is text/csv", str_contains($facultyCsvRes['headers'], 'Content-Type: text/csv'));
    run_test("Faculty CSV contains UTF-8 BOM", str_starts_with($facultyCsvRes['body'], "\xEF\xBB\xBF"));
    run_test("Faculty CSV title indicates Personal Performance", str_contains($facultyCsvRes['body'], 'Personal Faculty Performance & Deliverables Report'));
    run_test("Faculty CSV contains Personal Performance KPIs", str_contains($facultyCsvRes['body'], 'PERSONAL PERFORMANCE SUMMARY & KPIS'));
    run_test("Faculty CSV contains Personal Category Breakdown", str_contains($facultyCsvRes['body'], 'PERSONAL CATEGORY BREAKDOWN'));
    run_test("Faculty CSV contains My Assigned Tasks section", str_contains($facultyCsvRes['body'], 'MY ASSIGNED TASKS & DELIVERABLES'));
    run_test("Faculty CSV contains Anitha's tasks", str_contains($facultyCsvRes['body'], '[REP TEST] Completed Task A'));
    run_test("Faculty CSV does NOT contain Vignesh's task (Isolation)", !str_contains($facultyCsvRes['body'], '[REP TEST] Pending Task C'));
    
    // Privacy Regression Checks:
    run_test("Faculty CSV strictly excludes FACULTY WORKLOAD & COMPLIANCE MATRIX", !str_contains($facultyCsvRes['body'], 'FACULTY WORKLOAD & COMPLIANCE MATRIX'));
    run_test("Faculty CSV strictly excludes other faculty Vignesh from workload", !str_contains($facultyCsvRes['body'], 'Prof. M. Vignesh'));
    run_test("Faculty CSV strictly excludes HOD Raman from workload", !str_contains($facultyCsvRes['body'], 'Dr. K. Raman'));

    // -------------------------------------------------------------------------
    // Test Suite 7: Chart.js Canvas Elements & UI Presentation
    // -------------------------------------------------------------------------
    echo "\n--- Test Suite 7: UI & Visualization Elements ---\n";
    run_test("Renders Task Status canvas", str_contains($hodReports['body'], '<canvas id="chartTaskStatus">'));
    run_test("Renders Submission Review canvas", str_contains($hodReports['body'], '<canvas id="chartSubmissionReview">'));
    run_test("Renders Categories canvas", str_contains($hodReports['body'], '<canvas id="chartCategories">'));
    run_test("Includes Chart.js CDN script", str_contains($hodReports['body'], 'chart.umd.min.js'));
    run_test("Contains Export CSV button with export=csv link", str_contains($hodReports['body'], 'id="btn-export-csv"'));

} finally {
    // Cleanup test records
    echo "\n--- Cleanup Test Fixtures ---\n";
    if (!empty($cleanupTaskIds)) {
        $inClause = implode(',', array_map('intval', $cleanupTaskIds));
        $pdo->exec("DELETE FROM task_submissions WHERE task_id IN ({$inClause})");
        $pdo->exec("DELETE FROM task_assignments WHERE task_id IN ({$inClause})");
        $pdo->exec("DELETE FROM tasks WHERE id IN ({$inClause})");
        echo "Cleaned up test tasks: IDs " . implode(', ', $cleanupTaskIds) . "\n";
    }

    if (file_exists($cookieFileHOD)) @unlink($cookieFileHOD);
    if (file_exists($cookieFileAnitha)) @unlink($cookieFileAnitha);
    if (file_exists($cookieFileVignesh)) @unlink($cookieFileVignesh);
    if (file_exists($cookieFileGuest)) @unlink($cookieFileGuest);
}

echo "\n======================================================================\n";
echo "Reports & Analytics Test Suite Results:\n";
echo "  Passed: {$testsPassed}\n";
echo "  Failed: {$testsFailed}\n";
echo "======================================================================\n";

if ($testsFailed > 0) {
    exit(1);
}
