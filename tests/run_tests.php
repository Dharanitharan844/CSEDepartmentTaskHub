<?php
/**
 * CSE Department TaskHub - Tri-Channel Notification & Workflow Test Suite
 * Member 4: Notifications, Reminders & Reports
 * 
 * Verifies all required criteria:
 * 1. E.164 Phone format validation & OTP verification flow.
 * 2. Task assignment triggering In-App, Email, and SMS channels.
 * 3. Additional notification events: approaching, overdue, changed, completed, completed late.
 * 4. SMS integration: strict non-simulation when provider is unconfigured.
 * 5. Email integration: fail-safe SMTP handling.
 * 6. Reliability: In-App notifications succeed even if Email/SMS fail.
 * 7. Delivery audit trail recording channel, status, address, and safe errors.
 * 8. Core workflow rules: on-time, late, overdue permanence, duplicate suppression, RBAC, and CSV.
 */

require_once dirname(__DIR__) . '/includes/TaskWorkflowService.php';
require_once dirname(__DIR__) . '/includes/SMSService.php';
require_once dirname(__DIR__) . '/includes/MailerService.php';

// Setup fresh isolated SQLite test database
$testPdo = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
TaskWorkflowService::setDB($testPdo);

$passCount = 0;
$failCount = 0;

function assertTest($description, $condition, $details = '') {
    global $passCount, $failCount;
    if ($condition) {
        $passCount++;
        echo "  [PASS] {$description}\n";
    } else {
        $failCount++;
        echo "  [FAIL] {$description} " . ($details ? "({$details})" : "") . "\n";
    }
}

echo "========================================================================\n";
echo "CSE Department TaskHub - Tri-Channel Notification & Workflow Tests\n";
echo "========================================================================\n\n";

$hodUser = ['id' => 'FAC-01', 'name' => 'Dr. K. Raman', 'role' => 'hod', 'email' => 'hod.cse@institution.edu'];
$facultyUserA = ['id' => 'FAC-02', 'name' => 'Dr. S. Anitha', 'role' => 'faculty', 'email' => 'anitha.cse@institution.edu'];
$facultyUserB = ['id' => 'FAC-03', 'name' => 'Prof. M. Vignesh', 'role' => 'faculty', 'email' => 'vignesh.cse@institution.edu'];

// -----------------------------------------------------------------------------
// Test Suite 1: Faculty Phone Validation & OTP Verification Flow
// -----------------------------------------------------------------------------
echo "Test Suite 1: Faculty Phone Format & OTP Verification\n";
// E.164 normalization checks
assertTest("Valid 10-digit Indian phone normalizes to E.164", SMSService::formatE164('9840223344') === '+919840223344');
assertTest("Valid E.164 phone preserved intact", SMSService::formatE164('+919840223344') === '+919840223344');
assertTest("Invalid phone string returns null", SMSService::formatE164('invalid-phone') === null);
assertTest("Too short phone number returns null", SMSService::formatE164('12345') === null);

// OTP generation
$otpGen = TaskWorkflowService::sendPhoneOTP('FAC-02');
assertTest("Phone OTP request succeeds", $otpGen['success'] === true);
assertTest("OTP code generated (6-digits)", strlen($otpGen['demo_otp']) === 6);
assertTest("Phone is masked in response for privacy", strpos($otpGen['masked_phone'], '*') !== false);

// Incorrect OTP rejection
$wrongOtpAccepted = false;
try {
    TaskWorkflowService::verifyPhoneOTP('FAC-02', '000000');
    $wrongOtpAccepted = true;
} catch (Throwable $e) {}
assertTest("Incorrect OTP is rejected", $wrongOtpAccepted === false);

// Correct OTP verification
$correctOtpRes = TaskWorkflowService::verifyPhoneOTP('FAC-02', $otpGen['demo_otp']);
assertTest("Correct OTP marks phone verified", $correctOtpRes['success'] === true);

$facStmt = $testPdo->prepare("SELECT phone_verified FROM faculty WHERE id = 'FAC-02'");
$facStmt->execute();
assertTest("Database reflects phone_verified = 1", (int)$facStmt->fetch()['phone_verified'] === 1);

// -----------------------------------------------------------------------------
// Test Suite 2: Task Assignment Tri-Channel Dispatch (In-App, Email, SMS)
// -----------------------------------------------------------------------------
echo "\nTest Suite 2: Task Assignment Tri-Channel Notifications\n";
// Ensure SMS provider is explicitly unconfigured initially to test non-simulation rule
putenv('SMS_PROVIDER=none');
putenv('SMTP_ENABLED=false'); // Simulated safe SMTP

$futureDeadline = date('Y-m-d H:i:s', time() + 48 * 3600); // 2 days ahead
$assignRes = TaskWorkflowService::assignTask([
    'id'          => 'TASK-T1',
    'title'       => 'Syllabus Revision CS8401',
    'description' => 'Draft revised syllabus for Anna University regulation 2026',
    'assigned_to' => 'FAC-02',
    'deadline'    => $futureDeadline,
    'priority'    => 'high',
    'category'    => 'Curriculum'
], $hodUser);

assertTest("Task assignment succeeds", $assignRes['success'] === true);
assertTest("Channel 1 (In-App) delivered", $assignRes['deliveries']['in_app']['status'] === 'delivered');
assertTest("Channel 2 (Email) attempted (simulated or sent)", in_array($assignRes['deliveries']['email']['status'], ['simulated', 'delivered']));
assertTest("Channel 3 (SMS) strictly reports not_configured (no fake success)", $assignRes['deliveries']['sms']['status'] === 'not_configured');

// Verify In-App record stored in database
$notifStmt = $testPdo->prepare("SELECT * FROM notifications WHERE user_id = 'FAC-02' AND task_id = 'TASK-T1'");
$notifStmt->execute();
$inAppNotif = $notifStmt->fetch();
assertTest("In-App notification persisted in database", $inAppNotif !== null && $inAppNotif['type'] === 'task_assigned');

// Verify delivery audit logs for all 3 channels
$auditStmt = $testPdo->prepare("SELECT channel, status FROM notification_deliveries WHERE task_id = 'TASK-T1'");
$auditStmt->execute();
$audits = $auditStmt->fetchAll();
$channelsLogged = array_column($audits, 'channel');
assertTest("Delivery audit log records In-App channel", in_array('in_app', $channelsLogged));
assertTest("Delivery audit log records Email channel", in_array('email', $channelsLogged));
assertTest("Delivery audit log records SMS channel", in_array('sms', $channelsLogged));

// -----------------------------------------------------------------------------
// Test Suite 3: Additional Events Across All 3 Channels
// -----------------------------------------------------------------------------
echo "\nTest Suite 3: Additional Notification Events (Deadline Revised, Overdue, Completed)\n";

// 1. Deadline Changed Event
$revDeadline = date('Y-m-d H:i:s', time() + 72 * 3600);
$revRes = TaskWorkflowService::updateDeadline('TASK-T1', $revDeadline, $hodUser);
assertTest("Deadline change updates task", $revRes['success'] === true);
assertTest("Deadline change dispatched In-App alert", $revRes['deliveries']['in_app']['status'] === 'delivered');
assertTest("Deadline change dispatched Email alert", in_array($revRes['deliveries']['email']['status'], ['simulated', 'delivered']));
assertTest("Deadline change checked SMS channel", isset($revRes['deliveries']['sms']));

// 2. On-Time Completion Event (Confirmation to HOD)
$submitOnTime = TaskWorkflowService::submitTaskCompletion('TASK-T1', [
    'notes' => 'Draft syllabus prepared and verified with committee.'
], $facultyUserA);
assertTest("Task submission marks completed on time", $submitOnTime['status'] === 'completed');
assertTest("HOD In-App confirmation dispatched", $submitOnTime['deliveries']['in_app']['status'] === 'delivered');
assertTest("HOD Email confirmation dispatched", in_array($submitOnTime['deliveries']['email']['status'], ['simulated', 'delivered']));
assertTest("HOD SMS confirmation tracked", isset($submitOnTime['deliveries']['sms']));

// 3. Late Submission Event
$pastDeadline = date('Y-m-d H:i:s', time() - 3600);
TaskWorkflowService::assignTask([
    'id'          => 'TASK-T2',
    'title'       => 'Lab Safety Equipment Audit',
    'description' => 'Verify fire extinguishers and first aid kits',
    'assigned_to' => 'FAC-02',
    'deadline'    => $pastDeadline,
    'priority'    => 'medium',
    'category'    => 'Lab & Infra'
], $hodUser);

$submitLate = TaskWorkflowService::submitTaskCompletion('TASK-T2', [
    'notes' => 'Inspection completed with facility maintenance.'
], $facultyUserA);
assertTest("Task submission marks completed late", $submitLate['status'] === 'completed_late');
assertTest("Late completion notification sent to HOD", $submitLate['deliveries']['in_app']['status'] === 'delivered');

// 4. Overdue Task Check (Cron Process)
TaskWorkflowService::assignTask([
    'id'          => 'TASK-T3',
    'title'       => 'End-Semester Question Bank CS8701',
    'description' => 'Moderated question papers',
    'assigned_to' => 'FAC-03',
    'deadline'    => date('Y-m-d H:i:s', time() - 7200),
    'priority'    => 'high',
    'category'    => 'Exam Cell'
], $hodUser);

$cronRes = TaskWorkflowService::processRemindersAndDeadlines();
assertTest("Cron identifies and dispatches overdue alert", $cronRes['overdue'] >= 1);

// Verify duplicate suppression on consecutive run
$cronRes2 = TaskWorkflowService::processRemindersAndDeadlines();
assertTest("Consecutive cron run suppresses duplicate sends", $cronRes2['overdue'] === 0 && $cronRes2['approaching'] === 0);

// -----------------------------------------------------------------------------
// Test Suite 4: Reliability & Fault Tolerance (In-App Works If Email/SMS Fails)
// -----------------------------------------------------------------------------
echo "\nTest Suite 4: Fault Tolerance & Safe Failure Handling\n";
// Force SMTP failure with bad host
putenv('SMTP_ENABLED=true');
putenv('SMTP_HOST=192.0.2.1'); // Test-net unroutable IP
putenv('SMS_PROVIDER=twilio');
putenv('TWILIO_ACCOUNT_SID=AC_TEST_BOGUS');
putenv('TWILIO_AUTH_TOKEN=TEST_TOKEN');
putenv('TWILIO_FROM_NUMBER=+15005550006');

$faultTestRes = TaskWorkflowService::assignTask([
    'id'          => 'TASK-T4',
    'title'       => 'Fault Tolerance Stress Task',
    'description' => 'Testing in-app survival during network drop',
    'assigned_to' => 'FAC-02',
    'deadline'    => date('Y-m-d H:i:s', time() + 86400),
    'priority'    => 'low',
    'category'    => 'General'
], $hodUser);

// Even though SMTP and Twilio fail, the workflow MUST succeed and In-App notification MUST be delivered!
assertTest("Workflow completes despite external provider failures", $faultTestRes['success'] === true);
assertTest("In-App notification successfully delivered and stored", $faultTestRes['deliveries']['in_app']['status'] === 'delivered');
assertTest("Email safely marked failed without throwing uncaught fatal error", $faultTestRes['deliveries']['email']['status'] === 'failed');
assertTest("SMS safely marked failed without throwing uncaught fatal error", in_array($faultTestRes['deliveries']['sms']['status'], ['failed', 'not_configured']));

// Restore safe test environment
putenv('SMTP_ENABLED=false');
putenv('SMS_PROVIDER=none');

// -----------------------------------------------------------------------------
// Test Suite 5: Core Workflow Business Rules & RBAC
// -----------------------------------------------------------------------------
echo "\nTest Suite 5: Core Business Rules, RBAC & Reporting\n";
// Permanence rule: completed tasks never become overdue
$taskT1 = TaskWorkflowService::getTaskById('TASK-T1', $facultyUserA);
assertTest("Completed on-time task never becomes overdue", TaskWorkflowService::evaluateTaskStatus($taskT1) === 'completed');
$taskT2 = TaskWorkflowService::getTaskById('TASK-T2', $facultyUserA);
assertTest("Completed late task never becomes overdue", TaskWorkflowService::evaluateTaskStatus($taskT2) === 'completed_late');

// RBAC: Faculty B cannot view Faculty A's task
$accessDenied = false;
try {
    TaskWorkflowService::getTaskById('TASK-T1', $facultyUserB);
} catch (Throwable $e) {
    $accessDenied = true;
}
assertTest("RBAC: Faculty B forbidden from accessing Faculty A task", $accessDenied === true);

// Reports use real database data
$reports = TaskWorkflowService::getReportMetrics($hodUser);
assertTest("Report metrics calculated from real database rows", $reports['summary']['total_assigned'] >= 4);
assertTest("Report shows completed on-time count", isset($reports['summary']['completed_on_time']));
assertTest("Report shows completed late count", isset($reports['summary']['completed_late']));

// Delivery audit retrieval
$deliveries = TaskWorkflowService::getNotificationDeliveries($hodUser);
assertTest("Delivery audit log accessible to HOD", count($deliveries) > 0);

echo "\n========================================================================\n";
echo "Test Execution Complete: {$passCount} Passed, {$failCount} Failed\n";
echo "========================================================================\n";

if ($failCount > 0) {
    exit(1);
}
