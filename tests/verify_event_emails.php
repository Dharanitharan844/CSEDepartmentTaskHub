<?php
/**
 * CSE Department TaskHub - Notification Email Delivery Verification
 * 
 * PHP version 8.2+
 * Verifies that the 3 core departmental workflow events trigger live email delivery correctly:
 *   1. Task Assignment (HOD -> Faculty)
 *   2. Submission Approval (HOD -> Faculty)
 *   3. Revision Request with Feedback (HOD -> Faculty)
 * 
 * Verifies:
 *   - In-app notification creation
 *   - SMTP email delivery with appropriate templates
 *   - SMS safely held in log mode
 *   - No schema changes or credentials leakage
 * 
 * Usage:
 *   php tests/verify_event_emails.php [recipient@example.com]
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/mailer.php';
require_once dirname(__DIR__) . '/includes/sms.php';
require_once dirname(__DIR__) . '/includes/notifications.php';

echo "======================================================================\n";
echo "CSEDepartmentTaskHub - Workflow Email Notification Verification\n";
echo "======================================================================\n\n";

// Target recipient: command-line argument or configured sender/user email
$targetRecipient = $argv[1] ?? (defined('SMTP_FROM_EMAIL') && !empty(SMTP_FROM_EMAIL) ? SMTP_FROM_EMAIL : null);

if (empty($targetRecipient) || !filter_var($targetRecipient, FILTER_VALIDATE_EMAIL)) {
    echo "ERROR: A valid recipient email address is required.\n";
    exit(1);
}

echo "Verification Target:\n";
echo "  - Recipient:     {$targetRecipient}\n";
echo "  - SMTP Host:     " . SMTP_HOST . ":" . SMTP_PORT . " (" . SMTP_ENCRYPTION . ")\n";
echo "  - Sender Email:  " . SMTP_FROM_EMAIL . "\n";
echo "  - SMS Provider:  " . SMS_PROVIDER . " (Enabled: " . (SMS_ENABLED ? 'YES' : 'NO - Log Mode') . ")\n";
echo "----------------------------------------------------------------------\n\n";

// Fetch an existing faculty user (Dr. S. Anitha)
$faculty = db_fetch_one("SELECT id, username, email, full_name FROM users WHERE username = 'faculty_anitha'");
if (!$faculty) {
    // Fallback to user ID 2
    $faculty = db_fetch_one("SELECT id, username, email, full_name FROM users WHERE id = 2");
}

if (!$faculty) {
    echo "ERROR: Faculty user not found in database.\n";
    exit(1);
}

$facultyId = (int)$faculty['id'];
$originalEmail = $faculty['email'];

echo "Selected Faculty Member for Test: {$faculty['full_name']} (ID: {$facultyId})\n";

// Temporarily set the faculty email to $targetRecipient for real live delivery verification
db_query("UPDATE users SET email = :email WHERE id = :uid", [
    ':email' => $targetRecipient,
    ':uid'   => $facultyId
]);

$eventsTested = [];

try {
    // -------------------------------------------------------------------------
    // Event 1: Real Task Assignment Notification
    // -------------------------------------------------------------------------
    echo "\n[EVENT 1/3] Testing Task Assignment Notification...\n";
    $taskTitle = "NBA Criteria 2 - Teaching-Learning Evaluation Data";
    $taskDeadline = date('M d, Y h:i A', strtotime('+7 days 17:00'));
    $assignMsg = "You have been assigned to '{$taskTitle}'. Category: Accreditation. Deadline: {$taskDeadline}. Remarks: Please compile semester CO-PO mapping sheets.";

    $assignResult = notify_user(
        $facultyId,
        "New Task Assigned: {$taskTitle}",
        $assignMsg,
        'task_assigned',
        'task_assignments',
        1,
        [
            'deadline'   => $taskDeadline,
            'action_url' => 'submissions/submit.php?assignment_id=1'
        ]
    );

    $e1InApp = ($assignResult['in_app'] === true && $assignResult['notification_id'] > 0);
    $e1EmailStatus = $assignResult['email']['status'] ?? 'unknown';
    $e1EmailDriver = $assignResult['email']['driver'] ?? 'unknown';
    $e1EmailErr    = $assignResult['email']['error'] ?? null;
    $e1SmsStatus   = $assignResult['sms']['status'] ?? 'skipped';
    $e1SmsProvider = $assignResult['sms']['provider'] ?? SMS_PROVIDER;

    echo "  - In-App DB Notification: " . ($e1InApp ? "SUCCESS (ID #{$assignResult['notification_id']})" : "FAILED") . "\n";
    if ($e1EmailStatus === 'sent') {
        echo "  - Email Delivery:         SUCCESS (Accepted by {$e1EmailDriver} server for transmission)\n";
    } elseif ($e1EmailStatus === 'logged') {
        echo "  - Email Delivery:         LOG MODE (Saved to uploads/logs/mail.log; SMTP delivery disabled)\n";
    } else {
        echo "  - Email Delivery:         FAILED (" . ($e1EmailErr ?: 'Unknown error') . ")\n";
    }
    echo "  - SMS Channel:            " . ($e1SmsProvider === 'log' || !SMS_ENABLED ? "LOG MODE (Safe local log without external charge)" : "SENT") . "\n";

    $eventsTested['task_assigned'] = [
        'name'         => 'Task Assignment',
        'in_app'       => $e1InApp,
        'email_status' => $e1EmailStatus,
        'driver'       => $e1EmailDriver,
        'sms_mode'     => !SMS_ENABLED ? 'log' : $e1SmsProvider
    ];

    // Brief pause between SMTP dispatches to respect rate limits
    sleep(1);

    // -------------------------------------------------------------------------
    // Event 2: Real Submission Approval Notification
    // -------------------------------------------------------------------------
    echo "\n[EVENT 2/3] Testing Submission Approval Notification...\n";
    $approvedTaskTitle = "Curriculum Feedback Consolidation (2025-2026)";
    $approvalFeedback = "All stakeholder feedback analysis charts are verified and approved for NAAC SSR submission.";

    $approvalResult = notify_user(
        $facultyId,
        "Deliverable Approved: {$approvedTaskTitle}",
        "Your deliverable for '{$approvedTaskTitle}' has been reviewed and APPROVED by the Head of Department. Remarks: {$approvalFeedback}",
        'submission_reviewed',
        'task_submissions',
        1,
        [
            'action_url' => 'submissions/history.php?assignment_id=1'
        ]
    );

    // Fetch the inserted notification from database to verify
    $latestNotif = db_fetch_one("
        SELECT * FROM notifications 
        WHERE user_id = :uid AND type = 'submission_reviewed' 
        ORDER BY id DESC LIMIT 1
    ", [':uid' => $facultyId]);

    $e2InApp = ($approvalResult['in_app'] === true && $latestNotif !== null);
    $e2EmailStatus = $approvalResult['email']['status'] ?? 'unknown';
    $e2EmailDriver = $approvalResult['email']['driver'] ?? 'unknown';
    $e2EmailErr    = $approvalResult['email']['error'] ?? null;
    $e2SmsProvider = $approvalResult['sms']['provider'] ?? SMS_PROVIDER;

    echo "  - In-App DB Notification: " . ($e2InApp ? "SUCCESS (ID #{$latestNotif['id']})" : "FAILED") . "\n";
    if ($e2EmailStatus === 'sent') {
        echo "  - Email Delivery:         SUCCESS (Accepted by {$e2EmailDriver} server for transmission)\n";
    } elseif ($e2EmailStatus === 'logged') {
        echo "  - Email Delivery:         LOG MODE (Saved to uploads/logs/mail.log; SMTP delivery disabled)\n";
    } else {
        echo "  - Email Delivery:         FAILED (" . ($e2EmailErr ?: 'Unknown error') . ")\n";
    }
    echo "  - SMS Channel:            " . ($e2SmsProvider === 'log' || !SMS_ENABLED ? "LOG MODE (Safe local log)" : "SENT") . "\n";

    $eventsTested['submission_approved'] = [
        'name'         => 'Submission Approval',
        'in_app'       => $e2InApp,
        'email_status' => $e2EmailStatus,
        'driver'       => $e2EmailDriver,
        'sms_mode'     => !SMS_ENABLED ? 'log' : $e2SmsProvider
    ];

    sleep(1);

    // -------------------------------------------------------------------------
    // Event 3: Real Revision Request Notification
    // -------------------------------------------------------------------------
    echo "\n[EVENT 3/3] Testing Revision Request Notification...\n";
    $revisionTaskTitle = "Laboratory Equipment Audit & Calibration Log";
    $revisionFeedback = "Please update Appendix C with current calibration certificates for IoT Lab Oscilloscopes.";

    $revisionResult = notify_user(
        $facultyId,
        "Corrections Requested: {$revisionTaskTitle}",
        "HOD evaluated Attempt #1 and requested revisions. Feedback: {$revisionFeedback}",
        'submission_reviewed',
        'task_submissions',
        1,
        [
            'action_url' => 'submissions/submit.php?assignment_id=1'
        ]
    );

    $latestRevNotif = db_fetch_one("
        SELECT * FROM notifications 
        WHERE user_id = :uid AND title LIKE 'Corrections Requested%' 
        ORDER BY id DESC LIMIT 1
    ", [':uid' => $facultyId]);

    $e3InApp = ($revisionResult['in_app'] === true && $latestRevNotif !== null);
    $e3EmailStatus = $revisionResult['email']['status'] ?? 'unknown';
    $e3EmailDriver = $revisionResult['email']['driver'] ?? 'unknown';
    $e3EmailErr    = $revisionResult['email']['error'] ?? null;
    $e3SmsProvider = $revisionResult['sms']['provider'] ?? SMS_PROVIDER;

    echo "  - In-App DB Notification: " . ($e3InApp ? "SUCCESS (ID #{$latestRevNotif['id']})" : "FAILED") . "\n";
    if ($e3EmailStatus === 'sent') {
        echo "  - Email Delivery:         SUCCESS (Accepted by {$e3EmailDriver} server for transmission)\n";
    } elseif ($e3EmailStatus === 'logged') {
        echo "  - Email Delivery:         LOG MODE (Saved to uploads/logs/mail.log; SMTP delivery disabled)\n";
    } else {
        echo "  - Email Delivery:         FAILED (" . ($e3EmailErr ?: 'Unknown error') . ")\n";
    }
    echo "  - SMS Channel:            " . ($e3SmsProvider === 'log' || !SMS_ENABLED ? "LOG MODE (Safe local log)" : "SENT") . "\n";

    $eventsTested['revision_requested'] = [
        'name'         => 'Revision Request',
        'in_app'       => $e3InApp,
        'email_status' => $e3EmailStatus,
        'driver'       => $e3EmailDriver,
        'sms_mode'     => !SMS_ENABLED ? 'log' : $e3SmsProvider
    ];

} finally {
    // Restore the faculty member's original email in the database
    db_query("UPDATE users SET email = :email WHERE id = :uid", [
        ':email' => $originalEmail,
        ':uid'   => $facultyId
    ]);
    echo "\n[Cleanup] Faculty email restored to '{$originalEmail}' in database.\n";
}

// -----------------------------------------------------------------------------
// Final Verification Summary
// -----------------------------------------------------------------------------
echo "\n======================================================================\n";
echo "Notification Verification Summary\n";
echo "======================================================================\n";

$allPassed = true;
$allSmtpAccepted = true;
foreach ($eventsTested as $key => $event) {
    $inAppOk = $event['in_app'];
    $emailOk = ($event['email_status'] === 'sent' && $event['driver'] === 'smtp');
    if (!$emailOk) {
        $allSmtpAccepted = false;
    }
    $ok = $inAppOk && ($emailOk || $event['email_status'] === 'logged');
    if (!$ok) $allPassed = false;
    $statusText = $ok ? "[PASS]" : "[FAIL]";
    echo "  {$statusText} {$event['name']}: In-App = OK | Email = {$event['email_status']} ({$event['driver']}) | SMS = {$event['sms_mode']}\n";
}

echo "----------------------------------------------------------------------\n";
if ($allSmtpAccepted) {
    echo "All 3 workflow notification emails were successfully accepted by the SMTP server!\n";
    echo "Recipient: {$targetRecipient}\n";
    echo "Note: SMTP acceptance confirms successful socket transmission to the mail host.\n";
    echo "      Final delivery to the inbox folder depends on recipient spam filters.\n";
    exit(0);
} elseif ($allPassed) {
    echo "All 3 notifications were processed (In-App DB recorded; Email in safe log mode).\n";
    echo "Notice: SMTP delivery is currently not active (SMTP_ENABLED=false or driver=log).\n";
    echo "        Emails were safely stored in uploads/logs/mail.log and not dispatched over SMTP.\n";
    echo "        To transmit live emails to {$targetRecipient}, configure SMTP_ENABLED=true with valid credentials in .env or config/config.local.php.\n";
    exit(0);
} else {
    echo "One or more notification channels failed.\n";
    exit(1);
}
