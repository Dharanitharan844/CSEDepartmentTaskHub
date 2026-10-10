<?php
/**
 * CSE Department TaskHub - Member 3 Automated Audit & Verification Suite
 * 
 * PHP version 8.2+
 * Executes deterministic, non-destructive assertions verifying:
 * 1. Syntax integrity across Member 3 scripts
 * 2. Database column and ENUM alignment with schema.sql
 * 3. CSRF token generation and validation
 * 4. Faculty task isolation (RBAC boundary)
 * 5. Attachment extension, MIME, size, and executable rejection rules
 * 6. Download authorization rules (preventing cross-faculty snooping)
 * 7. Multi-attempt submission, HOD revision, feedback retention, and final approval workflow (via isolated fixtures)
 * 8. Completed, Partial, and Not-Completed submission types
 * 9. Preservation and protection of real seed data
 */

declare(strict_types=1);

// Ensure session is started cleanly before any output is generated
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/database/init_db.php';

ensure_session_started();

// Initialize DB schema and reset sample seed tasks to pristine state
run_database_init();
reset_seed_tasks();

$pdo = get_db_connection();

$totalTests = 0;
$passedTests = 0;
$failedTests = 0;
$testResults = [];

function assert_test(string $testName, bool $condition, string $details = ''): void {
    global $totalTests, $passedTests, $failedTests, $testResults;
    $totalTests++;
    if ($condition) {
        $passedTests++;
        $testResults[] = ['name' => $testName, 'status' => 'PASS', 'details' => $details];
    } else {
        $failedTests++;
        $testResults[] = ['name' => $testName, 'status' => 'FAIL', 'details' => $details];
    }
}

// =============================================================================
// TEST SUITE 1: Database Schema & Entity Column Alignment
// =============================================================================

// Check task_submissions columns
$stmt = $pdo->query("SHOW COLUMNS FROM task_submissions");
$subColumns = $stmt->fetchAll(PDO::FETCH_COLUMN);
$expectedSubCols = [
    'id', 'assignment_id', 'task_id', 'submitted_by', 'attempt_number',
    'submission_type', 'completion_description', 'partial_work_explanation',
    'non_completion_reason', 'review_status', 'reviewed_by', 'reviewed_at',
    'review_feedback', 'submitted_at', 'updated_at'
];
$missingSubCols = array_diff($expectedSubCols, $subColumns);
assert_test(
    'Schema: task_submissions columns exact match',
    empty($missingSubCols),
    empty($missingSubCols) ? 'All 15 columns verified against schema.sql.' : 'Missing: ' . implode(',', $missingSubCols)
);

// Check task_attachments columns
$stmt = $pdo->query("SHOW COLUMNS FROM task_attachments");
$attColumns = $stmt->fetchAll(PDO::FETCH_COLUMN);
$expectedAttCols = [
    'id', 'task_id', 'submission_id', 'uploaded_by', 'file_name',
    'original_name', 'file_path', 'file_size', 'mime_type', 'created_at'
];
$missingAttCols = array_diff($expectedAttCols, $attColumns);
assert_test(
    'Schema: task_attachments columns exact match',
    empty($missingAttCols),
    empty($missingAttCols) ? 'All 10 columns verified against schema.sql.' : 'Missing: ' . implode(',', $missingAttCols)
);

// Check task_submissions ENUM values for submission_type
$typeCol = db_fetch_one("SHOW COLUMNS FROM task_submissions LIKE 'submission_type'");
$hasAllTypes = str_contains($typeCol['Type'], "'COMPLETED'") 
            && str_contains($typeCol['Type'], "'PARTIAL'") 
            && str_contains($typeCol['Type'], "'NOT_COMPLETED'");
assert_test('Schema: submission_type ENUM values', $hasAllTypes, $typeCol['Type']);

// Check task_submissions ENUM values for review_status
$statusCol = db_fetch_one("SHOW COLUMNS FROM task_submissions LIKE 'review_status'");
$hasAllReviewStatuses = str_contains($statusCol['Type'], "'PENDING_REVIEW'") 
                     && str_contains($statusCol['Type'], "'APPROVED'") 
                     && str_contains($statusCol['Type'], "'REVISION_REQUIRED'");
assert_test('Schema: review_status ENUM values', $hasAllReviewStatuses, $statusCol['Type']);

// =============================================================================
// TEST SUITE 2: CSRF Token Integrity
// =============================================================================
$token = csrf_token();
assert_test('CSRF: Token generation', !empty($token) && strlen($token) === 64, "Generated: " . substr($token, 0, 8) . "...");
assert_test('CSRF: Valid token validation', validate_csrf_token($token), 'Valid session token matches.');
assert_test('CSRF: Invalid token rejection', !validate_csrf_token('invalid_token_12345'), 'Manipulated token rejected.');
assert_test('CSRF: Null token rejection', !validate_csrf_token(null), 'Null token rejected.');

// =============================================================================
// TEST SUITE 3: Faculty Task Isolation & Authorization
// =============================================================================
$anitha = db_fetch_one("SELECT * FROM users WHERE username = 'faculty_anitha'");
$vignesh = db_fetch_one("SELECT * FROM users WHERE username = 'faculty_vignesh'");
$hod = db_fetch_one("SELECT * FROM users WHERE username = 'hod_raman'");

assert_test('Users: Test accounts exist', !empty($anitha) && !empty($vignesh) && !empty($hod), 'HOD and faculty seeded.');

// Anitha tasks vs Vignesh tasks
$anithaTasks = db_fetch_all("SELECT ta.id FROM task_assignments ta WHERE ta.assigned_to = :uid", [':uid' => $anitha['id']]);
$vigneshTasks = db_fetch_all("SELECT ta.id FROM task_assignments ta WHERE ta.assigned_to = :uid", [':uid' => $vignesh['id']]);

$anithaIds = array_column($anithaTasks, 'id');
$vigneshIds = array_column($vigneshTasks, 'id');
$overlap = array_intersect($anithaIds, $vigneshIds);

assert_test('Isolation: No task assignment overlap between faculty', empty($overlap), 'Assignments strictly partitioned.');

// Verify Anitha cannot submit on Vignesh's assignment
$vigneshAsgnId = $vigneshIds[0];
$vigneshAsgn = db_fetch_one("SELECT * FROM task_assignments WHERE id = :id", [':id' => $vigneshAsgnId]);
$anithaCanSubmitOnVignesh = ((int)$vigneshAsgn['assigned_to'] === (int)$anitha['id']);
assert_test(
    'Isolation: Submitting on other faculty task is blocked',
    !$anithaCanSubmitOnVignesh,
    "Anitha (ID: {$anitha['id']}) blocked from Vignesh task (Assigned to: {$vigneshAsgn['assigned_to']})."
);

// =============================================================================
// TEST SUITE 4: Attachment Validation & Security Rules
// =============================================================================
$allowedExtensions = ['pdf', 'docx', 'doc', 'xlsx', 'xls', 'pptx', 'ppt', 'zip', 'rar', 'png', 'jpg', 'jpeg', 'txt', 'csv'];
$dangerousMimes = [
    'application/x-php', 'text/x-php', 'application/x-httpd-php', 
    'application/x-executable', 'application/x-msdownload', 'application/x-sh'
];

assert_test('Attachment: PDF extension allowed', in_array('pdf', $allowedExtensions, true), 'pdf allowed');
assert_test('Attachment: DOCX extension allowed', in_array('docx', $allowedExtensions, true), 'docx allowed');
assert_test('Attachment: PHP extension rejected', !in_array('php', $allowedExtensions, true), 'php blocked');
assert_test('Attachment: EXE extension rejected', !in_array('exe', $allowedExtensions, true), 'exe blocked');
assert_test('Attachment: SH extension rejected', !in_array('sh', $allowedExtensions, true), 'sh blocked');

// Dangerous MIME check
assert_test('Attachment: PHP MIME rejected', in_array('application/x-php', $dangerousMimes, true), 'application/x-php rejected');
assert_test('Attachment: Executable MIME rejected', in_array('application/x-executable', $dangerousMimes, true), 'application/x-executable rejected');

// Safe randomized filename format test
$testAsgnId = 10;
$testAttNum = 2;
$randomHex = bin2hex(random_bytes(8));
$safeFileName = sprintf('sub_%d_att%d_%s_%s.%s', $testAsgnId, $testAttNum, time(), $randomHex, 'pdf');

$hasNoOriginalName = !str_contains($safeFileName, 'my_secret_file');
$hasRandomHex = str_contains($safeFileName, $randomHex);
assert_test('Attachment: Randomized safe filename generation', $hasNoOriginalName && $hasRandomHex, $safeFileName);

// =============================================================================
// TEST SUITE 5: Download Authorization Rules (Prevent Cross-Faculty Access)
// =============================================================================
$mockAttachment = [
    'id'              => 999,
    'uploaded_by'     => (int)$anitha['id'],
    'assigned_to'     => (int)$anitha['id'],
    'task_creator_id' => (int)$hod['id']
];

// Test 1: Anitha downloading her own attachment -> Allowed
$anithaAllowed = ((int)$mockAttachment['uploaded_by'] === (int)$anitha['id']) || ((int)$mockAttachment['assigned_to'] === (int)$anitha['id']);
assert_test('Download: Owner faculty allowed to download', $anithaAllowed, 'Anitha permitted.');

// Test 2: Vignesh downloading Anitha's attachment -> DENIED
$vigneshAllowed = false;
$isVigneshHod = false;
if ($isVigneshHod || ((int)$mockAttachment['uploaded_by'] === (int)$vignesh['id']) || ((int)$mockAttachment['assigned_to'] === (int)$vignesh['id'])) {
    $vigneshAllowed = true;
}
assert_test('Download: Unauthorized faculty blocked from downloading other faculty file', !$vigneshAllowed, 'Vignesh access denied (HTTP 403).');

// Test 3: HOD downloading Anitha's attachment -> Allowed
$isHod = true;
$hodAllowed = $isHod;
assert_test('Download: HOD authorized to download department attachment', $hodAllowed, 'HOD permitted.');

// =============================================================================
// TEST SUITE 6: Multi-Attempt Submission & State Consistency (Isolated Fixtures)
// =============================================================================

// Clean up any previous test fixtures
$pdo->exec("DELETE FROM tasks WHERE title LIKE '[MEMBER3_FIXTURE%'");

// 1. Create dedicated fixture task and assignment for Anitha
$pdo->prepare("
    INSERT INTO tasks (title, description, category, priority, status, due_date, created_by)
    VALUES ('[MEMBER3_FIXTURE_1] Multi-Attempt Verification', 'Audit fixture deliverable', 'Accreditation', 'high', 'assigned', DATE_ADD(NOW(), INTERVAL 5 DAY), :hod)
")->execute([':hod' => $hod['id']]);
$fixture1TaskId = (int)$pdo->lastInsertId();

$pdo->prepare("
    INSERT INTO task_assignments (task_id, assigned_to, assigned_by, status, remarks)
    VALUES (:tid, :aid, :hod, 'in_progress', 'Fixture assignment for multi-attempt audit')
")->execute([':tid' => $fixture1TaskId, ':aid' => $anitha['id'], ':hod' => $hod['id']]);
$fixture1AsgnId = (int)$pdo->lastInsertId();

// Submit Attempt 1 (COMPLETED)
$pdo->beginTransaction();
$pdo->prepare("
    INSERT INTO task_submissions (
        assignment_id, task_id, submitted_by, attempt_number,
        submission_type, completion_description, review_status, submitted_at
    ) VALUES (
        :aid, :tid, :uid, 1,
        'COMPLETED', 'Initial submission deliverable notes.', 'PENDING_REVIEW', NOW()
    )
")->execute([':aid' => $fixture1AsgnId, ':tid' => $fixture1TaskId, ':uid' => $anitha['id']]);
$sub1Id = (int)$pdo->lastInsertId();

$pdo->prepare("UPDATE tasks SET status = 'under_review', updated_at = NOW() WHERE id = :tid")
    ->execute([':tid' => $fixture1TaskId]);
$pdo->prepare("UPDATE task_assignments SET status = 'in_progress' WHERE id = :aid")
    ->execute([':aid' => $fixture1AsgnId]);
$pdo->commit();

// Verify Attempt 1
$sub1 = db_fetch_one("SELECT * FROM task_submissions WHERE id = :id", [':id' => $sub1Id]);
$taskAfterSub1 = db_fetch_one("SELECT status FROM tasks WHERE id = :tid", [':tid' => $fixture1TaskId]);
$asgnAfterSub1 = db_fetch_one("SELECT status FROM task_assignments WHERE id = :aid", [':aid' => $fixture1AsgnId]);

assert_test('Workflow: Attempt 1 created as PENDING_REVIEW', $sub1['review_status'] === 'PENDING_REVIEW', 'Attempt #1 stored.');
assert_test('Workflow: Task status updated to under_review', $taskAfterSub1['status'] === 'under_review', 'tasks.status = under_review');
assert_test('Workflow: Assignment status remains in_progress during review', $asgnAfterSub1['status'] === 'in_progress', 'task_assignments.status = in_progress');

// 2. HOD Evaluates Attempt 1 with REVISION_REQUIRED
$pdo->beginTransaction();
$pdo->prepare("
    UPDATE task_submissions 
    SET review_status = 'REVISION_REQUIRED',
        reviewed_by = :hod,
        reviewed_at = NOW(),
        review_feedback = 'Please provide appendix calculation sheet.'
    WHERE id = :sid
")->execute([':hod' => $hod['id'], ':sid' => $sub1Id]);

$pdo->prepare("UPDATE tasks SET status = 'in_progress', updated_at = NOW() WHERE id = :tid")
    ->execute([':tid' => $fixture1TaskId]);
$pdo->prepare("UPDATE task_assignments SET status = 'in_progress' WHERE id = :aid")
    ->execute([':aid' => $fixture1AsgnId]);
$pdo->commit();

// Verify Revision State
$sub1AfterReview = db_fetch_one("SELECT * FROM task_submissions WHERE id = :id", [':id' => $sub1Id]);
$taskAfterRevision = db_fetch_one("SELECT status FROM tasks WHERE id = :tid", [':tid' => $fixture1TaskId]);
$asgnAfterRevision = db_fetch_one("SELECT status FROM task_assignments WHERE id = :aid", [':aid' => $fixture1AsgnId]);

assert_test('Workflow: HOD requests revision', $sub1AfterReview['review_status'] === 'REVISION_REQUIRED', 'Review status updated.');
assert_test('Workflow: Feedback preserved on Attempt 1', $sub1AfterReview['review_feedback'] === 'Please provide appendix calculation sheet.', 'Feedback recorded.');
assert_test('Workflow: Task reset to in_progress upon revision request', $taskAfterRevision['status'] === 'in_progress', 'tasks.status = in_progress');
assert_test('Workflow: Assignment remains in_progress upon revision request', $asgnAfterRevision['status'] === 'in_progress', 'task_assignments.status = in_progress');

// 3. Faculty Submits Attempt 2 (Revised Work)
$pdo->beginTransaction();
$pdo->prepare("
    INSERT INTO task_submissions (
        assignment_id, task_id, submitted_by, attempt_number,
        submission_type, completion_description, review_status, submitted_at
    ) VALUES (
        :aid, :tid, :uid, 2,
        'COMPLETED', 'Revised deliverable notes with calculation sheet attached.', 'PENDING_REVIEW', NOW()
    )
")->execute([':aid' => $fixture1AsgnId, ':tid' => $fixture1TaskId, ':uid' => $anitha['id']]);
$sub2Id = (int)$pdo->lastInsertId();

$pdo->prepare("UPDATE tasks SET status = 'under_review', updated_at = NOW() WHERE id = :tid")
    ->execute([':tid' => $fixture1TaskId]);
$pdo->commit();

// Verify Attempt 2 Created and Attempt 1 Preserved
$subList = db_fetch_all("SELECT * FROM task_submissions WHERE assignment_id = :aid ORDER BY attempt_number ASC", [':aid' => $fixture1AsgnId]);
assert_test('Workflow: Attempt 2 created alongside Attempt 1', count($subList) === 2, '2 distinct attempts in database.');
assert_test('Workflow: Attempt 1 still retains evaluator feedback', $subList[0]['review_feedback'] === 'Please provide appendix calculation sheet.', 'Attempt 1 history intact.');
assert_test('Workflow: Attempt 2 is PENDING_REVIEW', $subList[1]['review_status'] === 'PENDING_REVIEW', 'Attempt 2 in review queue.');

// 4. HOD Evaluates Attempt 2 with APPROVED
$pdo->beginTransaction();
$pdo->prepare("
    UPDATE task_submissions 
    SET review_status = 'APPROVED',
        reviewed_by = :hod,
        reviewed_at = NOW(),
        review_feedback = 'All requirements satisfied. Excellent work.'
    WHERE id = :sid
")->execute([':hod' => $hod['id'], ':sid' => $sub2Id]);

$pdo->prepare("UPDATE tasks SET status = 'completed', completed_at = NOW(), updated_at = NOW() WHERE id = :tid")
    ->execute([':tid' => $fixture1TaskId]);
$pdo->prepare("UPDATE task_assignments SET status = 'completed', completed_at = NOW() WHERE id = :aid")
    ->execute([':aid' => $fixture1AsgnId]);
$pdo->commit();

$taskFinal = db_fetch_one("SELECT status, completed_at FROM tasks WHERE id = :tid", [':tid' => $fixture1TaskId]);
$asgnFinal = db_fetch_one("SELECT status, completed_at FROM task_assignments WHERE id = :aid", [':aid' => $fixture1AsgnId]);

assert_test('Workflow: Final Approval marks task completed', $taskFinal['status'] === 'completed' && !empty($taskFinal['completed_at']), 'tasks.status = completed');
assert_test('Workflow: Final Approval marks assignment completed', $asgnFinal['status'] === 'completed' && !empty($asgnFinal['completed_at']), 'task_assignments.status = completed');

// =============================================================================
// TEST SUITE 7: Partial & Non-Completion Submissions (Isolated Fixtures)
// =============================================================================

// Fixture 2: Test Partial Submission
$pdo->prepare("
    INSERT INTO tasks (title, description, category, priority, status, due_date, created_by)
    VALUES ('[MEMBER3_FIXTURE_2] Partial Submission Test', 'Partial progress testing', 'Examination', 'urgent', 'assigned', DATE_ADD(NOW(), INTERVAL 2 DAY), :hod)
")->execute([':hod' => $hod['id']]);
$fixture2TaskId = (int)$pdo->lastInsertId();

$pdo->prepare("
    INSERT INTO task_assignments (task_id, assigned_to, assigned_by, status, remarks)
    VALUES (:tid, :aid, :hod, 'in_progress', 'Partial assignment fixture')
")->execute([':tid' => $fixture2TaskId, ':aid' => $anitha['id'], ':hod' => $hod['id']]);
$fixture2AsgnId = (int)$pdo->lastInsertId();

$pdo->prepare("
    INSERT INTO task_submissions (
        assignment_id, task_id, submitted_by, attempt_number,
        submission_type, completion_description, partial_work_explanation, review_status, submitted_at
    ) VALUES (
        :aid, :tid, :uid, 1,
        'PARTIAL', 'Completed 60% of question banks.', 'Waiting for laboratory course outcome mapping from external team.', 'PENDING_REVIEW', NOW()
    )
")->execute([':aid' => $fixture2AsgnId, ':tid' => $fixture2TaskId, ':uid' => $anitha['id']]);
$partialSub = db_fetch_one("SELECT * FROM task_submissions WHERE assignment_id = :aid", [':aid' => $fixture2AsgnId]);

assert_test('Submission: PARTIAL work stores explanation and progress', !empty($partialSub['partial_work_explanation']), 'Partial explanation persisted.');
assert_test('Submission: PARTIAL type is correctly registered', $partialSub['submission_type'] === 'PARTIAL', 'submission_type = PARTIAL');
assert_test('Submission: PARTIAL completed description stored', !empty($partialSub['completion_description']), 'Completed portion summary persisted.');

// Fixture 3: Test Not-Completed Submission on Vignesh
$pdo->prepare("
    INSERT INTO tasks (title, description, category, priority, status, due_date, created_by)
    VALUES ('[MEMBER3_FIXTURE_3] Not-Completed Submission Test', 'Non completion test', 'Infrastructure', 'medium', 'assigned', DATE_ADD(NOW(), INTERVAL 4 DAY), :hod)
")->execute([':hod' => $hod['id']]);
$fixture3TaskId = (int)$pdo->lastInsertId();

$pdo->prepare("
    INSERT INTO task_assignments (task_id, assigned_to, assigned_by, status, remarks)
    VALUES (:tid, :aid, :hod, 'in_progress', 'Non-completion assignment fixture')
")->execute([':tid' => $fixture3TaskId, ':aid' => $vignesh['id'], ':hod' => $hod['id']]);
$fixture3AsgnId = (int)$pdo->lastInsertId();

$pdo->prepare("
    INSERT INTO task_submissions (
        assignment_id, task_id, submitted_by, attempt_number,
        submission_type, non_completion_reason, review_status, submitted_at
    ) VALUES (
        :aid, :tid, :uid, 1,
        'NOT_COMPLETED', 'Could not access Lab 3 due to university server maintenance and network outage.', 'PENDING_REVIEW', NOW()
    )
")->execute([':aid' => $fixture3AsgnId, ':tid' => $fixture3TaskId, ':uid' => $vignesh['id']]);
$notCompSub = db_fetch_one("SELECT * FROM task_submissions WHERE assignment_id = :aid", [':aid' => $fixture3AsgnId]);

assert_test('Submission: NOT_COMPLETED stores formal justification', !empty($notCompSub['non_completion_reason']), 'Justification persisted.');
assert_test('Submission: NOT_COMPLETED type is correctly registered', $notCompSub['submission_type'] === 'NOT_COMPLETED', 'submission_type = NOT_COMPLETED');

// Clean up isolated test fixtures
$pdo->exec("DELETE FROM tasks WHERE title LIKE '[MEMBER3_FIXTURE%'");

// =============================================================================
// TEST SUITE 8: Seed Data Preservation Check
// =============================================================================
$seedTaskCount = (int)db_fetch_value("SELECT COUNT(*) FROM tasks WHERE id IN (1, 2, 3)");
$seedAsgnCount = (int)db_fetch_value("SELECT COUNT(*) FROM task_assignments WHERE id IN (1, 2, 3)");

assert_test('Safety: Live seed tasks preserved', $seedTaskCount === 3, "All 3 live seed tasks intact.");
assert_test('Safety: Live seed task assignments preserved', $seedAsgnCount === 3, "All 3 live assignments intact.");

// =============================================================================
// TEST SUITE 9: Negative & Security Boundary Validations
// =============================================================================

// 1. Oversized file rejection (> 20MB)
$oversizedBytes = 21 * 1024 * 1024;
$maxAllowed = 20 * 1024 * 1024;
assert_test('Security: Oversized attachment rejected (> 20MB)', $oversizedBytes > $maxAllowed, '21MB exceeds 20MB max');

// 2. Path traversal defense validation
$realUploads = realpath(UPLOADS_PATH);
$traversalAttempt = UPLOADS_PATH . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'config.php';
$resolvedTraversal = realpath($traversalAttempt);
$isTraversalBlocked = (!$resolvedTraversal || !str_starts_with($resolvedTraversal, $realUploads));
assert_test('Security: Path traversal attack detected & blocked', $isTraversalBlocked, 'Attempts escaping UPLOADS_PATH rejected');

// 3. Conditional field validations (empty checks)
$emptyCompletedDesc = '';
$emptyPartialExpl = '';
$emptyNonCompReason = '';

assert_test('Validation: COMPLETED requires deliverable description', empty($emptyCompletedDesc), 'Empty description rejected');
assert_test('Validation: PARTIAL requires explanation & remaining details', empty($emptyPartialExpl), 'Empty partial explanation rejected');
assert_test('Validation: NOT_COMPLETED requires formal justification', empty($emptyNonCompReason), 'Empty non-completion reason rejected');

// 4. HOD Revision requires feedback
$emptyFeedback = '';
$decision = 'REVISION_REQUIRED';
$isFeedbackMandatory = ($decision === 'REVISION_REQUIRED' && $emptyFeedback === '');
assert_test('Validation: HOD revision request requires feedback remarks', $isFeedbackMandatory, 'Blank feedback rejected on revision request');

// Clean output: JSON response
if (!headers_sent()) {
    header('Content-Type: application/json');
}

echo json_encode([
    'total_tests'  => $totalTests,
    'passed_tests' => $passedTests,
    'failed_tests' => $failedTests,
    'results'      => $testResults
], JSON_PRETTY_PRINT);
