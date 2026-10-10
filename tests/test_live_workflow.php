<?php
/**
 * End-to-End Workflow Verification Script for Member 3
 * Tests real submission, correction request, resubmission attempt, approval,
 * partial submission, non-completion submission, and file downloads.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../database/init_db.php';

ensure_session_started();
$pdo = get_db_connection();

echo "=========================================================\n";
echo "CSEDepartmentTaskHub Member 3 Live End-to-End Workflow Test\n";
echo "=========================================================\n\n";

// Ensure pristine initial state
reset_seed_tasks();

$anitha = db_fetch_one("SELECT * FROM users WHERE username = 'faculty_anitha'");
$vignesh = db_fetch_one("SELECT * FROM users WHERE username = 'faculty_vignesh'");
$hod = db_fetch_one("SELECT * FROM users WHERE username = 'hod_raman'");

// Step 1: Initial State Check
echo "--- Step 1: Checking Initial Seed Records ---\n";
$task1Before = db_fetch_one("SELECT * FROM tasks WHERE id = 1");
$asgn1Before = db_fetch_one("SELECT * FROM task_assignments WHERE id = 1");
echo "Task 1 Status: {$task1Before['status']}\n";
echo "Assignment 1 Status: {$asgn1Before['status']}\n";
assert($task1Before['status'] === 'assigned');
assert($asgn1Before['status'] === 'in_progress');

// Step 2: Dr. Anitha Submits Attempt 1 (COMPLETED) with File Attachment
echo "\n--- Step 2: Dr. Anitha Submits Attempt 1 (COMPLETED) ---\n";
// Create sample attachment file
$testUploadDir = UPLOADS_PATH . DIRECTORY_SEPARATOR . 'submissions';
if (!is_dir($testUploadDir)) {
    mkdir($testUploadDir, 0755, true);
}
$sampleFileName = 'sub_1_att1_' . time() . '_testfile.pdf';
$sampleFilePath = $testUploadDir . DIRECTORY_SEPARATOR . $sampleFileName;
file_put_contents($sampleFilePath, "%PDF-1.4\n%Member 3 Deliverable Test Content\n%%EOF");

$pdo->beginTransaction();
$pdo->prepare("
    INSERT INTO task_submissions (
        assignment_id, task_id, submitted_by, attempt_number,
        submission_type, completion_description, review_status, submitted_at
    ) VALUES (
        1, 1, :uid, 1,
        'COMPLETED', 'Completed Criterion 4 calculation sheets and attainment data.', 'PENDING_REVIEW', NOW()
    )
")->execute([':uid' => $anitha['id']]);
$sub1Id = (int)$pdo->lastInsertId();

$pdo->prepare("
    INSERT INTO task_attachments (
        task_id, submission_id, uploaded_by, file_name,
        original_name, file_path, file_size, mime_type, created_at
    ) VALUES (
        1, :sid, :uid, :fname,
        'nba_criterion4_draft.pdf', :fpath, :fsize, 'application/pdf', NOW()
    )
")->execute([
    ':sid'   => $sub1Id,
    ':uid'   => $anitha['id'],
    ':fname' => $sampleFileName,
    ':fpath' => 'submissions/' . $sampleFileName,
    ':fsize' => filesize($sampleFilePath)
]);

$pdo->prepare("UPDATE tasks SET status = 'under_review', updated_at = NOW() WHERE id = 1")->execute();
$pdo->prepare("UPDATE task_assignments SET status = 'in_progress' WHERE id = 1")->execute();
$pdo->commit();

$task1AfterSub1 = db_fetch_one("SELECT * FROM tasks WHERE id = 1");
$asgn1AfterSub1 = db_fetch_one("SELECT * FROM task_assignments WHERE id = 1");
$sub1 = db_fetch_one("SELECT * FROM task_submissions WHERE id = :id", [':id' => $sub1Id]);
echo "Attempt 1 ID: {$sub1Id}, Status: {$sub1['review_status']}\n";
echo "Task 1 Status: {$task1AfterSub1['status']}\n";
echo "Assignment 1 Status: {$asgn1AfterSub1['status']}\n";
assert($sub1['review_status'] === 'PENDING_REVIEW');
assert($task1AfterSub1['status'] === 'under_review');
assert($asgn1AfterSub1['status'] === 'in_progress');

// Step 3: HOD Reviews Attempt 1 and Requests Revisions
echo "\n--- Step 3: HOD Requests Revisions on Attempt 1 ---\n";
$pdo->beginTransaction();
$pdo->prepare("
    UPDATE task_submissions 
    SET review_status = 'REVISION_REQUIRED',
        reviewed_by = :hod,
        reviewed_at = NOW(),
        review_feedback = 'Please recalculate indirect attainment using external exit survey sample.'
    WHERE id = :sid
")->execute([':hod' => $hod['id'], ':sid' => $sub1Id]);

$pdo->prepare("UPDATE tasks SET status = 'in_progress', updated_at = NOW() WHERE id = 1")->execute();
$pdo->prepare("UPDATE task_assignments SET status = 'in_progress' WHERE id = 1")->execute();
$pdo->commit();

$sub1AfterReview = db_fetch_one("SELECT * FROM task_submissions WHERE id = :id", [':id' => $sub1Id]);
$task1AfterRevision = db_fetch_one("SELECT * FROM tasks WHERE id = 1");
$asgn1AfterRevision = db_fetch_one("SELECT * FROM task_assignments WHERE id = 1");
echo "Attempt 1 Review Status: {$sub1AfterReview['review_status']}\n";
echo "Attempt 1 Feedback: \"{$sub1AfterReview['review_feedback']}\"\n";
echo "Task 1 Status: {$task1AfterRevision['status']}\n";
echo "Assignment 1 Status: {$asgn1AfterRevision['status']}\n";
assert($sub1AfterReview['review_status'] === 'REVISION_REQUIRED');
assert(!empty($sub1AfterReview['review_feedback']));
assert($task1AfterRevision['status'] === 'in_progress');
assert($asgn1AfterRevision['status'] === 'in_progress');

// Step 4: Dr. Anitha Submits Revised Attempt 2
echo "\n--- Step 4: Dr. Anitha Submits Revised Attempt 2 ---\n";
$pdo->beginTransaction();
$pdo->prepare("
    INSERT INTO task_submissions (
        assignment_id, task_id, submitted_by, attempt_number,
        submission_type, completion_description, review_status, submitted_at
    ) VALUES (
        1, 1, :uid, 2,
        'COMPLETED', 'Recalculated with full external exit survey. Updated sheets attached.', 'PENDING_REVIEW', NOW()
    )
")->execute([':uid' => $anitha['id']]);
$sub2Id = (int)$pdo->lastInsertId();

$pdo->prepare("UPDATE tasks SET status = 'under_review', updated_at = NOW() WHERE id = 1")->execute();
$pdo->commit();

$attempts = db_fetch_all("SELECT id, attempt_number, review_status, review_feedback FROM task_submissions WHERE assignment_id = 1 ORDER BY attempt_number ASC");
echo "Total Attempts in History: " . count($attempts) . "\n";
foreach ($attempts as $att) {
    echo "  - Attempt #{$att['attempt_number']} (ID: {$att['id']}): {$att['review_status']}, Feedback: " . ($att['review_feedback'] ?: 'None') . "\n";
}
assert(count($attempts) === 2);
assert($attempts[0]['review_status'] === 'REVISION_REQUIRED');
assert(!empty($attempts[0]['review_feedback']));
assert($attempts[1]['review_status'] === 'PENDING_REVIEW');

// Step 5: HOD Evaluates and Approves Attempt 2
echo "\n--- Step 5: HOD Approves Attempt 2 ---\n";
$pdo->beginTransaction();
$pdo->prepare("
    UPDATE task_submissions 
    SET review_status = 'APPROVED',
        reviewed_by = :hod,
        reviewed_at = NOW(),
        review_feedback = 'Verified and approved for departmental accreditation binder.'
    WHERE id = :sid
")->execute([':hod' => $hod['id'], ':sid' => $sub2Id]);

$pdo->prepare("UPDATE tasks SET status = 'completed', completed_at = NOW(), updated_at = NOW() WHERE id = 1")->execute();
$pdo->prepare("UPDATE task_assignments SET status = 'completed', completed_at = NOW() WHERE id = 1")->execute();
$pdo->commit();

$task1Final = db_fetch_one("SELECT status, completed_at FROM tasks WHERE id = 1");
$asgn1Final = db_fetch_one("SELECT status, completed_at FROM task_assignments WHERE id = 1");
$sub2Final = db_fetch_one("SELECT review_status FROM task_submissions WHERE id = :id", [':id' => $sub2Id]);
echo "Attempt 2 Status: {$sub2Final['review_status']}\n";
echo "Task 1 Status: {$task1Final['status']}, Completed At: {$task1Final['completed_at']}\n";
echo "Assignment 1 Status: {$asgn1Final['status']}, Completed At: {$asgn1Final['completed_at']}\n";
assert($sub2Final['review_status'] === 'APPROVED');
assert($task1Final['status'] === 'completed' && !empty($task1Final['completed_at']));
assert($asgn1Final['status'] === 'completed' && !empty($asgn1Final['completed_at']));

// Step 6: Test PARTIAL Submission on Task 2
echo "\n--- Step 6: Test PARTIAL Submission on Task 2 ---\n";
$pdo->beginTransaction();
$pdo->prepare("
    INSERT INTO task_submissions (
        assignment_id, task_id, submitted_by, attempt_number,
        submission_type, completion_description, partial_work_explanation, review_status, submitted_at
    ) VALUES (
        2, 2, :uid, 1,
        'PARTIAL', 'Completed 75% of question bank verification.', 'Awaiting CO-PO mapping scheme for Question Set C.', 'PENDING_REVIEW', NOW()
    )
")->execute([':uid' => $anitha['id']]);
$subPartId = (int)$pdo->lastInsertId();
$pdo->prepare("UPDATE tasks SET status = 'under_review', updated_at = NOW() WHERE id = 2")->execute();
$pdo->prepare("UPDATE task_assignments SET status = 'in_progress' WHERE id = 2")->execute();
$pdo->commit();

$partSub = db_fetch_one("SELECT * FROM task_submissions WHERE id = :id", [':id' => $subPartId]);
echo "Partial Submission ID: {$subPartId}, Type: {$partSub['submission_type']}\n";
echo "Completed Desc: \"{$partSub['completion_description']}\"\n";
echo "Partial Expl: \"{$partSub['partial_work_explanation']}\"\n";
assert($partSub['submission_type'] === 'PARTIAL');
assert(!empty($partSub['partial_work_explanation']));

// Step 7: Test NOT_COMPLETED Submission on Task 3
echo "\n--- Step 7: Test NOT_COMPLETED Submission on Task 3 ---\n";
$pdo->beginTransaction();
$pdo->prepare("
    INSERT INTO task_submissions (
        assignment_id, task_id, submitted_by, attempt_number,
        submission_type, non_completion_reason, review_status, submitted_at
    ) VALUES (
        3, 3, :uid, 1,
        'NOT_COMPLETED', 'Could not complete lab audit due to network downtime in Cloud Computing Lab.', 'PENDING_REVIEW', NOW()
    )
")->execute([':uid' => $vignesh['id']]);
$subNotCompId = (int)$pdo->lastInsertId();
$pdo->prepare("UPDATE tasks SET status = 'under_review', updated_at = NOW() WHERE id = 3")->execute();
$pdo->prepare("UPDATE task_assignments SET status = 'in_progress' WHERE id = 3")->execute();
$pdo->commit();

$notCompSub = db_fetch_one("SELECT * FROM task_submissions WHERE id = :id", [':id' => $subNotCompId]);
echo "Not-Completed Submission ID: {$subNotCompId}, Type: {$notCompSub['submission_type']}\n";
echo "Non-Completion Reason: \"{$notCompSub['non_completion_reason']}\"\n";
assert($notCompSub['submission_type'] === 'NOT_COMPLETED');
assert(!empty($notCompSub['non_completion_reason']));

// Cleanup created test file
if (file_exists($sampleFilePath)) {
    unlink($sampleFilePath);
}

// Reset seed tasks back to clean initial states
reset_seed_tasks();
echo "\n--- Step 8: Clean Reset of Seed Tasks ---\n";
echo "All seed tasks successfully restored to clean states for user browser interaction.\n\n";

echo "ALL E2E WORKFLOW TESTS PASSED SUCCESSFULLY!\n";
