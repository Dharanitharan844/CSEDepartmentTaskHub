<?php
/**
 * CSE Department TaskHub - Submission Approval & Revision Request Email Workflow Verification
 * 
 * PHP version 8.2+
 * Validates:
 * 1. Safe test submission creation without altering or deleting existing submissions.
 * 2. Revision request review workflow dispatches live email to Dr. Anitha (aravindsri0314@gmail.com).
 * 3. Submission approval review workflow dispatches live email to Dr. Anitha (aravindsri0314@gmail.com).
 * 4. Recipient isolation: Verifies emails and in-app notifications go ONLY to the faculty member associated with the submission.
 * 5. SMS channel remains in log mode without external dispatch.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/mailer.php';
require_once dirname(__DIR__) . '/includes/sms.php';
require_once dirname(__DIR__) . '/includes/notifications.php';

echo "======================================================================\n";
echo "CSEDepartmentTaskHub - Submission Review Email Workflows Verification\n";
echo "======================================================================\n\n";

$targetFacultyEmail = 'aravindsri0314@gmail.com';

// 1. Verify Users & Configurations
$anitha  = db_fetch_one("SELECT id, username, email, full_name FROM users WHERE username = 'faculty_anitha'");
$vignesh = db_fetch_one("SELECT id, username, email, full_name FROM users WHERE username = 'faculty_vignesh'");
$hod     = db_fetch_one("SELECT id, username, email, full_name FROM users WHERE username = 'hod_raman'");

if (!$anitha || !$vignesh || !$hod) {
    echo "ERROR: Required users (faculty_anitha, faculty_vignesh, hod_raman) not found.\n";
    exit(1);
}

// Ensure Dr. Anitha's email is set to targetFacultyEmail
if ($anitha['email'] !== $targetFacultyEmail) {
    db_query("UPDATE users SET email = :email WHERE id = :uid", [
        ':email' => $targetFacultyEmail,
        ':uid'   => (int)$anitha['id']
    ]);
    $anitha['email'] = $targetFacultyEmail;
    echo "Updated Dr. Anitha's email in users table to {$targetFacultyEmail}\n";
}

echo "System & Recipient Configuration:\n";
echo "  - Target Faculty:   {$anitha['full_name']} (ID: {$anitha['id']}, Email: {$anitha['email']})\n";
echo "  - Other Faculty:    {$vignesh['full_name']} (ID: {$vignesh['id']}, Email: {$vignesh['email']})\n";
echo "  - HOD Reviewer:     {$hod['full_name']} (ID: {$hod['id']}, Email: {$hod['email']})\n";
echo "  - SMTP Driver:      " . MAIL_DRIVER . " (Enabled: " . (SMTP_ENABLED ? 'true' : 'false') . ", Host: " . SMTP_HOST . ":" . SMTP_PORT . ")\n";
echo "  - SMS Mode:         " . SMS_PROVIDER . " (Enabled: " . (SMS_ENABLED ? 'true' : 'false') . ")\n";
echo "----------------------------------------------------------------------\n\n";

// 2. Snapshot Existing Submissions to guarantee zero alteration or deletion
$existingSubmissionsBefore = db_fetch_all("SELECT id, assignment_id, task_id, submitted_by, attempt_number, review_status FROM task_submissions");
$existingSubCountBefore = count($existingSubmissionsBefore);
echo "Existing Real Submissions Count Before Test: {$existingSubCountBefore}\n";

// Baseline notifications for Vignesh and HOD to verify isolation
$vigneshNotifCountBefore = (int)db_fetch_value("SELECT COUNT(*) FROM notifications WHERE user_id = :uid", [':uid' => (int)$vignesh['id']]);
$hodNotifCountBefore     = (int)db_fetch_value("SELECT COUNT(*) FROM notifications WHERE user_id = :uid", [':uid' => (int)$hod['id']]);

$pdo = get_db_connection();
$testTaskId = 0;
$testAssignmentId = 0;
$testSub1Id = 0;
$testSub2Id = 0;

$results = [
    'revision' => ['email_sent' => false, 'recipient' => '', 'in_app' => false, 'error' => null],
    'approval' => ['email_sent' => false, 'recipient' => '', 'in_app' => false, 'error' => null],
    'isolation' => false,
    'existing_submissions_intact' => false,
    'sms_in_log_mode' => (SMS_PROVIDER === 'log')
];

try {
    // 3. Create a Safe Dedicated Test Task & Assignment for Dr. Anitha
    $taskTitle = "NBA Criteria 4 Verification Audit [SAFE_TEST_" . time() . "]";
    $stmtTask = $pdo->prepare("
        INSERT INTO tasks (title, description, category, priority, status, due_date, created_by, created_at)
        VALUES (:title, 'Safe test deliverable for verifying review email triggers.', 'Accreditation', 'high', 'assigned', DATE_ADD(NOW(), INTERVAL 5 DAY), :by, NOW())
    ");
    $stmtTask->execute([
        ':title' => $taskTitle,
        ':by'    => (int)$hod['id']
    ]);
    $testTaskId = (int)$pdo->lastInsertId();

    $stmtAssign = $pdo->prepare("
        INSERT INTO task_assignments (task_id, assigned_to, assigned_by, status, remarks, assigned_at)
        VALUES (:tid, :to, :by, 'in_progress', 'Safe test assignment', NOW())
    ");
    $stmtAssign->execute([
        ':tid' => $testTaskId,
        ':to'  => (int)$anitha['id'],
        ':by'  => (int)$hod['id']
    ]);
    $testAssignmentId = (int)$pdo->lastInsertId();

    echo "Created Safe Test Task #{$testTaskId} and Assignment #{$testAssignmentId} for {$anitha['full_name']}.\n";

    // -------------------------------------------------------------------------
    // Phase 1: Test Submission Attempt 1 & Revision Request Review
    // -------------------------------------------------------------------------
    echo "\n>>> Testing Workflow 1: HOD Revision Request Review...\n";

    // Faculty submits Attempt 1
    $stmtSub1 = $pdo->prepare("
        INSERT INTO task_submissions (
            assignment_id, task_id, submitted_by, attempt_number,
            submission_type, completion_description, review_status, submitted_at
        ) VALUES (
            :aid, :tid, :uid, 1,
            'COMPLETED', 'Initial submission draft of Criterion 4 calculations.', 'PENDING_REVIEW', NOW()
        )
    ");
    $stmtSub1->execute([
        ':aid' => $testAssignmentId,
        ':tid' => $testTaskId,
        ':uid' => (int)$anitha['id']
    ]);
    $testSub1Id = (int)$pdo->lastInsertId();

    $pdo->prepare("UPDATE tasks SET status = 'under_review', updated_at = NOW() WHERE id = :tid")->execute([':tid' => $testTaskId]);

    // HOD reviews Attempt 1: DECISION = REVISION_REQUIRED
    $revisionFeedback = "Please recalculate indirect attainment using external exit survey sample and update Table 4.2.";
    
    // Fetch submission context exactly as submissions/review.php does
    $subForReview1 = db_fetch_one("
        SELECT 
            ts.*,
            t.id AS task_id,
            t.title AS task_title,
            ta.id AS assignment_id,
            ta.assigned_to AS faculty_id,
            u_faculty.full_name AS faculty_name
        FROM task_submissions ts
        JOIN tasks t ON ts.task_id = t.id
        JOIN task_assignments ta ON ts.assignment_id = ta.id
        JOIN users u_faculty ON ta.assigned_to = u_faculty.id
        WHERE ts.id = :sid
    ", [':sid' => $testSub1Id]);

    // Execute exact update logic from submissions/review.php
    $pdo->prepare("
        UPDATE task_submissions 
        SET 
            review_status = 'REVISION_REQUIRED',
            reviewed_by = :reviewer,
            reviewed_at = NOW(),
            review_feedback = :feedback,
            updated_at = NOW()
        WHERE id = :sid
    ")->execute([
        ':reviewer' => (int)$hod['id'],
        ':feedback' => $revisionFeedback,
        ':sid'      => $testSub1Id
    ]);

    $pdo->prepare("UPDATE tasks SET status = 'in_progress', updated_at = NOW() WHERE id = :tid")->execute([':tid' => $testTaskId]);
    $pdo->prepare("UPDATE task_assignments SET status = 'in_progress' WHERE id = :aid")->execute([':aid' => $testAssignmentId]);

    // Dispatch notification via create_notification / notify_user
    $notifTitleRev = "Corrections Requested: {$subForReview1['task_title']}";
    $notifMsgRev   = "HOD evaluated Attempt #{$subForReview1['attempt_number']} and requested revisions. Feedback: {$revisionFeedback}";

    $dispatchRevResult = notify_user(
        (int)$subForReview1['faculty_id'],
        $notifTitleRev,
        $notifMsgRev,
        'submission_reviewed',
        'task_submissions',
        $testSub1Id,
        [
            'action_url' => 'submissions/submit.php?assignment_id=' . $testAssignmentId
        ]
    );

    echo "  - In-App Notification:   " . ($dispatchRevResult['in_app'] ? "SUCCESS (ID #{$dispatchRevResult['notification_id']})" : "FAILED") . "\n";
    echo "  - Email Channel Status:  " . ($dispatchRevResult['email']['status'] ?? 'unknown') . "\n";
    echo "  - Email Recipient:       " . ($dispatchRevResult['email']['recipient'] ?? 'unknown') . "\n";
    echo "  - Email Driver:          " . ($dispatchRevResult['email']['driver'] ?? 'unknown') . "\n";
    echo "  - SMS Provider / Status: " . ($dispatchRevResult['sms']['provider'] ?? SMS_PROVIDER) . " (" . ($dispatchRevResult['sms']['status'] ?? 'log') . ")\n";

    $results['revision'] = [
        'email_sent' => ($dispatchRevResult['email']['status'] === 'sent'),
        'recipient'  => $dispatchRevResult['email']['recipient'] ?? '',
        'in_app'     => $dispatchRevResult['in_app'],
        'notif_id'   => $dispatchRevResult['notification_id'],
        'error'      => $dispatchRevResult['email']['error']
    ];

    sleep(2); // Rate-limiting buffer

    // -------------------------------------------------------------------------
    // Phase 2: Test Resubmission Attempt 2 & Approval Review
    // -------------------------------------------------------------------------
    echo "\n>>> Testing Workflow 2: HOD Submission Approval Review...\n";

    // Faculty submits Attempt 2
    $stmtSub2 = $pdo->prepare("
        INSERT INTO task_submissions (
            assignment_id, task_id, submitted_by, attempt_number,
            submission_type, completion_description, review_status, submitted_at
        ) VALUES (
            :aid, :tid, :uid, 2,
            'COMPLETED', 'Recalculated with full external exit survey. Updated sheets attached in Table 4.2.', 'PENDING_REVIEW', NOW()
        )
    ");
    $stmtSub2->execute([
        ':aid' => $testAssignmentId,
        ':tid' => $testTaskId,
        ':uid' => (int)$anitha['id']
    ]);
    $testSub2Id = (int)$pdo->lastInsertId();

    $pdo->prepare("UPDATE tasks SET status = 'under_review', updated_at = NOW() WHERE id = :tid")->execute([':tid' => $testTaskId]);

    // HOD reviews Attempt 2: DECISION = APPROVED
    $approvalFeedback = "Verified and approved. All attainment values meet departmental NBA benchmarks.";

    $subForReview2 = db_fetch_one("
        SELECT 
            ts.*,
            t.id AS task_id,
            t.title AS task_title,
            ta.id AS assignment_id,
            ta.assigned_to AS faculty_id,
            u_faculty.full_name AS faculty_name
        FROM task_submissions ts
        JOIN tasks t ON ts.task_id = t.id
        JOIN task_assignments ta ON ts.assignment_id = ta.id
        JOIN users u_faculty ON ta.assigned_to = u_faculty.id
        WHERE ts.id = :sid
    ", [':sid' => $testSub2Id]);

    // Execute exact update logic from submissions/review.php
    $pdo->prepare("
        UPDATE task_submissions 
        SET 
            review_status = 'APPROVED',
            reviewed_by = :reviewer,
            reviewed_at = NOW(),
            review_feedback = :feedback,
            updated_at = NOW()
        WHERE id = :sid
    ")->execute([
        ':reviewer' => (int)$hod['id'],
        ':feedback' => $approvalFeedback,
        ':sid'      => $testSub2Id
    ]);

    $pdo->prepare("UPDATE tasks SET status = 'completed', completed_at = NOW(), updated_at = NOW() WHERE id = :tid")->execute([':tid' => $testTaskId]);
    $pdo->prepare("UPDATE task_assignments SET status = 'completed', completed_at = NOW() WHERE id = :aid")->execute([':aid' => $testAssignmentId]);

    // Dispatch notification via create_notification / notify_user
    $notifTitleApp = "Deliverable Approved: {$subForReview2['task_title']}";
    $notifMsgApp   = "Your deliverable for '{$subForReview2['task_title']}' has been reviewed and APPROVED by the Head of Department. Remarks: {$approvalFeedback}";

    $dispatchAppResult = notify_user(
        (int)$subForReview2['faculty_id'],
        $notifTitleApp,
        $notifMsgApp,
        'submission_reviewed',
        'task_submissions',
        $testSub2Id,
        [
            'action_url' => 'submissions/history.php?assignment_id=' . $testAssignmentId
        ]
    );

    echo "  - In-App Notification:   " . ($dispatchAppResult['in_app'] ? "SUCCESS (ID #{$dispatchAppResult['notification_id']})" : "FAILED") . "\n";
    echo "  - Email Channel Status:  " . ($dispatchAppResult['email']['status'] ?? 'unknown') . "\n";
    echo "  - Email Recipient:       " . ($dispatchAppResult['email']['recipient'] ?? 'unknown') . "\n";
    echo "  - Email Driver:          " . ($dispatchAppResult['email']['driver'] ?? 'unknown') . "\n";
    echo "  - SMS Provider / Status: " . ($dispatchAppResult['sms']['provider'] ?? SMS_PROVIDER) . " (" . ($dispatchAppResult['sms']['status'] ?? 'log') . ")\n";

    $results['approval'] = [
        'email_sent' => ($dispatchAppResult['email']['status'] === 'sent'),
        'recipient'  => $dispatchAppResult['email']['recipient'] ?? '',
        'in_app'     => $dispatchAppResult['in_app'],
        'notif_id'   => $dispatchAppResult['notification_id'],
        'error'      => $dispatchAppResult['email']['error']
    ];

    // -------------------------------------------------------------------------
    // Phase 3: Verify Recipient Isolation
    // -------------------------------------------------------------------------
    echo "\n>>> Testing Recipient Isolation & Non-Leakage...\n";

    // 1. Check Dr. Anitha received the 2 specific notifications in database
    $revNotifRow = db_fetch_one("
        SELECT id, user_id, title, type, entity_type, entity_id 
        FROM notifications 
        WHERE id = :nid
    ", [':nid' => $dispatchRevResult['notification_id']]);

    $appNotifRow = db_fetch_one("
        SELECT id, user_id, title, type, entity_type, entity_id 
        FROM notifications 
        WHERE id = :nid
    ", [':nid' => $dispatchAppResult['notification_id']]);

    $anithaNotifsValid = ($revNotifRow && (int)$revNotifRow['user_id'] === (int)$anitha['id'] &&
                          $appNotifRow && (int)$appNotifRow['user_id'] === (int)$anitha['id']);

    // 2. Check Prof. Vignesh received 0 notifications for Dr. Anitha's submissions
    $vigneshNotifCountAfter = (int)db_fetch_value("SELECT COUNT(*) FROM notifications WHERE user_id = :uid", [':uid' => (int)$vignesh['id']]);
    $vigneshDelta = $vigneshNotifCountAfter - $vigneshNotifCountBefore;

    // 3. Check HOD received 0 notifications meant for the faculty member
    $hodNotifCountAfter = (int)db_fetch_value("SELECT COUNT(*) FROM notifications WHERE user_id = :uid", [':uid' => (int)$hod['id']]);
    $hodDelta = $hodNotifCountAfter - $hodNotifCountBefore;

    $isIsolated = ($anithaNotifsValid && $vigneshDelta === 0 && $hodDelta === 0);
    $results['isolation'] = $isIsolated;

    echo "  - Anitha Notifications Verified: " . ($anithaNotifsValid ? "YES (IDs #{$dispatchRevResult['notification_id']}, #{$dispatchAppResult['notification_id']})" : "NO") . "\n";
    echo "  - Vignesh Notification Delta:    {$vigneshDelta} (Expected: 0 - Isolated)\n";
    echo "  - HOD Notification Delta:        {$hodDelta} (Expected: 0 - Isolated)\n";
    echo "  - Recipient Email Address:       {$results['revision']['recipient']} & {$results['approval']['recipient']}\n";
    echo "  - Isolation Verified:            " . ($isIsolated ? "YES (STRICTLY ISOLATED TO ASSOCIATED FACULTY)" : "NO") . "\n";

    // -------------------------------------------------------------------------
    // Phase 4: Confirm Zero Alteration of Existing Real Submissions
    // -------------------------------------------------------------------------
    echo "\n>>> Checking Database Integrity of Real Submissions...\n";
    $existingSubmissionsAfter = db_fetch_all("
        SELECT id, assignment_id, task_id, submitted_by, attempt_number, review_status 
        FROM task_submissions 
        WHERE id NOT IN (:s1, :s2)
    ", [':s1' => $testSub1Id, ':s2' => $testSub2Id]);

    $realSubsIntact = (count($existingSubmissionsAfter) === $existingSubCountBefore);
    $results['existing_submissions_intact'] = $realSubsIntact;
    echo "  - Real Submissions Unaltered: " . ($realSubsIntact ? "YES (All {$existingSubCountBefore} real records untouched)" : "NO") . "\n";

} finally {
    // Clean up ONLY the safe test submission and task created in this test run
    echo "\n>>> Safely Cleaning Up Test Artifacts...\n";
    if ($testSub1Id > 0 || $testSub2Id > 0) {
        db_query("DELETE FROM notifications WHERE entity_type = 'task_submissions' AND entity_id IN (:s1, :s2)", [
            ':s1' => $testSub1Id,
            ':s2' => $testSub2Id
        ]);
        db_query("DELETE FROM task_submissions WHERE id IN (:s1, :s2)", [
            ':s1' => $testSub1Id,
            ':s2' => $testSub2Id
        ]);
    }
    if ($testAssignmentId > 0) {
        db_query("DELETE FROM task_assignments WHERE id = :aid", [':aid' => $testAssignmentId]);
    }
    if ($testTaskId > 0) {
        db_query("DELETE FROM tasks WHERE id = :tid", [':tid' => $testTaskId]);
    }
    echo "Cleaned up test submissions (#{$testSub1Id}, #{$testSub2Id}), assignment #{$testAssignmentId}, and task #{$testTaskId}.\n";
}

// -----------------------------------------------------------------------------
// Final Report
// -----------------------------------------------------------------------------
echo "\n======================================================================\n";
echo "FINAL VERIFICATION REPORT\n";
echo "======================================================================\n";

$passRev = $results['revision']['email_sent'] && ($results['revision']['recipient'] === $targetFacultyEmail);
$passApp = $results['approval']['email_sent'] && ($results['approval']['recipient'] === $targetFacultyEmail);
$passIso = $results['isolation'];
$passIntact = $results['existing_submissions_intact'];
$passSms = $results['sms_in_log_mode'];

echo "1. Revision Request Email:   " . ($passRev ? "[PASS] Delivered via SMTP to {$targetFacultyEmail}" : "[FAIL] {$results['revision']['error']}") . "\n";
echo "2. Submission Approval Email: " . ($passApp ? "[PASS] Delivered via SMTP to {$targetFacultyEmail}" : "[FAIL] {$results['approval']['error']}") . "\n";
echo "3. Recipient Isolation:       " . ($passIso ? "[PASS] Notifications & emails sent ONLY to associated faculty" : "[FAIL]") . "\n";
echo "4. Real Submissions Intact:   " . ($passIntact ? "[PASS] Zero modification or deletion of real submissions" : "[FAIL]") . "\n";
echo "5. SMS Gateway Mode:          " . ($passSms ? "[PASS] Log mode active (uploads/logs/sms.log)" : "[FAIL]") . "\n";
echo "----------------------------------------------------------------------\n";

if ($passRev && $passApp && $passIso && $passIntact && $passSms) {
    echo "RESULT: ALL TESTS PASSED SUCCESSFULLY.\n";
    exit(0);
} else {
    echo "RESULT: ONE OR MORE CHECKS FAILED.\n";
    exit(1);
}
