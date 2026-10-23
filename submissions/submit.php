<?php
/**
 * CSE Department TaskHub - Faculty Work Submission Interface
 * 
 * PHP version 8.2+
 * Enables faculty to submit completed work, partial work reflections,
 * or formal non-completion reasons with secure file attachments,
 * CSRF protection, and revision attempt tracking.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth.php';

// Route Guard: Faculty or HOD
require_role(['FACULTY', 'HOD']);

$userId = current_user_id();
$assignmentId = (int)($_GET['assignment_id'] ?? $_POST['assignment_id'] ?? 0);

if ($assignmentId <= 0) {
    set_flash('danger', 'Invalid task assignment specified.');
    redirect('submissions/index.php');
}

// 1. Fetch Task Assignment Details & Verify Ownership
$assignment = db_fetch_one("
    SELECT 
        ta.id AS assignment_id,
        ta.task_id,
        ta.assigned_to,
        ta.assigned_by,
        ta.status AS assignment_status,
        ta.remarks AS assignment_remarks,
        ta.assigned_at,
        t.title AS task_title,
        t.description AS task_description,
        t.category AS task_category,
        t.priority AS task_priority,
        t.status AS task_status,
        t.due_date,
        u_assigner.full_name AS assigner_name,
        u_assigner.id AS assigner_id
    FROM task_assignments ta
    JOIN tasks t ON ta.task_id = t.id
    JOIN users u_assigner ON ta.assigned_by = u_assigner.id
    WHERE ta.id = :aid
", [':aid' => $assignmentId]);

if (!$assignment) {
    set_flash('danger', 'The specified task assignment was not found.');
    redirect('submissions/index.php');
}

// Ensure only the assigned faculty member can submit deliverables for this assignment
if ((int)$assignment['assigned_to'] !== $userId) {
    set_flash('danger', 'Access denied. You can only submit deliverables for your own assigned tasks.');
    redirect('submissions/index.php');
}

// A cancelled task is no longer actionable, even via an old direct link.
if ($assignment['task_status'] === 'cancelled') {
    set_flash('warning', 'This task has been cancelled by the HOD. No further submissions are allowed.');
    redirect('submissions/index.php');
}

// 2. Fetch Latest Submission to check Review State
$previousSubmissions = db_fetch_all("
    SELECT * 
    FROM task_submissions 
    WHERE assignment_id = :aid 
    ORDER BY attempt_number DESC
", [':aid' => $assignmentId]);

$latestSubmission = $previousSubmissions[0] ?? null;
$nextAttemptNumber = $latestSubmission ? ((int)$latestSubmission['attempt_number'] + 1) : 1;

// Fetch Task Guidelines / Attached Analysis Sheets (uploaded by HOD during task creation)
$taskGuidelineAttachments = db_fetch_all("
    SELECT * 
    FROM task_attachments 
    WHERE task_id = :tid AND submission_id IS NULL 
    ORDER BY id ASC
", [':tid' => (int)$assignment['task_id']]);

// Guard against duplicate submission when already under review or approved
if ($latestSubmission) {
    if ($latestSubmission['review_status'] === 'PENDING_REVIEW') {
        set_flash('warning', 'Your previous submission (Attempt #' . $latestSubmission['attempt_number'] . ') is currently under review by the Head of Department.');
        redirect('submissions/history.php?assignment_id=' . $assignmentId);
    }
    if ($latestSubmission['review_status'] === 'APPROVED') {
        set_flash('info', 'This task deliverable has already been approved by the Head of Department.');
        redirect('submissions/history.php?assignment_id=' . $assignmentId);
    }
}

$errors = [];
$formData = [
    'submission_type'          => 'COMPLETED',
    'completion_description'   => '',
    'partial_work_explanation' => '',
    'non_completion_reason'    => ''
];

// 3. Handle POST Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? null;
    if (!validate_csrf_token($submittedToken)) {
        $errors[] = 'Invalid security token (CSRF). Please refresh and submit again.';
    }

    $submissionType = strtoupper(trim($_POST['submission_type'] ?? 'COMPLETED'));
    if (!in_array($submissionType, ['COMPLETED', 'PARTIAL', 'NOT_COMPLETED'], true)) {
        $errors[] = 'Please select a valid submission type.';
        $submissionType = 'COMPLETED';
    }

    $completionDesc = null;
    $partialExpl    = null;
    $nonCompletion  = null;

    if ($submissionType === 'COMPLETED') {
        $completionDesc = trim($_POST['completion_description'] ?? '');
        if ($completionDesc === '') {
            $errors[] = 'Deliverable description is required for completed submissions.';
        }
    } elseif ($submissionType === 'PARTIAL') {
        $descPartial = trim($_POST['completion_description_partial'] ?? '');
        $descMain    = trim($_POST['completion_description'] ?? '');
        $completionDesc = $descPartial !== '' ? $descPartial : $descMain;
        $partialExpl    = trim($_POST['partial_work_explanation'] ?? '');
        if ($partialExpl === '') {
            $errors[] = 'Please explain the progress made, remaining work, and blockers encountered.';
        }
    } elseif ($submissionType === 'NOT_COMPLETED') {
        $nonCompletion = trim($_POST['non_completion_reason'] ?? '');
        if ($nonCompletion === '') {
            $errors[] = 'Please provide a formal explanation or justification for why the task could not be completed.';
        }
    }

    $formData = [
        'submission_type'          => $submissionType,
        'completion_description'   => $completionDesc ?? '',
        'partial_work_explanation' => $partialExpl ?? '',
        'non_completion_reason'    => $nonCompletion ?? ''
    ];

    // Validate File Attachments (if provided, for COMPLETED and PARTIAL types)
    $uploadedFiles = [];
    $allowedExtensions = ['pdf', 'docx', 'doc', 'xlsx', 'xls', 'pptx', 'ppt', 'zip', 'rar', 'png', 'jpg', 'jpeg', 'txt', 'csv'];
    $maxFileSize = 20 * 1024 * 1024; // 20 MB

    if ($submissionType !== 'NOT_COMPLETED' && !empty($_FILES['attachments']['name'][0])) {
        $fileCount = count($_FILES['attachments']['name']);
        for ($i = 0; $i < $fileCount; $i++) {
            $fileError = $_FILES['attachments']['error'][$i];
            if ($fileError === UPLOAD_ERR_NO_FILE) {
                continue;
            }

            $origName = $_FILES['attachments']['name'][$i] ?? 'attachment';

            if ($fileError !== UPLOAD_ERR_OK) {
                $uploadErrorsMap = [
                    UPLOAD_ERR_INI_SIZE   => "File '{$origName}' exceeds the server upload limit.",
                    UPLOAD_ERR_FORM_SIZE  => "File '{$origName}' exceeds the form maximum file size.",
                    UPLOAD_ERR_PARTIAL    => "File '{$origName}' was only partially uploaded.",
                    UPLOAD_ERR_NO_TMP_DIR => "Temporary upload directory is missing on server.",
                    UPLOAD_ERR_CANT_WRITE => "Failed to write uploaded file '{$origName}' to server disk.",
                    UPLOAD_ERR_EXTENSION  => "A server PHP extension stopped the upload of '{$origName}'."
                ];
                $errors[] = $uploadErrorsMap[$fileError] ?? "Error uploading file '{$origName}'.";
                continue;
            }

            $fileSize = (int)$_FILES['attachments']['size'][$i];
            $tmpPath  = $_FILES['attachments']['tmp_name'][$i];
            $ext      = strtolower(pathinfo($origName, PATHINFO_EXTENSION));

            if ($fileSize > $maxFileSize) {
                $errors[] = "File '{$origName}' exceeds the maximum allowed size of 20 MB.";
                continue;
            }

            if (!in_array($ext, $allowedExtensions, true)) {
                $errors[] = "File type '.{$ext}' is not permitted for '{$origName}'. Allowed types: " . implode(', ', $allowedExtensions);
                continue;
            }

            if (!is_uploaded_file($tmpPath)) {
                $errors[] = "Security check failed: File '{$origName}' is not a valid uploaded file.";
                continue;
            }

            // Verify MIME type using finfo
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mimeType = $finfo->file($tmpPath) ?: 'application/octet-stream';

            // Additional protection against executable file uploads masquerading as text/media
            $dangerousMimes = [
                'application/x-php', 'text/x-php', 'application/x-httpd-php', 
                'application/x-executable', 'application/x-msdownload', 'application/x-sh'
            ];
            if (in_array(strtolower($mimeType), $dangerousMimes, true)) {
                $errors[] = "File '{$origName}' was rejected due to suspicious executable MIME content.";
                continue;
            }

            $uploadedFiles[] = [
                'tmp_path'      => $tmpPath,
                'original_name' => $origName,
                'file_size'     => $fileSize,
                'mime_type'     => $mimeType,
                'extension'     => $ext
            ];
        }
    }

    // 4. Save to Database if No Errors
    if (empty($errors)) {
        try {
            $pdo = get_db_connection();
            $pdo->beginTransaction();

            // Recheck under an InnoDB row lock so a task cancelled while the
            // faculty member was completing the form cannot be submitted.
            $taskStatusStmt = $pdo->prepare("SELECT status FROM tasks WHERE id = :tid FOR UPDATE");
            $taskStatusStmt->execute([':tid' => (int)$assignment['task_id']]);
            $liveTaskStatus = $taskStatusStmt->fetchColumn();
            if ($liveTaskStatus === false || $liveTaskStatus === 'cancelled') {
                throw new DomainException('This task has been cancelled or is no longer available. The submission was not saved.');
            }

            // Insert into task_submissions
            $subInsertSql = "
                INSERT INTO task_submissions (
                    assignment_id, task_id, submitted_by, attempt_number,
                    submission_type, completion_description, partial_work_explanation,
                    non_completion_reason, review_status, submitted_at
                ) VALUES (
                    :aid, :tid, :uid, :attempt,
                    :stype, :comp_desc, :part_expl,
                    :non_reason, 'PENDING_REVIEW', NOW()
                )
            ";

            $subStmt = $pdo->prepare($subInsertSql);
            $subStmt->execute([
                ':aid'        => $assignmentId,
                ':tid'        => (int)$assignment['task_id'],
                ':uid'        => $userId,
                ':attempt'    => $nextAttemptNumber,
                ':stype'      => $submissionType,
                ':comp_desc'  => $completionDesc ?: null,
                ':part_expl'  => $partialExpl ?: null,
                ':non_reason' => $nonCompletion ?: null
            ]);

            $submissionId = (int)$pdo->lastInsertId();

            // Ensure destination uploads directory exists
            $submissionsUploadDir = UPLOADS_PATH . DIRECTORY_SEPARATOR . 'submissions';
            if (!is_dir($submissionsUploadDir)) {
                mkdir($submissionsUploadDir, 0755, true);
            }

            // Process and store each uploaded file
            if (!empty($uploadedFiles)) {
                $attachStmt = $pdo->prepare("
                    INSERT INTO task_attachments (
                        task_id, submission_id, uploaded_by,
                        file_name, original_name, file_path,
                        file_size, mime_type, created_at
                    ) VALUES (
                        :tid, :sub_id, :uid,
                        :fname, :oname, :fpath,
                        :fsize, :mime, NOW()
                    )
                ");

                foreach ($uploadedFiles as $file) {
                    $randomHex = bin2hex(random_bytes(8));
                    $safeFileName = sprintf(
                        'sub_%d_att%d_%s_%s.%s',
                        $assignmentId,
                        $nextAttemptNumber,
                        time(),
                        $randomHex,
                        $file['extension']
                    );
                    $destPath = $submissionsUploadDir . DIRECTORY_SEPARATOR . $safeFileName;
                    $relativeFilePath = 'submissions/' . $safeFileName;

                    if (!move_uploaded_file($file['tmp_path'], $destPath)) {
                        throw new RuntimeException("Failed to save uploaded file '{$file['original_name']}' on disk.");
                    }

                    $attachStmt->execute([
                        ':tid'    => (int)$assignment['task_id'],
                        ':sub_id' => $submissionId,
                        ':uid'    => $userId,
                        ':fname'  => $safeFileName,
                        ':oname'  => $file['original_name'],
                        ':fpath'  => $relativeFilePath,
                        ':fsize'  => $file['file_size'],
                        ':mime'   => $file['mime_type']
                    ]);
                }
            }

            // Update Task status to 'under_review'
            $pdo->prepare("UPDATE tasks SET status = 'under_review', updated_at = NOW() WHERE id = :tid")
                ->execute([':tid' => (int)$assignment['task_id']]);

            // Ensure Task Assignment status is 'in_progress' while awaiting HOD review
            $pdo->prepare("UPDATE task_assignments SET status = 'in_progress' WHERE id = :aid")
                ->execute([':aid' => $assignmentId]);

            // Audit activity log
            log_activity(
                'task_submission',
                'task_submissions',
                $submissionId,
                [
                    'assignment_id'   => $assignmentId,
                    'task_id'         => (int)$assignment['task_id'],
                    'attempt_number'  => $nextAttemptNumber,
                    'submission_type' => $submissionType,
                    'files_attached'  => count($uploadedFiles)
                ],
                $userId
            );

            // Commit database transaction BEFORE remote network notifications
            $pdo->commit();

            // Dispatch notification to assigning HOD outside transaction
            $notificationFailed = false;
            try {
                $hodId = (int)$assignment['assigner_id'];
                $submitterName = current_user()['full_name'] ?? 'Faculty';
                $notifRes = notify_user(
                    $hodId,
                    "Submission Received: {$assignment['task_title']}",
                    "{$submitterName} submitted Attempt #{$nextAttemptNumber} ({$submissionType}) for evaluation.",
                    'submission_received',
                    'task_submissions',
                    $submissionId,
                    [
                        'action_url' => 'submissions/review.php?highlight=' . $submissionId
                    ]
                );
                if (($notifRes['email']['status'] ?? '') === 'failed') {
                    $notificationFailed = true;
                }
            } catch (Throwable $notifEx) {
                error_log("[CSEDepartmentTaskHub] Notification failure for submission {$submissionId}: " . $notifEx->getMessage());
                $notificationFailed = true;
            }

            if ($notificationFailed) {
                set_flash('warning', "Attempt #{$nextAttemptNumber} submitted successfully! Note: Notification email to the HOD had delivery issues, but your deliverable is recorded.");
            } else {
                set_flash('success', "Attempt #{$nextAttemptNumber} submitted successfully! Your deliverable is now pending review by the HOD.");
            }
            redirect('submissions/history.php?assignment_id=' . $assignmentId);

        } catch (DomainException $e) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('warning', $e->getMessage());
            redirect('submissions/index.php');
        } catch (Throwable $e) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("Task Submission Error [Assignment ID: {$assignmentId}]: " . $e->getMessage());
            $errors[] = 'A server error occurred while processing your deliverable submission. Please try again.';
        }
    }
}

$pageTitle = 'Submit Task Deliverable | ' . APP_NAME;
$activeNav = 'submissions';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="row justify-content-center mb-5">
    <div class="col-lg-10 col-xl-9">

        <!-- Breadcrumb Navigation -->
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-2 small">
                <li class="breadcrumb-item"><a href="<?= base_url() ?>" class="text-decoration-none">Home</a></li>
                <li class="breadcrumb-item"><a href="<?= base_url('submissions/index.php') ?>" class="text-decoration-none">My Submissions</a></li>
                <li class="breadcrumb-item active" aria-current="page">Submit Work</li>
            </ol>
        </nav>

        <!-- Header Title Banner -->
        <div class="d-flex align-items-center justify-content-between mb-4">
            <div>
                <h3 class="fw-bold mb-1 text-dark d-flex align-items-center gap-2">
                    <i class="bi bi-file-earmark-arrow-up text-primary"></i>
                    Deliverable Submission &bull; Attempt #<?= $nextAttemptNumber ?>
                </h3>
                <p class="text-secondary small mb-0">
                    Complete your deliverable records, upload documentation, or provide reflections for review by the Head of Department.
                </p>
            </div>
            <div>
                <a href="<?= base_url('submissions/index.php') ?>" class="btn btn-outline-secondary btn-sm rounded-pill px-3">
                    <i class="bi bi-arrow-left me-1"></i> Back to Tasks
                </a>
            </div>
        </div>

        <!-- Previous Revision Notice if Applicable -->
        <?php if ($latestSubmission && $latestSubmission['review_status'] === 'REVISION_REQUIRED'): ?>
            <div class="alert alert-danger shadow-sm border-0 rounded-3 mb-4 p-3" role="alert">
                <div class="d-flex gap-3 align-items-start">
                    <div class="fs-4 text-danger mt-1">
                        <i class="bi bi-exclamation-triangle-fill"></i>
                    </div>
                    <div class="flex-grow-1">
                        <h6 class="fw-bold text-danger mb-1">
                            Revision Requested by Evaluator on Attempt #<?= (int)$latestSubmission['attempt_number'] ?>
                        </h6>
                        <p class="small text-danger-emphasis mb-2">
                            The Head of Department evaluated your previous submission on 
                            <strong><?= format_datetime($latestSubmission['reviewed_at']) ?></strong> and requested the following corrections:
                        </p>
                        <div class="bg-white p-3 rounded border border-danger-subtle text-dark small">
                            <?= nl2br(e($latestSubmission['review_feedback'] ?: 'Please review and adjust your deliverable according to department standards.')) ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- Task Metadata Information Card -->
        <div class="card border-0 shadow-sm rounded-3 mb-4 bg-white overflow-hidden">
            <div class="card-header bg-dark-navy text-white py-3 px-4 d-flex align-items-center justify-content-between">
                <div class="d-flex align-items-center gap-2">
                    <span class="badge bg-primary text-white"><?= e($assignment['task_category']) ?></span>
                    <span class="fw-semibold"><?= e($assignment['task_title']) ?></span>
                </div>
                <div>
                    <?= priority_badge($assignment['task_priority']) ?>
                </div>
            </div>
            <div class="card-body p-4">
                <div class="row g-3">
                    <div class="col-md-8">
                        <label class="text-secondary small fw-semibold text-uppercase" style="font-size: 0.72rem;">Task Description &amp; Scope</label>
                        <p class="text-dark small mb-0">
                            <?= nl2br(e($assignment['task_description'] ?: 'No detailed scope notes provided.')) ?>
                        </p>
                    </div>
                    <div class="col-md-4 border-start-md ps-md-4">
                        <div class="mb-2">
                            <label class="text-secondary small fw-semibold text-uppercase" style="font-size: 0.72rem;">Assigned By</label>
                            <div class="small fw-semibold text-dark">
                                <i class="bi bi-person-circle me-1 text-secondary"></i>
                                <?= e($assignment['assigner_name']) ?>
                            </div>
                        </div>
                        <div class="mb-2">
                            <label class="text-secondary small fw-semibold text-uppercase" style="font-size: 0.72rem;">Deadline</label>
                            <div class="small fw-semibold text-danger">
                                <i class="bi bi-calendar-event me-1"></i>
                                <?= format_datetime($assignment['due_date'], 'M d, Y h:i A') ?>
                                <span class="badge bg-danger-subtle text-danger ms-1" style="font-size: 0.68rem;">
                                    <?= time_ago($assignment['due_date']) ?>
                                </span>
                            </div>
                        </div>
                        <?php if (!empty($assignment['assignment_remarks'])): ?>
                            <div>
                                <label class="text-secondary small fw-semibold text-uppercase" style="font-size: 0.72rem;">Special Assignment Instructions</label>
                                <p class="text-muted small mb-0 italic">"<?= e($assignment['assignment_remarks']) ?>"</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Attached Analysis Sheet / Guideline Materials -->
        <?php if (!empty($taskGuidelineAttachments)): ?>
            <div class="card border-0 shadow-sm rounded-3 mb-4 bg-white overflow-hidden border-start border-4 border-success">
                <div class="card-body p-4">
                    <div class="d-flex align-items-center justify-content-between flex-wrap gap-3">
                        <div class="d-flex align-items-center gap-3">
                            <div class="rounded-3 bg-success-subtle text-success p-3 fs-3 d-flex align-items-center justify-content-center">
                                <i class="bi bi-file-earmark-excel"></i>
                            </div>
                            <div>
                                <h6 class="fw-bold text-dark mb-1">Attached Analysis Sheet / Reference Spreadsheet</h6>
                                <p class="text-secondary small mb-2">
                                    The HOD has attached an analysis sheet for this deliverable. Download and complete the spreadsheet, then attach your completed document in the form below.
                                </p>
                                <div class="d-flex flex-wrap gap-2">
                                    <?php foreach ($taskGuidelineAttachments as $att): ?>
                                        <?php 
                                            $ext = strtolower(pathinfo($att['original_name'], PATHINFO_EXTENSION));
                                            $isXls = in_array($ext, ['xlsx', 'xls', 'csv'], true);
                                        ?>
                                        <span class="badge bg-light text-dark border p-2 d-inline-flex align-items-center gap-2">
                                            <i class="bi <?= $isXls ? 'bi-file-earmark-spreadsheet text-success' : 'bi-paperclip text-primary' ?>"></i>
                                            <strong><?= e($att['original_name']) ?></strong>
                                            <span class="text-muted small">(<?= format_file_size((int)$att['file_size']) ?>)</span>
                                        </span>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                        <div>
                            <?php foreach ($taskGuidelineAttachments as $att): ?>
                                <a href="<?= base_url('submissions/download.php?id=' . (int)$att['id']) ?>" class="btn btn-success fw-semibold px-3 py-2 d-inline-flex align-items-center gap-2 shadow-sm">
                                    <i class="bi bi-cloud-arrow-down-fill fs-5"></i>
                                    <span>Download Analysis Sheet</span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- Validation Errors Display -->
        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger shadow-sm border-0 rounded-3 mb-4" role="alert">
                <div class="d-flex align-items-center gap-2 mb-2">
                    <i class="bi bi-x-octagon-fill fs-5 text-danger"></i>
                    <strong class="text-danger">Please correct the following errors before submitting:</strong>
                </div>
                <ul class="mb-0 ps-3 small">
                    <?php foreach ($errors as $err): ?>
                        <li><?= e($err) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <!-- Submission Form Card -->
        <div class="card border-0 shadow-sm rounded-3 bg-white">
            <div class="card-header bg-white py-3 px-4 border-bottom">
                <h5 class="mb-0 fw-bold text-dark d-flex align-items-center gap-2">
                    <i class="bi bi-pencil-square text-primary"></i>
                    Submission Deliverable Form
                </h5>
            </div>

            <div class="card-body p-4">
                <form method="POST" action="submit.php?assignment_id=<?= (int)$assignmentId ?>" enctype="multipart/form-data" class="needs-validation" novalidate id="submissionForm">
                    <?= csrf_field() ?>
                    <input type="hidden" name="assignment_id" value="<?= $assignmentId ?>">

                    <!-- 1. Submission Type Selection -->
                    <div class="mb-4">
                        <label class="form-label fw-bold text-dark d-block">
                            Select Submission Type <span class="text-danger">*</span>
                        </label>
                        <p class="text-muted small mb-3">
                            Choose whether you are providing a completed deliverable, reporting partial progress, or stating why the task could not be completed.
                        </p>

                        <div class="row g-3">
                            <!-- Completed Option -->
                            <div class="col-md-4">
                                <label class="card h-100 p-3 border rounded-3 cursor-pointer submission-type-card <?= ($formData['submission_type'] === 'COMPLETED') ? 'border-primary bg-primary bg-opacity-10' : '' ?>" for="typeCompleted">
                                    <div class="d-flex align-items-start gap-2">
                                        <input class="form-check-input mt-1" type="radio" name="submission_type" id="typeCompleted" value="COMPLETED" <?= ($formData['submission_type'] === 'COMPLETED') ? 'checked' : '' ?> onchange="updateSubmissionUI()">
                                        <div>
                                            <span class="fw-bold d-block text-dark">
                                                <i class="bi bi-check-circle-fill text-success me-1"></i> Completed
                                            </span>
                                            <small class="text-muted d-block" style="font-size: 0.78rem;">
                                                Full deliverable is finished with all documentation.
                                            </small>
                                        </div>
                                    </div>
                                </label>
                            </div>

                            <!-- Partial Option -->
                            <div class="col-md-4">
                                <label class="card h-100 p-3 border rounded-3 cursor-pointer submission-type-card <?= ($formData['submission_type'] === 'PARTIAL') ? 'border-warning bg-warning bg-opacity-10' : '' ?>" for="typePartial">
                                    <div class="d-flex align-items-start gap-2">
                                        <input class="form-check-input mt-1" type="radio" name="submission_type" id="typePartial" value="PARTIAL" <?= ($formData['submission_type'] === 'PARTIAL') ? 'checked' : '' ?> onchange="updateSubmissionUI()">
                                        <div>
                                            <span class="fw-bold d-block text-dark">
                                                <i class="bi bi-pie-chart-fill text-warning me-1"></i> Partial Work
                                            </span>
                                            <small class="text-muted d-block" style="font-size: 0.78rem;">
                                                Partially completed; requires explanation &amp; next steps.
                                            </small>
                                        </div>
                                    </div>
                                </label>
                            </div>

                            <!-- Non-Completed Option -->
                            <div class="col-md-4">
                                <label class="card h-100 p-3 border rounded-3 cursor-pointer submission-type-card <?= ($formData['submission_type'] === 'NOT_COMPLETED') ? 'border-danger bg-danger bg-opacity-10' : '' ?>" for="typeNotCompleted">
                                    <div class="d-flex align-items-start gap-2">
                                        <input class="form-check-input mt-1" type="radio" name="submission_type" id="typeNotCompleted" value="NOT_COMPLETED" <?= ($formData['submission_type'] === 'NOT_COMPLETED') ? 'checked' : '' ?> onchange="updateSubmissionUI()">
                                        <div>
                                            <span class="fw-bold d-block text-dark">
                                                <i class="bi bi-x-circle-fill text-danger me-1"></i> Not Completed
                                            </span>
                                            <small class="text-muted d-block" style="font-size: 0.78rem;">
                                                Could not be fulfilled due to blockers or constraints.
                                            </small>
                                        </div>
                                    </div>
                                </label>
                            </div>
                        </div>
                    </div>

                    <hr class="text-secondary-subtle my-4">

                    <!-- Section A: Completed Work Fields -->
                    <div id="sectionCompleted" class="submission-section">
                        <div class="mb-4">
                            <label for="completion_description" class="form-label fw-bold text-dark">
                                Deliverable Description &amp; Summary <span class="text-danger">*</span>
                            </label>
                            <p class="text-muted small mb-2">
                                Summarize your deliverable, outcomes achieved, methodology, and key highlights for the evaluation committee.
                            </p>
                            <textarea class="form-control" id="completion_description" name="completion_description" rows="5" placeholder="Detail the results, actions taken, verification steps, and deliverable findings..."><?= e($formData['completion_description']) ?></textarea>
                        </div>
                    </div>

                    <!-- Section B: Partial Work Fields -->
                    <div id="sectionPartial" class="submission-section d-none">
                        <div class="mb-3">
                            <label for="partial_completion_desc" class="form-label fw-bold text-dark">
                                Completed Portions Summary
                            </label>
                            <textarea class="form-control mb-3" id="partial_completion_desc" name="completion_description_partial" rows="3" placeholder="Describe the components or phases that have been successfully finished..."><?= e($formData['completion_description']) ?></textarea>
                        </div>

                        <div class="mb-4">
                            <label for="partial_work_explanation" class="form-label fw-bold text-dark">
                                Partial Work Explanation &amp; Remaining Tasks <span class="text-danger">*</span>
                            </label>
                            <p class="text-muted small mb-2">
                                Clearly explain current percentage progress, specific tasks remaining, obstacles encountered, and anticipated completion timeline.
                            </p>
                            <textarea class="form-control" id="partial_work_explanation" name="partial_work_explanation" rows="4" placeholder="Detail current completion percentage, remaining items, and blockers..."><?= e($formData['partial_work_explanation']) ?></textarea>
                        </div>
                    </div>

                    <!-- Section C: Non-Completed Fields -->
                    <div id="sectionNotCompleted" class="submission-section d-none">
                        <div class="mb-4">
                            <label for="non_completion_reason" class="form-label fw-bold text-dark">
                                Reason for Non-Completion <span class="text-danger">*</span>
                            </label>
                            <p class="text-muted small mb-2">
                                Provide an official departmental explanation detailing why the assigned task could not be fulfilled (e.g. lack of prerequisite laboratory resources, scheduling conflict, external dependency).
                            </p>
                            <textarea class="form-control" id="non_completion_reason" name="non_completion_reason" rows="5" placeholder="State the formal explanation, constraints, or unavoidable obstacles..."><?= e($formData['non_completion_reason']) ?></textarea>
                        </div>
                    </div>

                    <!-- Section D: File Attachments (Visible for Completed & Partial) -->
                    <div id="sectionAttachments" class="mb-4">
                        <label for="attachments" class="form-label fw-bold text-dark d-flex align-items-center justify-content-between">
                            <span>
                                <i class="bi bi-paperclip me-1"></i> Attach Deliverable Documents &amp; Evidence Files
                            </span>
                            <span class="badge bg-light text-secondary border">Max 20MB per file</span>
                        </label>
                        <p class="text-muted small mb-2">
                            Upload evidence artifacts, PDF reports, spreadsheets, slide decks, or compressed ZIP folders (.pdf, .docx, .xlsx, .zip, .png, .jpg).
                        </p>

                        <div class="p-3 border rounded-3 bg-light">
                            <input class="form-control" type="file" id="attachments" name="attachments[]" multiple>
                            <small class="text-muted mt-2 d-block" style="font-size: 0.78rem;">
                                <i class="bi bi-shield-check text-success me-1"></i>
                                Files are stored securely on the server with randomized filenames and execution protection.
                            </small>
                        </div>
                    </div>

                    <!-- Form Buttons -->
                    <div class="d-flex align-items-center justify-content-between pt-3 border-top">
                        <a href="<?= base_url('submissions/index.php') ?>" class="btn btn-outline-secondary px-3 rounded-pill">
                            Cancel
                        </a>
                        <button type="submit" class="btn btn-primary px-4 py-2 rounded-pill shadow-sm fw-semibold" id="btnSubmit">
                            <i class="bi bi-send-check me-1"></i> Submit Attempt #<?= $nextAttemptNumber ?>
                        </button>
                    </div>

                </form>
            </div>
        </div>

    </div>
</div>

<script>
function updateSubmissionUI() {
    const typeRadios = document.querySelectorAll('input[name="submission_type"]');
    let selectedType = 'COMPLETED';
    typeRadios.forEach(radio => {
        if (radio.checked) selectedType = radio.value;
    });

    const secCompleted = document.getElementById('sectionCompleted');
    const secPartial = document.getElementById('sectionPartial');
    const secNotCompleted = document.getElementById('sectionNotCompleted');
    const secAttachments = document.getElementById('sectionAttachments');

    const descMain = document.getElementById('completion_description');
    const descPartial = document.getElementById('partial_completion_desc');
    const partExpl = document.getElementById('partial_work_explanation');
    const nonReason = document.getElementById('non_completion_reason');

    // Reset visibility
    secCompleted.classList.add('d-none');
    secPartial.classList.add('d-none');
    secNotCompleted.classList.add('d-none');
    secAttachments.classList.remove('d-none');

    // Update Card styles
    document.querySelectorAll('.submission-type-card').forEach(card => {
        card.classList.remove('border-primary', 'bg-primary', 'border-warning', 'bg-warning', 'border-danger', 'bg-danger', 'bg-opacity-10');
    });

    if (selectedType === 'COMPLETED') {
        secCompleted.classList.remove('d-none');
        document.querySelector('label[for="typeCompleted"]').classList.add('border-primary', 'bg-primary', 'bg-opacity-10');
    } else if (selectedType === 'PARTIAL') {
        secPartial.classList.remove('d-none');
        document.querySelector('label[for="typePartial"]').classList.add('border-warning', 'bg-warning', 'bg-opacity-10');
    } else if (selectedType === 'NOT_COMPLETED') {
        secNotCompleted.classList.remove('d-none');
        secAttachments.classList.add('d-none'); // Attachments not required for non-completion
        document.querySelector('label[for="typeNotCompleted"]').classList.add('border-danger', 'bg-danger', 'bg-opacity-10');
    }
}

// Sync partial description back to main field on submit
document.getElementById('submissionForm').addEventListener('submit', function() {
    const typeRadios = document.querySelectorAll('input[name="submission_type"]');
    let selectedType = 'COMPLETED';
    typeRadios.forEach(radio => {
        if (radio.checked) selectedType = radio.value;
    });

    if (selectedType === 'PARTIAL') {
        const pDesc = document.getElementById('partial_completion_desc').value;
        document.getElementById('completion_description').value = pDesc;
    }
});

// Run once on initial load
document.addEventListener('DOMContentLoaded', updateSubmissionUI);
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
