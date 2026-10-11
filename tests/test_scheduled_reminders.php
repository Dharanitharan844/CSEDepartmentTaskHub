<?php
/**
 * CSE Department TaskHub - Member 4 Scheduled Reminder Automation Test Suite
 * 
 * PHP version 8.2+
 * Validates:
 * 1. HTTP Access Restriction: Direct browser access to cron/send_reminders.php returns 403 Forbidden.
 * 2. Due vs Not-Yet-Due Task Deadlines:
 *    - Task due within 72h is scanned and reminded.
 *    - Task due beyond 72h (e.g. 10 days ahead) is NOT reminded.
 * 3. Due vs Not-Yet-Due Personal Reminders:
 *    - Personal reminder with remind_at <= NOW() is alerted.
 *    - Personal reminder with future remind_at is NOT alerted.
 * 4. Duplicate Prevention (24-Hour Idempotency Window):
 *    - Second run detects prior notifications in notifications table and skips duplicates.
 *    - Zero duplicate notifications inserted.
 * 5. Repeat Execution with --force:
 *    - Running with --force flag bypasses duplicate prevention.
 * 6. User Isolation:
 *    - Reminders are dispatched exclusively to the assigned faculty user.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/notifications.php';

$baseUrl = 'http://localhost/CSEDepartmentTaskHub';

echo "======================================================================\n";
echo "CSEDepartmentTaskHub - Scheduled Reminder Automation Test Suite\n";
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

function http_get(string $url): array {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HEADER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    $response = curl_exec($ch);
    $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    $headerStr = substr((string)$response, 0, $headerSize);
    $body = substr((string)$response, $headerSize);
    return ['code' => $httpCode, 'headers' => $headerStr, 'body' => $body];
}

$pdo = get_db_connection();
$cleanupTaskIds = [];
$cleanupReminderIds = [];
$cleanupNotificationIds = [];

try {
    // -------------------------------------------------------------------------
    // Test Suite 1: Direct HTTP Browser Access Restriction (Security Guard)
    // -------------------------------------------------------------------------
    echo "--- Test Suite 1: Security & Web Access Restriction ---\n";

    $httpRes = http_get("{$baseUrl}/cron/send_reminders.php");
    run_test("Direct HTTP browser access returns 403 Forbidden", $httpRes['code'] === 403, "HTTP Status: {$httpRes['code']}");
    run_test("HTTP response contains 403 Forbidden message", str_contains($httpRes['body'], '403 Forbidden') || str_contains($httpRes['body'], 'Access denied'));

    // -------------------------------------------------------------------------
    // Test Suite 2: Due vs Not-Yet-Due Department Tasks
    // -------------------------------------------------------------------------
    echo "\n--- Test Suite 2: Due vs Not-Yet-Due Department Tasks ---\n";

    // 2.1 Create Task A: Due in 24 hours (approaching, within 72h window)
    $stmt = $pdo->prepare("
        INSERT INTO tasks (title, description, category, priority, status, due_date, created_by, created_at)
        VALUES ('[CRON TEST] Due Task Approaching Deadline', 'Urgent criteria verification', 'Accreditation', 'high', 'assigned', DATE_ADD(NOW(), INTERVAL 24 HOUR), 1, NOW())
    ");
    $stmt->execute();
    $taskDueId = (int)$pdo->lastInsertId();
    $cleanupTaskIds[] = $taskDueId;

    $stmt = $pdo->prepare("INSERT INTO task_assignments (task_id, assigned_to, assigned_by, status, assigned_at) VALUES (:tid, 2, 1, 'in_progress', NOW())");
    $stmt->execute([':tid' => $taskDueId]);
    $asgnDueId = (int)$pdo->lastInsertId();

    // 2.2 Create Task B: Due in 10 days (240 hours - NOT within 72h window)
    $stmt = $pdo->prepare("
        INSERT INTO tasks (title, description, category, priority, status, due_date, created_by, created_at)
        VALUES ('[CRON TEST] Distant Task Not Due Yet', 'Distant deadline', 'General', 'low', 'assigned', DATE_ADD(NOW(), INTERVAL 240 HOUR), 1, NOW())
    ");
    $stmt->execute();
    $taskFarId = (int)$pdo->lastInsertId();
    $cleanupTaskIds[] = $taskFarId;

    $stmt = $pdo->prepare("INSERT INTO task_assignments (task_id, assigned_to, assigned_by, status, assigned_at) VALUES (:tid, 2, 1, 'pending', NOW())");
    $stmt->execute([':tid' => $taskFarId]);
    $asgnFarId = (int)$pdo->lastInsertId();

    // -------------------------------------------------------------------------
    // Test Suite 3: Due vs Not-Yet-Due Personal Reminders
    // -------------------------------------------------------------------------
    echo "\n--- Test Suite 3: Due vs Not-Yet-Due Personal Reminders ---\n";

    // 3.1 Create Personal Reminder A: Due now (remind_at = 1 hour ago)
    $stmt = $pdo->prepare("
        INSERT INTO personal_reminders (user_id, task_id, title, note, remind_at, status, created_at)
        VALUES (2, :tid, '[CRON TEST] Due Personal Reminder', 'Review sample questions', DATE_SUB(NOW(), INTERVAL 1 HOUR), 'pending', NOW())
    ");
    $stmt->execute([':tid' => $taskDueId]);
    $remindDueId = (int)$pdo->lastInsertId();
    $cleanupReminderIds[] = $remindDueId;

    // 3.2 Create Personal Reminder B: Not due yet (remind_at = 3 days in future)
    $stmt = $pdo->prepare("
        INSERT INTO personal_reminders (user_id, task_id, title, note, remind_at, status, created_at)
        VALUES (2, NULL, '[CRON TEST] Future Personal Reminder', 'Check lab equipment later', DATE_ADD(NOW(), INTERVAL 72 HOUR), 'pending', NOW())
    ");
    $stmt->execute();
    $remindFarId = (int)$pdo->lastInsertId();
    $cleanupReminderIds[] = $remindFarId;

    // -------------------------------------------------------------------------
    // Test Suite 4: First Scheduled Run (Initial Dispatch)
    // -------------------------------------------------------------------------
    echo "\n--- Test Suite 4: First Scheduled Execution (Initial Dispatch) ---\n";

    // Run the runner via CLI
    $phpBin = PHP_BINARY;
    $runnerPath = dirname(__DIR__) . '/cron/send_reminders.php';
    $output1 = [];
    $retVal1 = 0;
    exec("\"{$phpBin}\" \"{$runnerPath}\"", $output1, $retVal1);
    $cliText1 = implode("\n", $output1);

    run_test("Runner executed with zero exit code", $retVal1 === 0, "Exit code: {$retVal1}");
    run_test("Runner scanned approaching department tasks", str_contains($cliText1, 'Scanning Department Tasks'));
    run_test("Due task assignment was dispatched", str_contains($cliText1, "[SENT] Task #{$asgnDueId}"));
    run_test("Due personal reminder was dispatched", str_contains($cliText1, "[SENT] Reminder #{$remindDueId}"));

    // Check in database
    $taskNotif = db_fetch_one("
        SELECT id, user_id, title, entity_type, entity_id 
        FROM notifications 
        WHERE entity_type = 'task_assignments' AND entity_id = :aid
        ORDER BY id DESC LIMIT 1
    ", [':aid' => $asgnDueId]);
    run_test("In-App notification recorded for due task assignment", !empty($taskNotif) && (int)$taskNotif['user_id'] === 2);
    if (!empty($taskNotif)) $cleanupNotificationIds[] = (int)$taskNotif['id'];

    $remNotif = db_fetch_one("
        SELECT id, user_id, title, entity_type, entity_id 
        FROM notifications 
        WHERE entity_type = 'personal_reminders' AND entity_id = :rid
        ORDER BY id DESC LIMIT 1
    ", [':rid' => $remindDueId]);
    run_test("In-App notification recorded for due personal reminder", !empty($remNotif) && (int)$remNotif['user_id'] === 2);
    if (!empty($remNotif)) $cleanupNotificationIds[] = (int)$remNotif['id'];

    // Verify distant task and future reminder received ZERO notifications
    $farTaskNotif = db_fetch_one("SELECT id FROM notifications WHERE entity_type = 'task_assignments' AND entity_id = :aid", [':aid' => $asgnFarId]);
    run_test("Distant task (10 days ahead) did NOT receive reminder", empty($farTaskNotif));

    $farRemNotif = db_fetch_one("SELECT id FROM notifications WHERE entity_type = 'personal_reminders' AND entity_id = :rid", [':rid' => $remindFarId]);
    run_test("Future personal reminder did NOT receive reminder", empty($farRemNotif));

    // -------------------------------------------------------------------------
    // Test Suite 5: Duplicate Prevention & 24-Hour Idempotency Window
    // -------------------------------------------------------------------------
    echo "\n--- Test Suite 5: Duplicate Prevention & Idempotency ---\n";

    // Record count of notifications before second run
    $notifCountBefore = (int)db_fetch_value("SELECT COUNT(*) FROM notifications");

    // Run the runner a SECOND time immediately without --force
    $output2 = [];
    $retVal2 = 0;
    exec("\"{$phpBin}\" \"{$runnerPath}\"", $output2, $retVal2);
    $cliText2 = implode("\n", $output2);

    $notifCountAfter = (int)db_fetch_value("SELECT COUNT(*) FROM notifications");

    run_test("Second run reports skipped duplicate task", str_contains($cliText2, "[SKIP DUPLICATE] #{$asgnDueId}"));
    run_test("Second run reports skipped duplicate personal reminder", str_contains($cliText2, "[SKIP DUPLICATE] Reminder #{$remindDueId}"));
    run_test("Zero new notifications created on repeat run (Idempotent)", $notifCountAfter === $notifCountBefore, "Delta: " . ($notifCountAfter - $notifCountBefore));

    // Check helper was_recently_reminded
    $recentTaskCheck = was_recently_reminded(2, 'task_assignments', $asgnDueId, 24);
    run_test("was_recently_reminded() returns true for task assignment", $recentTaskCheck);

    $recentPersonalCheck = was_recently_reminded(2, 'personal_reminders', $remindDueId, 24);
    run_test("was_recently_reminded() returns true for personal reminder", $recentPersonalCheck);

    // -------------------------------------------------------------------------
    // Test Suite 6: Repeat Execution with --force Flag
    // -------------------------------------------------------------------------
    echo "\n--- Test Suite 6: Repeat Execution with --force Flag ---\n";

    $output3 = [];
    $retVal3 = 0;
    exec("\"{$phpBin}\" \"{$runnerPath}\" --force", $output3, $retVal3);
    $cliText3 = implode("\n", $output3);

    run_test("Execution with --force reports Duplicate Guard DISABLED", str_contains($cliText3, "DISABLED (--force mode)"));
    run_test("Execution with --force bypasses duplicate check and dispatches task", str_contains($cliText3, "[SENT] Task #{$asgnDueId}"));
    run_test("Execution with --force bypasses duplicate check and dispatches reminder", str_contains($cliText3, "[SENT] Reminder #{$remindDueId}"));

    // -------------------------------------------------------------------------
    // Test Suite 7: User Isolation
    // -------------------------------------------------------------------------
    echo "\n--- Test Suite 7: User Isolation ---\n";

    // Faculty Vignesh (ID 3) must have received 0 notifications for Anitha's tasks or reminders
    $vigneshLeakNotifs = db_fetch_all("
        SELECT id, title, entity_type, entity_id 
        FROM notifications 
        WHERE user_id = 3 AND (
            (entity_type = 'task_assignments' AND entity_id IN (:aid1, :aid2)) OR
            (entity_type = 'personal_reminders' AND entity_id IN (:rid1, :rid2))
        )
    ", [
        ':aid1' => $asgnDueId,
        ':aid2' => $asgnFarId,
        ':rid1' => $remindDueId,
        ':rid2' => $remindFarId
    ]);
    run_test("Zero reminder notifications leaked to unassigned faculty (Vignesh)", empty($vigneshLeakNotifs));

    // Verify Activity Log recorded cron run
    $cronLog = db_fetch_one("SELECT * FROM activity_logs WHERE action = 'cron_reminders_run' ORDER BY id DESC LIMIT 1");
    run_test("Activity log recorded 'cron_reminders_run'", !empty($cronLog));

} finally {
    // -------------------------------------------------------------------------
    // Cleanup Fixtures
    // -------------------------------------------------------------------------
    echo "\n--- Cleanup Test Fixtures ---\n";
    if (!empty($cleanupNotificationIds)) {
        $inN = implode(',', array_map('intval', $cleanupNotificationIds));
        $pdo->exec("DELETE FROM notifications WHERE id IN ({$inN})");
    }
    if (!empty($cleanupTaskIds)) {
        $inT = implode(',', array_map('intval', $cleanupTaskIds));
        $pdo->exec("DELETE FROM notifications WHERE entity_type = 'task_assignments' AND entity_id IN (SELECT id FROM task_assignments WHERE task_id IN ({$inT}))");
        $pdo->exec("DELETE FROM task_assignments WHERE task_id IN ({$inT})");
        $pdo->exec("DELETE FROM tasks WHERE id IN ({$inT})");
        echo "Cleaned up test tasks: IDs " . implode(', ', $cleanupTaskIds) . "\n";
    }
    if (!empty($cleanupReminderIds)) {
        $inR = implode(',', array_map('intval', $cleanupReminderIds));
        $pdo->exec("DELETE FROM notifications WHERE entity_type = 'personal_reminders' AND entity_id IN ({$inR})");
        $pdo->exec("DELETE FROM personal_reminders WHERE id IN ({$inR})");
        echo "Cleaned up test personal reminders: IDs " . implode(', ', $cleanupReminderIds) . "\n";
    }
    $pdo->exec("DELETE FROM activity_logs WHERE action = 'cron_reminders_run'");
}

echo "\n======================================================================\n";
echo "Scheduled Reminder Automation Test Results:\n";
echo "  Passed: {$testsPassed}\n";
echo "  Failed: {$testsFailed}\n";
echo "======================================================================\n";

if ($testsFailed > 0) {
    exit(1);
}
exit(0);
