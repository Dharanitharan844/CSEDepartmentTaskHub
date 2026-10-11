<?php
/**
 * CSE Department TaskHub - Member 4 Personal Reminders Automated Test Suite
 * 
 * PHP version 8.2+
 * Validates:
 * 1. Authentication route guard: Guests are redirected to login.php.
 * 2. CSRF Protection: POST actions without or with invalid CSRF token are blocked.
 * 3. Validation: Empty title, title > 255 chars, missing date, and invalid date strings are rejected.
 * 4. Task linkage security: Faculty cannot link to tasks not assigned to them.
 * 5. CRUD Operations:
 *    - Create reminder with title, note, datetime, and optional task linkage.
 *    - Grouping: Correct categorization into Upcoming, Overdue, and Completed.
 *    - Complete reminder: Status transitions to 'completed'.
 *    - Reopen reminder: Status transitions back to 'pending'.
 *    - Dismiss reminder: Status transitions to 'dismissed'.
 *    - Delete reminder: Record is permanently removed.
 * 6. Strict User Isolation:
 *    - Faculty Vignesh cannot view Faculty Anitha's personal reminders.
 *    - Faculty Vignesh cannot complete, dismiss, or delete Anitha's reminder.
 * 7. Navigation: Navbar and dropdown include Reminders links.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth.php';

$baseUrl = 'http://localhost/CSEDepartmentTaskHub';
$cookieFileAnitha  = __DIR__ . '/cookie_rem_anitha.txt';
$cookieFileVignesh = __DIR__ . '/cookie_rem_vignesh.txt';
$cookieFileGuest   = __DIR__ . '/cookie_rem_guest.txt';

@unlink($cookieFileAnitha);
@unlink($cookieFileVignesh);
@unlink($cookieFileGuest);

echo "======================================================================\n";
echo "CSEDepartmentTaskHub - Member 4 Personal Reminders Automated Test Suite\n";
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
    curl_setopt($ch, CURLOPT_USERAGENT, 'Member4RemindersTestAgent/1.0');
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
// Step 0: Session Setup
// -----------------------------------------------------------------------------
echo "--- Step 0: Session Authentication Setup ---\n";

// 0.1 Faculty Anitha Login (User ID 2)
$res = http_request("{$baseUrl}/login.php", 'GET', [], $cookieFileAnitha);
$csrfAnitha = extract_csrf($res['body']);
$res = http_request("{$baseUrl}/login.php", 'POST', ['csrf_token' => $csrfAnitha, 'demo_user' => 'faculty'], $cookieFileAnitha);
run_test("Faculty Anitha session established", str_contains($res['body'], 'Dr. S. Anitha'));

// 0.2 Faculty Vignesh Login (User ID 3)
$res = http_request("{$baseUrl}/login.php", 'GET', [], $cookieFileVignesh);
$csrfVignesh = extract_csrf($res['body']);
$res = http_request("{$baseUrl}/login.php", 'POST', ['csrf_token' => $csrfVignesh, 'demo_user' => 'faculty_vignesh'], $cookieFileVignesh);
run_test("Faculty Vignesh session established", str_contains($res['body'], 'Prof. M. Vignesh'));

$pdo = get_db_connection();
$cleanupReminderIds = [];
$cleanupTaskIds = [];

try {
    // -------------------------------------------------------------------------
    // Test Suite 1: Authentication & Navigation
    // -------------------------------------------------------------------------
    echo "\n--- Test Suite 1: Authentication & Navigation ---\n";

    // 1.1 Unauthenticated guest access to reminders.php
    $resGuest = http_request("{$baseUrl}/reminders.php", 'GET', [], $cookieFileGuest, false);
    $isRedirected = ($resGuest['code'] === 302 || str_contains($resGuest['headers'], 'login.php'));
    run_test("Unauthenticated user redirected to login.php", $isRedirected, "HTTP {$resGuest['code']}");

    // 1.2 Logged-in Faculty Anitha visits reminders.php
    $res = http_request("{$baseUrl}/reminders.php", 'GET', [], $cookieFileAnitha);
    run_test("Faculty Anitha loads reminders.php successfully", $res['code'] === 200 && str_contains($res['body'], 'Personal Reminders'));
    run_test("Navbar contains Reminders navigation link", str_contains($res['body'], 'id="nav-reminders-link"') && str_contains($res['body'], 'reminders.php'));
    run_test("User dropdown contains Personal Reminders link", str_contains($res['body'], 'Personal Reminders'));

    $csrf = extract_csrf($res['body']);
    run_test("Extracted CSRF token from reminders.php", !empty($csrf));

    // -------------------------------------------------------------------------
    // Test Suite 2: CSRF & Input Validation
    // -------------------------------------------------------------------------
    echo "\n--- Test Suite 2: CSRF & Input Validation ---\n";

    // 2.1 Missing CSRF Token
    $res = http_request("{$baseUrl}/reminders.php", 'POST', [
        'action'    => 'create',
        'title'     => 'Test Reminder Without CSRF',
        'remind_at' => date('Y-m-d\TH:i', strtotime('+1 day'))
    ], $cookieFileAnitha, true);
    run_test("POST without CSRF token is rejected", str_contains($res['body'], 'Security verification failed (CSRF'));

    // 2.2 Invalid CSRF Token
    $res = http_request("{$baseUrl}/reminders.php", 'POST', [
        'csrf_token' => 'invalid_csrf_token_12345',
        'action'     => 'create',
        'title'      => 'Test Reminder With Bad CSRF',
        'remind_at'  => date('Y-m-d\TH:i', strtotime('+1 day'))
    ], $cookieFileAnitha, true);
    run_test("POST with invalid CSRF token is rejected", str_contains($res['body'], 'Security verification failed (CSRF'));

    // Refresh page to get valid CSRF
    $res = http_request("{$baseUrl}/reminders.php", 'GET', [], $cookieFileAnitha);
    $csrf = extract_csrf($res['body']);

    // 2.3 Empty Title
    $res = http_request("{$baseUrl}/reminders.php", 'POST', [
        'csrf_token' => $csrf,
        'action'     => 'create',
        'title'      => '',
        'remind_at'  => date('Y-m-d\TH:i', strtotime('+1 day'))
    ], $cookieFileAnitha, true);
    run_test("Validation rejects empty title", str_contains($res['body'], 'Reminder title is required'));

    // 2.4 Title Exceeding 255 Chars
    $longTitle = str_repeat('A', 260);
    $res = http_request("{$baseUrl}/reminders.php", 'POST', [
        'csrf_token' => $csrf,
        'action'     => 'create',
        'title'      => $longTitle,
        'remind_at'  => date('Y-m-d\TH:i', strtotime('+1 day'))
    ], $cookieFileAnitha, true);
    run_test("Validation rejects title exceeding 255 chars", str_contains($res['body'], 'cannot exceed 255 characters'));

    // 2.5 Missing Remind Date/Time
    $res = http_request("{$baseUrl}/reminders.php", 'POST', [
        'csrf_token' => $csrf,
        'action'     => 'create',
        'title'      => 'Test Reminder Without Date',
        'remind_at'  => ''
    ], $cookieFileAnitha, true);
    run_test("Validation rejects missing date and time", str_contains($res['body'], 'Reminder date and time is required'));

    // 2.6 Malformed / Invalid Date String
    $res = http_request("{$baseUrl}/reminders.php", 'POST', [
        'csrf_token' => $csrf,
        'action'     => 'create',
        'title'      => 'Test Reminder With Corrupted Date',
        'remind_at'  => 'not-a-valid-date-string'
    ], $cookieFileAnitha, true);
    run_test("Validation rejects malformed date string", str_contains($res['body'], 'Invalid date and time format specified'));

    // 2.7 Unauthorized Task Linkage: Anitha tries linking a task assigned only to Vignesh
    $stmt = $pdo->prepare("
        INSERT INTO tasks (title, description, category, priority, status, due_date, created_by, created_at)
        VALUES ('[TEST Reminders] Vignesh Exclusive Task', 'Desc', 'General', 'medium', 'assigned', DATE_ADD(NOW(), INTERVAL 5 DAY), 1, NOW())
    ");
    $stmt->execute();
    $exclusiveTaskId = (int)$pdo->lastInsertId();
    $cleanupTaskIds[] = $exclusiveTaskId;

    $stmt = $pdo->prepare("INSERT INTO task_assignments (task_id, assigned_to, assigned_by, status, assigned_at) VALUES (:tid, 3, 1, 'pending', NOW())");
    $stmt->execute([':tid' => $exclusiveTaskId]);

    $res = http_request("{$baseUrl}/reminders.php", 'POST', [
        'csrf_token' => $csrf,
        'action'     => 'create',
        'title'      => 'Unauthorized Task Link Test',
        'remind_at'  => date('Y-m-d\TH:i', strtotime('+2 days')),
        'task_id'    => $exclusiveTaskId
    ], $cookieFileAnitha, true);
    run_test("Validation rejects linking task not assigned to user", str_contains($res['body'], 'not assigned to you'));

    // -------------------------------------------------------------------------
    // Test Suite 3: CRUD Operations (Create, Read, Grouping, Update, Delete)
    // -------------------------------------------------------------------------
    echo "\n--- Test Suite 3: CRUD Operations & Grouping ---\n";

    // 3.1 Create a valid task assigned to Anitha to test optional task linkage
    $stmt = $pdo->prepare("
        INSERT INTO tasks (title, description, category, priority, status, due_date, created_by, created_at)
        VALUES ('[TEST Reminders] Anitha Assigned Task', 'Desc', 'Accreditation', 'high', 'assigned', DATE_ADD(NOW(), INTERVAL 7 DAY), 1, NOW())
    ");
    $stmt->execute();
    $anithaTaskId = (int)$pdo->lastInsertId();
    $cleanupTaskIds[] = $anithaTaskId;

    $stmt = $pdo->prepare("INSERT INTO task_assignments (task_id, assigned_to, assigned_by, status, assigned_at) VALUES (:tid, 2, 1, 'pending', NOW())");
    $stmt->execute([':tid' => $anithaTaskId]);

    // Refresh CSRF
    $res = http_request("{$baseUrl}/reminders.php", 'GET', [], $cookieFileAnitha);
    $csrf = extract_csrf($res['body']);

    // 3.2 Create Reminder 1: Upcoming with Task Linkage
    $futureDate = date('Y-m-d\TH:i', strtotime('+3 days 10:00'));
    $res = http_request("{$baseUrl}/reminders.php", 'POST', [
        'csrf_token' => $csrf,
        'action'     => 'create',
        'title'      => '[TEST] Upcoming Accreditation Dossier Reminder',
        'note'       => 'Check matrices and faculty feedback forms.',
        'remind_at'  => $futureDate,
        'task_id'    => $anithaTaskId
    ], $cookieFileAnitha, true);
    run_test("Create upcoming reminder succeeds", str_contains($res['body'], 'Personal reminder created successfully'));

    $rem1 = db_fetch_one("SELECT * FROM personal_reminders WHERE user_id = 2 AND title = '[TEST] Upcoming Accreditation Dossier Reminder'");
    run_test("Reminder 1 persisted in database", !empty($rem1) && (int)$rem1['task_id'] === $anithaTaskId);
    if (!empty($rem1)) $cleanupReminderIds[] = (int)$rem1['id'];

    // 3.3 Create Reminder 2: Overdue Reminder (manually seeded in DB with past date)
    $stmt = $pdo->prepare("
        INSERT INTO personal_reminders (user_id, task_id, title, note, remind_at, status, created_at)
        VALUES (2, NULL, '[TEST] Overdue Syllabus Submission', 'Past deadline checklist', DATE_SUB(NOW(), INTERVAL 2 DAY), 'pending', NOW())
    ");
    $stmt->execute();
    $rem2Id = (int)$pdo->lastInsertId();
    $cleanupReminderIds[] = $rem2Id;

    // 3.4 Create Reminder 3: Completed Reminder (seeded with status 'completed')
    $stmt = $pdo->prepare("
        INSERT INTO personal_reminders (user_id, task_id, title, note, remind_at, status, created_at)
        VALUES (2, NULL, '[TEST] Completed Lab Inventory Audit', 'Already inspected', DATE_SUB(NOW(), INTERVAL 5 DAY), 'completed', NOW())
    ");
    $stmt->execute();
    $rem3Id = (int)$pdo->lastInsertId();
    $cleanupReminderIds[] = $rem3Id;

    // 3.5 Verify Grouping & KPI Counters on reminders.php
    $res = http_request("{$baseUrl}/reminders.php", 'GET', [], $cookieFileAnitha);
    $html = $res['body'];

    run_test("KPI displays Upcoming count >= 1", str_contains($html, 'Upcoming') && preg_match('/Upcoming<\/div>\s*<h4[^>]*>([1-9]\d*)<\/h4>/', $html));
    run_test("KPI displays Overdue count >= 1", str_contains($html, 'Overdue') && preg_match('/Overdue<\/div>\s*<h4[^>]*>([1-9]\d*)<\/h4>/', $html));
    run_test("KPI displays Completed count >= 1", str_contains($html, 'Completed') && preg_match('/Completed<\/div>\s*<h4[^>]*>([1-9]\d*)<\/h4>/', $html));

    run_test("Upcoming reminder rendered with Upcoming badge", str_contains($html, '[TEST] Upcoming Accreditation Dossier Reminder') && str_contains($html, 'Upcoming</span>'));
    run_test("Overdue reminder rendered with Overdue badge", str_contains($html, '[TEST] Overdue Syllabus Submission') && str_contains($html, 'Overdue</span>'));
    run_test("Completed reminder rendered with Completed badge", str_contains($html, '[TEST] Completed Lab Inventory Audit') && str_contains($html, 'Completed</span>'));
    run_test("Linked task displayed with link in reminder row", str_contains($html, 'Task: [TEST Reminders] Anitha Assigned Task'));

    // 3.6 Complete Reminder (Action: complete)
    $csrf = extract_csrf($html);
    $res = http_request("{$baseUrl}/reminders.php", 'POST', [
        'csrf_token'  => $csrf,
        'action'      => 'complete',
        'reminder_id' => $rem1['id']
    ], $cookieFileAnitha, true);
    run_test("Mark reminder as completed succeeds", str_contains($res['body'], 'Reminder marked as completed'));

    $checkRem1 = db_fetch_one("SELECT status FROM personal_reminders WHERE id = :id", [':id' => $rem1['id']]);
    run_test("Database reflects 'completed' status", $checkRem1['status'] === 'completed');

    // 3.7 Reopen Reminder (Action: reopen)
    $csrf = extract_csrf($res['body']);
    $res = http_request("{$baseUrl}/reminders.php", 'POST', [
        'csrf_token'  => $csrf,
        'action'      => 'reopen',
        'reminder_id' => $rem1['id']
    ], $cookieFileAnitha, true);
    run_test("Reopen reminder succeeds", str_contains($res['body'], 'Reminder restored to pending status'));

    $checkRem1 = db_fetch_one("SELECT status FROM personal_reminders WHERE id = :id", [':id' => $rem1['id']]);
    run_test("Database reflects 'pending' status after reopen", $checkRem1['status'] === 'pending');

    // 3.8 Dismiss Reminder (Action: dismiss)
    $csrf = extract_csrf($res['body']);
    $res = http_request("{$baseUrl}/reminders.php", 'POST', [
        'csrf_token'  => $csrf,
        'action'      => 'dismiss',
        'reminder_id' => $rem1['id']
    ], $cookieFileAnitha, true);
    run_test("Dismiss reminder succeeds", str_contains($res['body'], 'Reminder dismissed'));

    $checkRem1 = db_fetch_one("SELECT status FROM personal_reminders WHERE id = :id", [':id' => $rem1['id']]);
    run_test("Database reflects 'dismissed' status", $checkRem1['status'] === 'dismissed');

    // 3.9 Delete Reminder (Action: delete)
    $csrf = extract_csrf($res['body']);
    $res = http_request("{$baseUrl}/reminders.php", 'POST', [
        'csrf_token'  => $csrf,
        'action'      => 'delete',
        'reminder_id' => $rem3Id
    ], $cookieFileAnitha, true);
    run_test("Delete reminder succeeds", str_contains($res['body'], 'Reminder deleted permanently'));

    $checkRem3 = db_fetch_one("SELECT * FROM personal_reminders WHERE id = :id", [':id' => $rem3Id]);
    run_test("Database no longer contains deleted reminder", empty($checkRem3));

    // -------------------------------------------------------------------------
    // Test Suite 4: Strict User Isolation (Privacy & RBAC Protection)
    // -------------------------------------------------------------------------
    echo "\n--- Test Suite 4: Strict User Isolation ---\n";

    // 4.1 Faculty Vignesh (User 3) views reminders.php
    $res = http_request("{$baseUrl}/reminders.php", 'GET', [], $cookieFileVignesh);
    $vigneshHtml = $res['body'];

    run_test("Vignesh does NOT see Anitha's upcoming reminder", !str_contains($vigneshHtml, '[TEST] Upcoming Accreditation Dossier Reminder'));
    run_test("Vignesh does NOT see Anitha's overdue reminder", !str_contains($vigneshHtml, '[TEST] Overdue Syllabus Submission'));

    // 4.2 Vignesh attempts to complete Anitha's reminder ($rem2Id)
    $csrfV = extract_csrf($vigneshHtml);
    $res = http_request("{$baseUrl}/reminders.php", 'POST', [
        'csrf_token'  => $csrfV,
        'action'      => 'complete',
        'reminder_id' => $rem2Id
    ], $cookieFileVignesh, true);
    run_test("Unauthorized complete action rejected", str_contains($res['body'], 'Reminder not found or permission denied'));

    // Verify Anitha's reminder was NOT touched
    $checkRem2 = db_fetch_one("SELECT status FROM personal_reminders WHERE id = :id", [':id' => $rem2Id]);
    run_test("Anitha's reminder remains untouched in DB ('pending')", $checkRem2['status'] === 'pending');

    // 4.3 Vignesh attempts to delete Anitha's reminder ($rem2Id)
    $csrfV = extract_csrf($res['body']);
    $res = http_request("{$baseUrl}/reminders.php", 'POST', [
        'csrf_token'  => $csrfV,
        'action'      => 'delete',
        'reminder_id' => $rem2Id
    ], $cookieFileVignesh, true);
    run_test("Unauthorized delete action rejected", str_contains($res['body'], 'Reminder not found or permission denied'));

    // Verify Anitha's reminder was NOT deleted
    $checkRem2 = db_fetch_one("SELECT id FROM personal_reminders WHERE id = :id", [':id' => $rem2Id]);
    run_test("Anitha's reminder still exists in DB", !empty($checkRem2));

} finally {
    // -------------------------------------------------------------------------
    // Cleanup Test Fixtures
    // -------------------------------------------------------------------------
    echo "\n--- Cleanup Test Fixtures ---\n";
    if (!empty($cleanupReminderIds)) {
        $inRem = implode(',', array_map('intval', $cleanupReminderIds));
        $pdo->exec("DELETE FROM personal_reminders WHERE id IN ({$inRem})");
        echo "Cleaned up test reminders: IDs " . implode(', ', $cleanupReminderIds) . "\n";
    }
    if (!empty($cleanupTaskIds)) {
        $inTask = implode(',', array_map('intval', $cleanupTaskIds));
        $pdo->exec("DELETE FROM task_assignments WHERE task_id IN ({$inTask})");
        $pdo->exec("DELETE FROM tasks WHERE id IN ({$inTask})");
        echo "Cleaned up test tasks: IDs " . implode(', ', $cleanupTaskIds) . "\n";
    }

    @unlink($cookieFileAnitha);
    @unlink($cookieFileVignesh);
    @unlink($cookieFileGuest);
}

echo "\n======================================================================\n";
echo "Member 4 Personal Reminders Test Suite Results:\n";
echo "  Passed: {$testsPassed}\n";
echo "  Failed: {$testsFailed}\n";
echo "======================================================================\n";

if ($testsFailed > 0) {
    exit(1);
}
exit(0);
