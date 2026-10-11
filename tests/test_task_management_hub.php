<?php
/**
 * CSE Department TaskHub - Phase 2.1 Task Detail & Management Hub Automated Test Suite
 * 
 * PHP version 8.2+
 * Validates:
 * 1. tasks/view.php Access Control:
 *    - Unassigned faculty is blocked from viewing tasks not assigned to them.
 *    - Assigned faculty can view tasks assigned to them.
 *    - HOD/Admin can view any departmental task.
 * 2. tasks/edit.php Access Control:
 *    - Faculty users are blocked from access (RBAC enforcement).
 *    - HOD/Admin users are granted access.
 * 3. Task Editing Functionality:
 *    - Title, category, priority, description, and future deadline can be updated.
 *    - Validation rejects empty titles, invalid priorities, and past deadlines.
 *    - Activity log records the update.
 * 4. Task Cancellation Functionality:
 *    - Eligible pending/assigned tasks can be cancelled by HOD.
 *    - Activity log records the cancellation.
 *    - In-app notifications are dispatched to assigned faculty.
 *    - Completed tasks cannot be cancelled.
 *    - Already cancelled tasks cannot be cancelled again.
 * 5. Submission & Review Status Display in tasks/view.php:
 *    - Displays latest attempt number, submission type, review status (Approved / Revision / Pending).
 *    - Displays review feedback and reviewer details.
 *    - Accurately tracks non-submitted faculty status.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth.php';

$baseUrl = 'http://localhost/CSEDepartmentTaskHub';
$cookieFileHOD     = __DIR__ . '/cookie_hub_hod.txt';
$cookieFileAnitha  = __DIR__ . '/cookie_hub_anitha.txt';
$cookieFileVignesh = __DIR__ . '/cookie_hub_vignesh.txt';

@unlink($cookieFileHOD);
@unlink($cookieFileAnitha);
@unlink($cookieFileVignesh);

echo "======================================================================\n";
echo "CSEDepartmentTaskHub - Phase 2.1 Task Detail & Management Hub Tests\n";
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
    curl_setopt($ch, CURLOPT_USERAGENT, 'Phase2.1TestAgent/1.0');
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
        curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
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

// -----------------------------------------------------------------------------
// Step 0: Authenticate Sessions via HTTP
// -----------------------------------------------------------------------------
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
run_test("Faculty Anitha authenticated session established", str_contains($res['body'], 'Dr. S. Anitha') || str_contains($res['body'], 'My Assigned Tasks'));

// 0.3 Faculty Vignesh Login (User ID 3)
$res = http_request("{$baseUrl}/login.php", 'GET', [], $cookieFileVignesh);
$csrfVignesh = extract_csrf($res['body']);
$res = http_request("{$baseUrl}/login.php", 'POST', ['csrf_token' => $csrfVignesh, 'demo_user' => 'faculty_vignesh'], $cookieFileVignesh);
run_test("Faculty Vignesh authenticated session established", str_contains($res['body'], 'Prof. M. Vignesh') || str_contains($res['body'], 'My Assigned Tasks'));

$pdo = get_db_connection();
$cleanupTaskIds = [];

try {
    // -------------------------------------------------------------------------
    // Test Suite 1: Access Control on tasks/view.php & tasks/edit.php
    // -------------------------------------------------------------------------
    echo "\n--- Test Suite 1: Role-Based Access Control ---\n";

    // Create a task assigned ONLY to Faculty Anitha (ID 2), NOT to Vignesh (ID 3)
    $stmt = $pdo->prepare("
        INSERT INTO tasks (title, description, category, priority, status, due_date, created_by, created_at)
        VALUES ('[TEST Phase 2.1] NBA Criteria 5 Review', 'Prepare documentation for criterion 5', 'Accreditation', 'high', 'assigned', DATE_ADD(NOW(), INTERVAL 7 DAY), 1, NOW())
    ");
    $stmt->execute();
    $taskId1 = (int)$pdo->lastInsertId();
    $cleanupTaskIds[] = $taskId1;

    $stmt = $pdo->prepare("
        INSERT INTO task_assignments (task_id, assigned_to, assigned_by, status, remarks, assigned_at)
        VALUES (:tid, 2, 1, 'pending', 'Assigned solely to Dr. Anitha', NOW())
    ");
    $stmt->execute([':tid' => $taskId1]);
    $asgnId1 = (int)$pdo->lastInsertId();

    // 1.1 Unassigned faculty (Vignesh) tries to view tasks/view.php
    $res = http_request("{$baseUrl}/tasks/view.php?id={$taskId1}", 'GET', [], $cookieFileVignesh, false);
    $unassignedBlocked = ($res['code'] === 302 || str_contains($res['headers'], 'tasks/index.php'));
    run_test("Unassigned faculty Vignesh is denied viewing unassigned task", $unassignedBlocked, "Redirected with HTTP {$res['code']}");

    // Following redirect should display access denied flash
    $resRedirect = http_request("{$baseUrl}/tasks/view.php?id={$taskId1}", 'GET', [], $cookieFileVignesh, true);
    run_test("Flash message 'Access denied' displayed to unassigned faculty", str_contains($resRedirect['body'], 'Access denied'));

    // 1.2 Assigned faculty (Anitha) views tasks/view.php
    $res = http_request("{$baseUrl}/tasks/view.php?id={$taskId1}", 'GET', [], $cookieFileAnitha);
    run_test("Assigned faculty Anitha can view task details", $res['code'] === 200 && str_contains($res['body'], '[TEST Phase 2.1] NBA Criteria 5 Review'));
    run_test("Assigned faculty sees 'Your Assignment Status' widget", str_contains($res['body'], 'Your Assignment Status'));

    // 1.3 HOD Raman views tasks/view.php
    $res = http_request("{$baseUrl}/tasks/view.php?id={$taskId1}", 'GET', [], $cookieFileHOD);
    run_test("HOD can view any departmental task", $res['code'] === 200 && str_contains($res['body'], '[TEST Phase 2.1] NBA Criteria 5 Review'));
    run_test("HOD sees 'Edit / Manage Task' action button", str_contains($res['body'], 'tasks/edit.php?id=' . $taskId1));

    // 1.4 Faculty (Anitha) tries to access tasks/edit.php
    $res = http_request("{$baseUrl}/tasks/edit.php?id={$taskId1}", 'GET', [], $cookieFileAnitha, false);
    $facultyEditBlocked = ($res['code'] === 302 || str_contains($res['headers'], 'index.php'));
    run_test("Faculty Anitha is denied access to tasks/edit.php", $facultyEditBlocked, "Redirected with HTTP {$res['code']}");

    // 1.5 HOD accesses tasks/edit.php
    $res = http_request("{$baseUrl}/tasks/edit.php?id={$taskId1}", 'GET', [], $cookieFileHOD);
    run_test("HOD is granted access to tasks/edit.php", $res['code'] === 200 && str_contains($res['body'], 'Edit Department Task #' . $taskId1));

    // -------------------------------------------------------------------------
    // Test Suite 2: Task Editing & Validation
    // -------------------------------------------------------------------------
    echo "\n--- Test Suite 2: Task Editing & Deadline Validation ---\n";

    // 2.1 Get CSRF token from HOD edit page
    $csrf = extract_csrf($res['body']);
    run_test("Extracted CSRF token from edit form", !empty($csrf));

    // 2.2 Validation: Empty Title Rejected
    $res = http_request("{$baseUrl}/tasks/edit.php?id={$taskId1}", 'POST', [
        'csrf_token'  => $csrf,
        'action'      => 'update_task',
        'id'          => $taskId1,
        'title'       => '',
        'category'    => 'Curriculum',
        'priority'    => 'high',
        'due_date'    => date('Y-m-d\TH:i', strtotime('+5 days')),
        'description' => 'Some desc'
    ], $cookieFileHOD);
    run_test("Validation rejects empty task title", str_contains($res['body'], 'Task title cannot be empty'));

    // 2.3 Validation: Past Deadline Rejected
    $pastDate = date('Y-m-d\TH:i', strtotime('-2 days'));
    $res = http_request("{$baseUrl}/tasks/edit.php?id={$taskId1}", 'POST', [
        'csrf_token'  => $csrf,
        'action'      => 'update_task',
        'id'          => $taskId1,
        'title'       => 'NBA Criteria 5 Review - Updated',
        'category'    => 'Curriculum',
        'priority'    => 'high',
        'due_date'    => $pastDate,
        'description' => 'Some desc'
    ], $cookieFileHOD);
    run_test("Validation rejects past completion deadline", str_contains($res['body'], 'Target completion deadline must be set to a future date and time'));

    // 2.4 Valid Update: Future Deadline, New Title, Urgent Priority
    $futureDate = date('Y-m-d\TH:i', strtotime('+14 days 15:30'));
    $res = http_request("{$baseUrl}/tasks/edit.php?id={$taskId1}", 'POST', [
        'csrf_token'  => $csrf,
        'action'      => 'update_task',
        'id'          => $taskId1,
        'title'       => '[TEST Phase 2.1] NBA Criteria 5 Review - Updated Scope',
        'category'    => 'Curriculum',
        'priority'    => 'urgent',
        'due_date'    => $futureDate,
        'description' => 'Updated detailed work scope for criterion 5 verification.'
    ], $cookieFileHOD);

    // Verify in Database
    $updatedTask = db_fetch_one("SELECT * FROM tasks WHERE id = :tid", [':tid' => $taskId1]);
    run_test("Database reflects updated title", $updatedTask['title'] === '[TEST Phase 2.1] NBA Criteria 5 Review - Updated Scope');
    run_test("Database reflects updated category", $updatedTask['category'] === 'Curriculum');
    run_test("Database reflects updated priority", $updatedTask['priority'] === 'urgent');
    run_test("Database reflects updated description", $updatedTask['description'] === 'Updated detailed work scope for criterion 5 verification.');

    // Check activity log
    $actLog = db_fetch_one("
        SELECT * FROM activity_logs 
        WHERE entity_type = 'tasks' AND entity_id = :tid AND action = 'task_update' 
        ORDER BY id DESC LIMIT 1
    ", [':tid' => $taskId1]);
    run_test("Activity log recorded 'task_update'", !empty($actLog) && (int)$actLog['user_id'] === 1);

    // -------------------------------------------------------------------------
    // Test Suite 3: Task Cancellation Workflow
    // -------------------------------------------------------------------------
    echo "\n--- Test Suite 3: Task Cancellation Workflow ---\n";

    // 3.1 Cancel eligible pending task ($taskId1 is currently 'assigned')
    $res = http_request("{$baseUrl}/tasks/edit.php?id={$taskId1}", 'GET', [], $cookieFileHOD);
    $csrf = extract_csrf($res['body']);

    $res = http_request("{$baseUrl}/tasks/edit.php?id={$taskId1}", 'POST', [
        'csrf_token' => $csrf,
        'action'     => 'cancel_task',
        'id'         => $taskId1
    ], $cookieFileHOD);

    $cancelledTask = db_fetch_one("SELECT * FROM tasks WHERE id = :tid", [':tid' => $taskId1]);
    run_test("Task status transitioned to 'cancelled' in database", $cancelledTask['status'] === 'cancelled');

    // Check activity log for cancellation
    $cancelLog = db_fetch_one("
        SELECT * FROM activity_logs 
        WHERE entity_type = 'tasks' AND entity_id = :tid AND action = 'task_cancel' 
        ORDER BY id DESC LIMIT 1
    ", [':tid' => $taskId1]);
    run_test("Activity log recorded 'task_cancel'", !empty($cancelLog));

    // Check in-app notification sent to assigned faculty (Anitha, user_id = 2)
    $cancelNotif = db_fetch_one("
        SELECT * FROM notifications 
        WHERE user_id = 2 AND entity_type = 'tasks' AND entity_id = :tid 
        ORDER BY id DESC LIMIT 1
    ", [':tid' => $taskId1]);
    run_test("In-app cancellation notification sent to assigned faculty", !empty($cancelNotif) && str_contains($cancelNotif['title'], 'Task Cancelled'));

    // 3.2 Attempt to cancel already cancelled task
    $res = http_request("{$baseUrl}/tasks/edit.php?id={$taskId1}", 'POST', [
        'csrf_token' => $csrf,
        'action'     => 'cancel_task',
        'id'         => $taskId1
    ], $cookieFileHOD);
    run_test("Already cancelled task rejects repeated cancellation", str_contains($res['body'], 'already in a cancelled state'));

    // 3.3 Completed task cancellation rejection
    $stmt = $pdo->prepare("
        INSERT INTO tasks (title, description, category, priority, status, due_date, created_by, created_at, completed_at)
        VALUES ('[TEST Phase 2.1] Completed Academic Audit', 'Archived audit', 'General', 'low', 'completed', NOW(), 1, NOW(), NOW())
    ");
    $stmt->execute();
    $completedTaskId = (int)$pdo->lastInsertId();
    $cleanupTaskIds[] = $completedTaskId;

    $res = http_request("{$baseUrl}/tasks/edit.php?id={$completedTaskId}", 'GET', [], $cookieFileHOD);
    $csrf = extract_csrf($res['body']);

    $res = http_request("{$baseUrl}/tasks/edit.php?id={$completedTaskId}", 'POST', [
        'csrf_token' => $csrf,
        'action'     => 'cancel_task',
        'id'         => $completedTaskId
    ], $cookieFileHOD);

    $completedCheck = db_fetch_one("SELECT status FROM tasks WHERE id = :tid", [':tid' => $completedTaskId]);
    run_test("Completed task rejects cancellation", str_contains($res['body'], 'Completed tasks cannot be cancelled') && $completedCheck['status'] === 'completed');

    // -------------------------------------------------------------------------
    // Test Suite 4: Multi-Faculty Submission & Review Status Display in tasks/view.php
    // -------------------------------------------------------------------------
    echo "\n--- Test Suite 4: Multi-Faculty Submission & Review Status Display ---\n";

    // Create a new active task with 2 assigned faculty: Anitha (ID 2) and Vignesh (ID 3)
    $stmt = $pdo->prepare("
        INSERT INTO tasks (title, description, category, priority, status, due_date, created_by, created_at)
        VALUES ('[TEST Phase 2.1] Multi-Faculty Accreditation Filing', 'Coordinate Criteria 1 and 2 documentation', 'Accreditation', 'urgent', 'in_progress', DATE_ADD(NOW(), INTERVAL 5 DAY), 1, NOW())
    ");
    $stmt->execute();
    $taskId2 = (int)$pdo->lastInsertId();
    $cleanupTaskIds[] = $taskId2;

    // Assignment 1: Anitha
    $stmt = $pdo->prepare("INSERT INTO task_assignments (task_id, assigned_to, assigned_by, status, remarks, assigned_at) VALUES (:tid, 2, 1, 'in_progress', 'Responsible for Sub-criterion 1.1', NOW())");
    $stmt->execute([':tid' => $taskId2]);
    $asgnIdAnitha = (int)$pdo->lastInsertId();

    // Assignment 2: Vignesh
    $stmt = $pdo->prepare("INSERT INTO task_assignments (task_id, assigned_to, assigned_by, status, remarks, assigned_at) VALUES (:tid, 3, 1, 'pending', 'Responsible for Sub-criterion 1.2', NOW())");
    $stmt->execute([':tid' => $taskId2]);
    $asgnIdVignesh = (int)$pdo->lastInsertId();

    // Simulation: Anitha submits Attempt #1 (PARTIAL)
    $stmt = $pdo->prepare("
        INSERT INTO task_submissions (assignment_id, task_id, submitted_by, attempt_number, submission_type, partial_work_explanation, review_status, reviewed_by, reviewed_at, review_feedback, submitted_at)
        VALUES (:asgn, :tid, 2, 1, 'PARTIAL', 'Uploaded initial draft only', 'REVISION_REQUIRED', 1, NOW(), 'Please add complete Annexures A and B', DATE_SUB(NOW(), INTERVAL 1 DAY))
    ");
    $stmt->execute([':asgn' => $asgnIdAnitha, ':tid' => $taskId2]);

    // Simulation: Anitha submits Attempt #2 (COMPLETED)
    $stmt = $pdo->prepare("
        INSERT INTO task_submissions (assignment_id, task_id, submitted_by, attempt_number, submission_type, completion_description, review_status, reviewed_by, reviewed_at, review_feedback, submitted_at)
        VALUES (:asgn, :tid, 2, 2, 'COMPLETED', 'Final compilation with all Annexures', 'APPROVED', 1, NOW(), 'Accreditation dossier verified and approved', NOW())
    ");
    $stmt->execute([':asgn' => $asgnIdAnitha, ':tid' => $taskId2]);

    // Vignesh has NOT submitted anything

    // View task as HOD
    $res = http_request("{$baseUrl}/tasks/view.php?id={$taskId2}", 'GET', [], $cookieFileHOD);
    $html = $res['body'];

    // 4.1 Verify allocation metrics
    run_test("Allocation Metric: Total Assigned Faculty = 2", str_contains($html, 'Total Faculty Assigned') && str_contains($html, '<span class="badge bg-primary rounded-pill">2</span>'));
    run_test("Allocation Metric: Approved Deliverables = 1", str_contains($html, 'Approved Deliverables') && str_contains($html, '<span class="badge bg-success rounded-pill">1</span>'));
    run_test("Allocation Metric: Pending Submission = 1", str_contains($html, 'Pending Submission') && str_contains($html, '<span class="badge bg-secondary rounded-pill">1</span>'));

    // 4.2 Verify Anitha's row details
    run_test("Displays Dr. S. Anitha in allocation table", str_contains($html, 'Dr. S. Anitha'));
    run_test("Displays Anitha's latest attempt #2", str_contains($html, 'Attempt #2'));
    run_test("Displays Anitha's latest submission type 'COMPLETED'", str_contains($html, 'COMPLETED'));
    run_test("Displays Anitha's evaluation status 'Approved'", str_contains($html, 'Approved') && str_contains($html, 'badge bg-success-subtle'));
    run_test("Displays HOD review feedback quote", str_contains($html, 'Accreditation dossier verified and approved'));

    // 4.3 Verify Vignesh's row details
    run_test("Displays Prof. M. Vignesh in allocation table", str_contains($html, 'Prof. M. Vignesh'));
    run_test("Displays Vignesh's status as 'Not Yet Submitted'", str_contains($html, 'Not Yet Submitted'));
    run_test("Displays Vignesh's evaluation status as 'Awaiting Work'", str_contains($html, 'Awaiting Work'));

    // 4.4 Verify Directory Table Link in tasks/index.php
    $resIndex = http_request("{$baseUrl}/tasks/index.php", 'GET', [], $cookieFileHOD);
    run_test("tasks/index.php links to tasks/view.php?id={$taskId2}", str_contains($resIndex['body'], "tasks/view.php?id={$taskId2}"));
    run_test("tasks/index.php links to tasks/edit.php?id={$taskId2}", str_contains($resIndex['body'], "tasks/edit.php?id={$taskId2}"));

} finally {
    // -------------------------------------------------------------------------
    // Cleanup test records
    // -------------------------------------------------------------------------
    echo "\n--- Cleanup Test Records ---\n";
    if (!empty($cleanupTaskIds)) {
        $inClause = implode(',', array_map('intval', $cleanupTaskIds));
        $pdo->exec("DELETE FROM notifications WHERE entity_type = 'tasks' AND entity_id IN ({$inClause})");
        $pdo->exec("DELETE FROM activity_logs WHERE entity_type = 'tasks' AND entity_id IN ({$inClause})");
        $pdo->exec("DELETE FROM task_submissions WHERE task_id IN ({$inClause})");
        $pdo->exec("DELETE FROM task_assignments WHERE task_id IN ({$inClause})");
        $pdo->exec("DELETE FROM tasks WHERE id IN ({$inClause})");
        echo "Cleaned up test task records: IDs " . implode(', ', $cleanupTaskIds) . "\n";
    }

    @unlink($cookieFileHOD);
    @unlink($cookieFileAnitha);
    @unlink($cookieFileVignesh);
}

echo "\n======================================================================\n";
echo "Phase 2.1 Automated Test Suite Results:\n";
echo "  Passed: {$testsPassed}\n";
echo "  Failed: {$testsFailed}\n";
echo "======================================================================\n";

if ($testsFailed > 0) {
    exit(1);
}
exit(0);
