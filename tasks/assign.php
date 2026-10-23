
<?php
/**
 * CSE Department TaskHub
 * Assign Department Task
 * Default Templates + Year/Section Selection
 */

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/notifications.php';

require_role(['HOD', 'ADMIN']);

$userId = current_user_id();
$pageTitle = 'Assign Department Task';
$activeNav = 'tasks';

/* ============================================
   FETCH ELIGIBLE FACULTY
============================================ */

$facultyList = db_fetch_all("
    SELECT
        u.id,
        u.full_name,
        u.email,
        fp.designation,
        fp.phone,
        fp.employee_id,
        (
            SELECT GROUP_CONCAT(
                DISTINCT r.code
                ORDER BY r.code
                SEPARATOR ','
            )
            FROM faculty_roles fr
            JOIN responsibilities r
                ON r.id = fr.responsibility_id
            WHERE fr.faculty_id = fp.id
        ) AS responsibility_codes

    FROM users u

    LEFT JOIN faculty_profiles fp
        ON fp.user_id = u.id

    WHERE u.status = 'active'
      AND u.id <> :uid

      AND EXISTS (
          SELECT 1
          FROM user_roles ur
          JOIN roles r ON r.id = ur.role_id
          WHERE ur.user_id = u.id
            AND r.name = 'FACULTY'
      )

      AND NOT EXISTS (
          SELECT 1
          FROM user_roles ur
          JOIN roles r ON r.id = ur.role_id
          WHERE ur.user_id = u.id
            AND r.name = 'HOD'
      )

    ORDER BY u.full_name
", [
    ':uid' => $userId
]);

/* ============================================
   RESPONSIBILITY PORTFOLIOS
============================================ */

$portfolios = array_values(
    array_filter(
        db_fetch_all("
            SELECT code, display_name
            FROM responsibilities
            ORDER BY display_name ASC
        "),
        static fn(array $p): bool =>
            stripos(
                ($p['display_name'] ?? '') . ' ' .
                ($p['code'] ?? ''),
                'advisor'
            ) === false
    )
);

$portfolioCodes = array_column($portfolios, 'code');

$allowedFacultyIds = array_map(
    'intval',
    array_column($facultyList, 'id')
);

/* ============================================
   DEFAULT TASK TEMPLATES

   Add more templates here later.
============================================ */

$taskTemplates = [
    'iat' => [
        'title' => 'IAT ANALYSIS',
        'category' => 'Examination',
        'priority' => 'medium',
        'description' =>
            'Prepare section-wise IAT analysis with subject performance, pass percentage and students requiring support.'
    ],
    'semester' => [
        'title' => 'SEMESTER ANALYSIS',
        'category' => 'Examination',
        'priority' => 'medium',
        'description' =>
            'Prepare comprehensive semester end examination result analysis, course-wise pass percentages, arrears summary, and action plan for improvement.'
    ],
    'attendance' => [
        'title' => 'MONTHLY ATTENDANCE',
        'category' => 'Student Affairs',
        'priority' => 'medium',
        'description' =>
            'Prepare a monthly attendance analysis, including student attendance percentages, students below 75%, attendance shortages, and required follow-up actions.'
    ]
];

/* ============================================
   YEARS AND SECTIONS (IAT ANALYSIS)

   Currently A, B, C for every year.
============================================ */

$yearSections = [
    '1st Year' => ['A', 'B', 'C'],
    '2nd Year' => ['A', 'B', 'C'],
    '3rd Year' => ['A', 'B', 'C'],
    '4th Year' => ['A', 'B', 'C']
];

$validSections = [];

foreach ($yearSections as $year => $sections) {
    foreach ($sections as $section) {
        $key = $year . ':' . $section;

        $validSections[$key] =
            $year . ' - Section ' . $section;
    }
}

/* ============================================
   SEMESTER ANALYSIS STRUCTURE
   Years, Semesters (1-8), and Sections (A, B, C)
============================================ */

$semesterStructure = [
    '1st Year' => [
        'semesters' => ['Semester 1', 'Semester 2'],
        'sections'  => ['A', 'B', 'C']
    ],
    '2nd Year' => [
        'semesters' => ['Semester 3', 'Semester 4'],
        'sections'  => ['A', 'B', 'C']
    ],
    '3rd Year' => [
        'semesters' => ['Semester 5', 'Semester 6'],
        'sections'  => ['A', 'B', 'C']
    ],
    '4th Year' => [
        'semesters' => ['Semester 7', 'Semester 8'],
        'sections'  => ['A', 'B', 'C']
    ]
];

$validSemesters = [];
$validSemesterSections = [];

foreach ($semesterStructure as $year => $data) {
    foreach ($data['semesters'] as $sem) {
        $key = $year . ':' . $sem;
        $validSemesters[$key] = $year . ' - ' . $sem;
    }
    foreach ($data['sections'] as $sec) {
        $key = $year . ':' . $sec;
        $validSemesterSections[$key] = $year . ' - Section ' . $sec;
    }
}

$categories = [
    'Accreditation',
    'Examination',
    'Infrastructure',
    'Curriculum',
    'Student Affairs',
    'Admissions',
    'General'
];

/* ============================================
   DEFAULT FORM VALUES
============================================ */

$months = [
    'January', 'February', 'March', 'April', 'May', 'June',
    'July', 'August', 'September', 'October', 'November', 'December'
];

$defaultReportingMonth = date('F');
$defaultReportingYear = (int) date('Y');

$errors = [];

$formData = [
    'title' => '',
    'description' => '',
    'category' => 'Accreditation',
    'priority' => 'medium',
    'due_date' => date(
        'Y-m-d\TH:i',
        strtotime('+5 days 17:00')
    ),
    'responsibility_code' => 'advisor_all',
    'faculty_ids' => [],
    'remarks' => '',
    'target_sections' => [],
    'target_semesters' => [],
    'target_semester_sections' => [],
    'reporting_month' => $defaultReportingMonth,
    'reporting_year' => $defaultReportingYear,
    'target_attendance_sections' => [],
    'attached_sheet_name' => ''
];

/* ============================================
   HANDLE FORM SUBMISSION
============================================ */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    /* CSRF validation */

    if (!validate_csrf_token(
        $_POST['csrf_token'] ?? null
    )) {
        $errors[] =
            'Security verification failed. Refresh the page and try again.';
    }

    /* Get form values */

    $title = sanitize_input(
        $_POST['title'] ?? ''
    );

    $description = trim(
        (string) ($_POST['description'] ?? '')
    );

    $category = sanitize_input(
        $_POST['category'] ?? 'General'
    );

    $priority = strtolower(
        sanitize_input(
            $_POST['priority'] ?? 'medium'
        )
    );

    $dueDateRaw = sanitize_input(
        $_POST['due_date'] ?? ''
    );

    $responsibilityCode = sanitize_input(
        $_POST['responsibility_code'] ?? 'advisor_all'
    );

    $remarks = trim(
        (string) ($_POST['remarks'] ?? '')
    );

    /* Faculty IDs */

    $rawFacultyIds = $_POST['faculty_ids'] ?? [];

    if (!is_array($rawFacultyIds)) {
        $rawFacultyIds = [];
        $errors[] = 'Invalid faculty selection.';
    }

    $facultyIds = array_values(
        array_unique(
            array_filter(
                array_map('intval', $rawFacultyIds),
                static fn(int $v): bool => $v > 0
            )
        )
    );

    /* Target years and sections */

    $rawSections = $_POST['target_sections'] ?? [];

    if (!is_array($rawSections)) {
        $rawSections = [];
        $errors[] = 'Invalid year/section selection.';
    }

    $targetSections = [];

    foreach ($rawSections as $value) {

        if (
            !is_string($value) ||
            !isset($validSections[$value])
        ) {
            $errors[] =
                'Invalid year/section selection.';

            continue;
        }

        $targetSections[$value] = $value;
    }

    $targetSections = array_values(
        $targetSections
    );

    /* Target semesters and sections (Semester Analysis) */

    $rawSemesters = $_POST['target_semesters'] ?? [];

    if (!is_array($rawSemesters)) {
        $rawSemesters = [];
    }

    $targetSemesters = [];

    foreach ($rawSemesters as $value) {
        if (
            is_string($value) &&
            isset($validSemesters[$value])
        ) {
            $targetSemesters[$value] = $value;
        }
    }

    $targetSemesters = array_values(
        $targetSemesters
    );

    $rawSemesterSections = $_POST['target_semester_sections'] ?? [];

    if (!is_array($rawSemesterSections)) {
        $rawSemesterSections = [];
    }

    $targetSemesterSections = [];

    foreach ($rawSemesterSections as $value) {
        if (
            is_string($value) &&
            isset($validSemesterSections[$value])
        ) {
            $targetSemesterSections[$value] = $value;
        }
    }

    $targetSemesterSections = array_values(
        $targetSemesterSections
    );

    /* Target years and sections (Monthly Attendance) */

    $rawAttendanceSections = $_POST['target_attendance_sections'] ?? [];

    if (!is_array($rawAttendanceSections)) {
        $rawAttendanceSections = [];
    }

    $targetAttendanceSections = [];

    foreach ($rawAttendanceSections as $value) {
        if (
            is_string($value) &&
            isset($validSections[$value])
        ) {
            $targetAttendanceSections[$value] = $value;
        }
    }

    $targetAttendanceSections = array_values(
        $targetAttendanceSections
    );

    $reportingMonth = sanitize_input(
        $_POST['reporting_month'] ?? ''
    );

    $reportingYear = (int) (
        $_POST['reporting_year'] ?? 0
    );

    /* Upload Analysis Sheet (Optional) */

    $uploadedSheet = null;

    if (
        isset($_FILES['attendance_analysis_sheet']) &&
        $_FILES['attendance_analysis_sheet']['error'] !== UPLOAD_ERR_NO_FILE
    ) {
        $fileError = $_FILES['attendance_analysis_sheet']['error'];

        if ($fileError !== UPLOAD_ERR_OK) {
            $errors[] = 'Analysis sheet upload failed with error code: ' . $fileError;
        } else {
            $fileSize = (int) $_FILES['attendance_analysis_sheet']['size'];
            $origFileName = basename($_FILES['attendance_analysis_sheet']['name']);
            $fileExt = strtolower(pathinfo($origFileName, PATHINFO_EXTENSION));
            $tmpPath = $_FILES['attendance_analysis_sheet']['tmp_name'];

            // 10 MB limit
            $maxFileSize = 10 * 1024 * 1024;
            if ($fileSize > $maxFileSize) {
                $errors[] = 'The uploaded analysis sheet exceeds the 10 MB limit (' . format_file_size($fileSize) . ').';
            }

            $allowedExtensions = ['xlsx', 'xls', 'csv'];
            if (!in_array($fileExt, $allowedExtensions, true)) {
                $errors[] = 'Invalid file type for analysis sheet. Only .xlsx, .xls, and .csv files are allowed.';
            }

            if (empty($errors) && is_uploaded_file($tmpPath)) {
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mimeType = $finfo->file($tmpPath) ?: 'application/octet-stream';

                // Disallow executable MIME types
                $blockedMimes = [
                    'application/x-php', 'text/x-php', 'text/php',
                    'application/x-executable', 'application/x-msdownload',
                    'application/x-sh', 'application/javascript', 'text/javascript',
                    'text/html'
                ];
                if (in_array(strtolower($mimeType), $blockedMimes, true)) {
                    $errors[] = 'Security verification failed: executable or unsafe file uploaded.';
                }

                $uploadedSheet = [
                    'tmp_path'      => $tmpPath,
                    'original_name' => $origFileName,
                    'extension'     => $fileExt,
                    'file_size'     => $fileSize,
                    'mime_type'     => $mimeType
                ];
            }
        }
    }

    /* Preserve form values */

    $formData = [
        'title' => $title,
        'description' => $description,
        'category' => $category,
        'priority' => $priority,
        'due_date' => $dueDateRaw,
        'responsibility_code' => $responsibilityCode,
        'faculty_ids' => $facultyIds,
        'remarks' => $remarks,
        'target_sections' => $targetSections,
        'target_semesters' => $targetSemesters,
        'target_semester_sections' => $targetSemesterSections,
        'reporting_month' => $reportingMonth ?: $defaultReportingMonth,
        'reporting_year' => $reportingYear ?: $defaultReportingYear,
        'target_attendance_sections' => $targetAttendanceSections,
        'attached_sheet_name' => $uploadedSheet ? $uploadedSheet['original_name'] : ''
    ];

    /* ========================================
       VALIDATION
    ======================================== */

    if (
        $title === '' ||
        mb_strlen($title) > 255
    ) {
        $errors[] =
            'Enter a task title of 1–255 characters.';
    }

    if (!in_array(
        $category,
        $categories,
        true
    )) {
        $errors[] = 'Select a valid category.';
    }

    if (!in_array(
        $priority,
        ['low', 'medium', 'high', 'urgent'],
        true
    )) {
        $errors[] = 'Select a valid priority.';
    }

    /* IAT Analysis requires a section */

    if (
        strcasecmp($title, 'IAT ANALYSIS') === 0 &&
        empty($targetSections)
    ) {
        $errors[] =
            'Select at least one year and section for IAT ANALYSIS.';
    }

    /* Semester Analysis requires at least one semester or section */

    if (
        strcasecmp($title, 'SEMESTER ANALYSIS') === 0 &&
        empty($targetSemesters) &&
        empty($targetSemesterSections)
    ) {
        $errors[] =
            'Select at least one semester or section for SEMESTER ANALYSIS.';
    }

    /* Monthly Attendance requires at least one year and section */

    if (
        strcasecmp($title, 'MONTHLY ATTENDANCE') === 0 &&
        empty($targetAttendanceSections)
    ) {
        $errors[] =
            'Select at least one year and section for MONTHLY ATTENDANCE.';
    }

    if (strcasecmp($title, 'MONTHLY ATTENDANCE') === 0) {
        if ($reportingMonth === '' || !in_array($reportingMonth, $months, true)) {
            $errors[] = 'Select a valid reporting month for MONTHLY ATTENDANCE.';
        }
        if ($reportingYear < 2020 || $reportingYear > 2050) {
            $errors[] = 'Select a valid reporting year for MONTHLY ATTENDANCE.';
        }
    }

    /* Validate deadline */

    $formattedDueDate = null;

    try {

        if ($dueDateRaw === '') {
            throw new Exception('Missing date');
        }

        $dt = new DateTime($dueDateRaw);

        if ($dt <= new DateTime()) {
            $errors[] =
                'Deadline must be in the future.';
        }

        $formattedDueDate = $dt->format(
            'Y-m-d H:i:s'
        );

    } catch (Exception $e) {

        $errors[] =
            'A valid deadline is required.';
    }

    /* Validate portfolio */

    $validPortfolio =
        $responsibilityCode === 'advisor_all' ||
        in_array(
            $responsibilityCode,
            $portfolioCodes,
            true
        );

    if (!$validPortfolio) {
        $errors[] =
            'Select a valid responsibility / portfolio.';
    }

    /* Find eligible faculty */

    $eligibleIds = [];

    if ($validPortfolio) {

        foreach ($facultyList as $fac) {

            $codes = array_filter(
                explode(
                    ',',
                    (string) (
                        $fac['responsibility_codes'] ?? ''
                    )
                )
            );

            if (
                $responsibilityCode === 'advisor_all' ||
                in_array(
                    $responsibilityCode,
                    $codes,
                    true
                )
            ) {
                $eligibleIds[] = (int) $fac['id'];
            }
        }
    }

    /* Validate faculty selection */

    if (empty($facultyIds)) {

        $errors[] =
            'Select at least one faculty member.';

    } elseif (
        array_diff(
            $facultyIds,
            $allowedFacultyIds
        ) ||
        array_diff(
            $facultyIds,
            $eligibleIds
        )
    ) {

        $errors[] =
            'One or more selected faculty members are not eligible for this portfolio.';
    }

    /* ========================================
       PREPARE YEAR/SECTION INFORMATION
    ======================================== */

    $sectionLabels = array_map(
        static fn(string $v): string =>
            $validSections[$v],
        $targetSections
    );

    $sectionSummary = implode(
        ', ',
        $sectionLabels
    );

    $semesterLabels = array_map(
        static fn(string $v): string =>
            $validSemesters[$v],
        $targetSemesters
    );

    $semesterSectionLabels = array_map(
        static fn(string $v): string =>
            $validSemesterSections[$v],
        $targetSemesterSections
    );

    $semesterSummaryParts = [];
    if (!empty($semesterLabels)) {
        $semesterSummaryParts[] = 'Semesters: ' . implode(', ', $semesterLabels);
    }
    if (!empty($semesterSectionLabels)) {
        $semesterSummaryParts[] = 'Sections: ' . implode(', ', $semesterSectionLabels);
    }
    $semesterScopeSummary = implode(' | ', $semesterSummaryParts);

    $attendanceSectionLabels = array_map(
        static fn(string $v): string =>
            $validSections[$v] ?? $v,
        $targetAttendanceSections
    );

    $attendanceSummaryParts = [];
    if ($reportingMonth !== '' && $reportingYear > 0) {
        $attendanceSummaryParts[] = 'Reporting Period: ' . $reportingMonth . ' ' . $reportingYear;
    }
    if (!empty($attendanceSectionLabels)) {
        $attendanceSummaryParts[] = 'Classes: ' . implode(', ', $attendanceSectionLabels);
    }
    if ($uploadedSheet !== null) {
        $attendanceSummaryParts[] = 'Attached Analysis Sheet: ' . $uploadedSheet['original_name'];
    }
    $attendanceScopeSummary = implode(' | ', $attendanceSummaryParts);

    /* Save year/section/semester/attendance in task description */

    $descriptionToSave = $description;

    if ($sectionSummary !== '' && strcasecmp($title, 'SEMESTER ANALYSIS') !== 0 && strcasecmp($title, 'MONTHLY ATTENDANCE') !== 0) {

        $descriptionToSave .=
            ($descriptionToSave !== '' ? "\n\n" : '') .
            'Target Classes: ' .
            $sectionSummary;
    }

    if ($semesterScopeSummary !== '') {

        $descriptionToSave .=
            ($descriptionToSave !== '' ? "\n\n" : '') .
            'Semester Analysis Scope: ' .
            $semesterScopeSummary;
    }

    if (strcasecmp($title, 'MONTHLY ATTENDANCE') === 0 || $attendanceScopeSummary !== '') {

        $descriptionToSave .=
            ($descriptionToSave !== '' ? "\n\n" : '') .
            'Monthly Attendance Scope: ' .
            $attendanceScopeSummary;
    }

    /* ========================================
       CREATE TASK
    ======================================== */

    if (empty($errors)) {

        $taskId = 0;
        $createdAssignments = [];

        try {

            $pdo = get_db_connection();

            $pdo->beginTransaction();

            /* Insert task */

            $stmt = $pdo->prepare("
                INSERT INTO tasks (
                    title,
                    description,
                    category,
                    priority,
                    status,
                    due_date,
                    created_by,
                    created_at
                )

                VALUES (
                    :title,
                    :description,
                    :category,
                    :priority,
                    'assigned',
                    :due,
                    :creator,
                    NOW()
                )
            ");

            $stmt->execute([
                ':title' => $title,
                ':description' =>
                    $descriptionToSave ?: null,
                ':category' => $category,
                ':priority' => $priority,
                ':due' => $formattedDueDate,
                ':creator' => $userId
            ]);

            $taskId = (int) $pdo->lastInsertId();

            /* Save uploaded analysis sheet (Monthly Attendance) */

            if ($uploadedSheet !== null) {

                $tasksUploadDir = UPLOADS_PATH . DIRECTORY_SEPARATOR . 'tasks';

                if (!is_dir($tasksUploadDir)) {
                    mkdir($tasksUploadDir, 0755, true);
                }

                $randomHex = bin2hex(random_bytes(8));
                $safeFileName = sprintf(
                    'att_sheet_%d_%s_%s.%s',
                    $taskId,
                    time(),
                    $randomHex,
                    $uploadedSheet['extension']
                );
                $destPath = $tasksUploadDir . DIRECTORY_SEPARATOR . $safeFileName;
                $relativeFilePath = 'tasks/' . $safeFileName;

                if (!move_uploaded_file($uploadedSheet['tmp_path'], $destPath)) {
                    throw new RuntimeException("Failed to save uploaded analysis sheet on server disk.");
                }

                $attachStmt = $pdo->prepare("
                    INSERT INTO task_attachments (
                        task_id,
                        submission_id,
                        uploaded_by,
                        file_name,
                        original_name,
                        file_path,
                        file_size,
                        mime_type,
                        created_at
                    ) VALUES (
                        :task_id,
                        NULL,
                        :uploaded_by,
                        :file_name,
                        :original_name,
                        :file_path,
                        :file_size,
                        :mime_type,
                        NOW()
                    )
                ");

                $attachStmt->execute([
                    ':task_id'       => $taskId,
                    ':uploaded_by'   => $userId,
                    ':file_name'     => $safeFileName,
                    ':original_name' => $uploadedSheet['original_name'],
                    ':file_path'     => $relativeFilePath,
                    ':file_size'     => $uploadedSheet['file_size'],
                    ':mime_type'     => $uploadedSheet['mime_type']
                ]);
            }

            /* Insert faculty assignments */

            $assignStmt = $pdo->prepare("
                INSERT INTO task_assignments (
                    task_id,
                    assigned_to,
                    assigned_by,
                    status,
                    remarks,
                    assigned_at
                )

                VALUES (
                    :task,
                    :faculty,
                    :by,
                    'pending',
                    :remarks,
                    NOW()
                )
            ");

            foreach ($facultyIds as $facId) {

                $assignStmt->execute([
                    ':task' => $taskId,
                    ':faculty' => $facId,
                    ':by' => $userId,
                    ':remarks' => $remarks ?: null
                ]);

                $createdAssignments[] = [
                    'faculty_id' => $facId,
                    'assignment_id' =>
                        (int) $pdo->lastInsertId()
                ];
            }

            /* Audit log */

            log_activity(
                'task_create_and_assign',
                'tasks',
                $taskId,
                [
                    'title' => $title,
                    'recipients' => $facultyIds,
                    'faculty_count' => count($facultyIds),
                    'target_sections' => $sectionLabels,
                    'target_semesters' => $semesterLabels,
                    'target_semester_sections' => $semesterSectionLabels,
                    'target_attendance_sections' => $attendanceSectionLabels,
                    'reporting_month' => $reportingMonth,
                    'reporting_year' => $reportingYear,
                    'has_analysis_sheet' => ($uploadedSheet !== null)
                ],
                $userId
            );

            $pdo->commit();

        } catch (Throwable $e) {

            if (
                isset($pdo) &&
                $pdo->inTransaction()
            ) {
                $pdo->rollBack();
            }

            $taskId = 0;
            $createdAssignments = [];

            $errors[] =
                'Failed to assign task: ' .
                $e->getMessage();
        }

        /* ====================================
           SEND NOTIFICATIONS
        ==================================== */

        if (
            $taskId > 0 &&
            !empty($createdAssignments)
        ) {

            $warnings = [];

            foreach (
                $createdAssignments as $assignment
            ) {

                $facId =
                    $assignment['faculty_id'];

                $assignmentId =
                    $assignment['assignment_id'];

                $scopeNotification = '';
                if ($sectionSummary !== '' && strcasecmp($title, 'SEMESTER ANALYSIS') !== 0 && strcasecmp($title, 'MONTHLY ATTENDANCE') !== 0) {
                    $scopeNotification .= '. Target Classes: ' . $sectionSummary;
                }
                if ($semesterScopeSummary !== '') {
                    $scopeNotification .= '. Semester Scope: ' . $semesterScopeSummary;
                }
                if (strcasecmp($title, 'MONTHLY ATTENDANCE') === 0 || $attendanceScopeSummary !== '') {
                    $scopeNotification .= '. Attendance Scope: ' . $attendanceScopeSummary;
                    if ($uploadedSheet !== null) {
                        $scopeNotification .= ' (Analysis sheet attached for completion: ' . $uploadedSheet['original_name'] . ')';
                    }
                }

                $message =
                    "You have been assigned to '{$title}'. " .
                    "Category: {$category}. " .
                    "Deadline: " .
                    format_datetime($formattedDueDate) .
                    $scopeNotification .
                    (
                        $remarks !== ''
                        ? '. Remarks: ' . $remarks
                        : ''
                    );

                try {

                    $result = notify_user(
                        $facId,
                        "New Task Assigned: {$title}",
                        $message,
                        'task_assigned',
                        'task_assignments',
                        $assignmentId,
                        [
                            'deadline' =>
                                format_datetime(
                                    $formattedDueDate
                                ),
                            'action_url' =>
                                "submissions/submit.php?assignment_id={$assignmentId}"
                        ]
                    );

                    if (
                        (
                            $result['email']['status']
                            ?? ''
                        ) === 'failed'
                    ) {

                        $warnings[] =
                            "Email delivery failed for faculty #{$facId}.";
                    }

                } catch (Throwable $e) {

                    error_log(
                        'Task notification failed: ' .
                        $e->getMessage()
                    );

                    $warnings[] =
                        "Notification failed for faculty #{$facId}.";
                }
            }

            set_flash(
                $warnings ? 'warning' : 'success',

                "Task '{$title}' created and assigned to " .
                count($createdAssignments) .
                ' faculty member(s).' .

                (
                    $warnings
                    ? ' ' . implode(' ', $warnings)
                    : ' Notifications processed.'
                )
            );

            redirect('tasks/index.php');
        }
    }
}

/* ============================================
   LOAD PAGE HEADER
============================================ */

require_once dirname(__DIR__) .
    '/includes/header.php';

?>

<style>

/* ============================================
   ASSIGN TASK PAGE DESIGN
   Scoped to this form and IAT modal
============================================ */

#form-assign-task .assign-panel {
    background: #11283c !important;
    border: 1px solid #304a65 !important;
    border-radius: 15px;
    padding: 20px;
    margin-bottom: 20px;
}

#form-assign-task .assign-panel-title {
    color: #ffffff;
    font-weight: 700;
    margin-bottom: 6px;
}

#form-assign-task .assign-help {
    color: #b8c9e1 !important;
    font-size: 0.83rem;
}

/* Default template buttons */

#form-assign-task .template-choice {
    display: block;
    width: 100%;
    text-align: left;
    border: 1px solid #6b5b99 !important;
    background: #201d3c !important;
    color: #f6f0ff !important;
    border-radius: 12px;
    padding: 14px 16px;
    transition: all 0.2s ease;
}

#form-assign-task .template-choice:hover,
#form-assign-task .template-choice.is-selected {
    background: #40316e !important;
    border-color: #c4b5fd !important;
    box-shadow: 0 4px 14px rgba(139, 92, 246, 0.25);
}

/* Compact Selected Sections Summary on Main Page */

.selected-sections-summary {
    background: #11283c !important;
    border: 1px solid #304a65 !important;
    border-left: 4px solid #8b5cf6 !important;
    border-radius: 14px !important;
    padding: 18px 20px !important;
}

.section-chip {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: rgba(139, 92, 246, 0.2);
    border: 1px solid rgba(196, 181, 253, 0.35);
    color: #f3e8ff;
    font-size: 0.82rem;
    font-weight: 500;
    padding: 5px 12px;
    border-radius: 20px;
    letter-spacing: 0.01em;
}

.btn-outline-purple {
    border: 1px solid #8b5cf6 !important;
    color: #c4b5fd !important;
    background: rgba(139, 92, 246, 0.12) !important;
    transition: all 0.2s ease;
}

.btn-outline-purple:hover,
.btn-outline-purple:focus {
    background: #8b5cf6 !important;
    color: #ffffff !important;
    border-color: #8b5cf6 !important;
    box-shadow: 0 4px 12px rgba(139, 92, 246, 0.35);
}

.btn-xs {
    padding: 3px 10px;
    font-size: 0.75rem;
    border-radius: 6px;
}

.bg-purple-subtle {
    background: rgba(139, 92, 246, 0.2) !important;
}

.text-purple-light {
    color: #c4b5fd !important;
}

/* ============================================
   IAT MODAL POPUP DESIGN (Dark Navy & Purple)
============================================ */

.iat-modal-content {
    background: #102437 !important;
    border: 1px solid #304a65 !important;
    border-radius: 18px !important;
    box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.7) !important;
    color: #ffffff !important;
    overflow: hidden;
}

.iat-modal-content .modal-header {
    background: #0b1c2c;
    border-bottom: 1px solid #28445f !important;
    padding: 16px 22px;
}

.iat-modal-content .modal-body {
    background: #102437;
    max-height: calc(85vh - 140px);
    overflow-y: auto;
}

.iat-modal-content .modal-footer {
    background: #0b1c2c;
    border-top: 1px solid #28445f !important;
    padding: 14px 22px;
}

.iat-modal-icon {
    width: 42px;
    height: 42px;
    background: linear-gradient(135deg, #8b5cf6, #6366f1);
    color: #ffffff;
    border-radius: 11px;
    font-size: 1.25rem;
    box-shadow: 0 4px 12px rgba(139, 92, 246, 0.35);
}

.iat-modal-toolbar {
    background: #081624 !important;
    border: 1px solid #243c53 !important;
}

.iat-modal-year-card {
    background: #0b1c2c !important;
    border: 1px solid #28445f !important;
    border-radius: 12px;
    padding: 14px 16px;
    height: 100%;
}

.section-toggle-label {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    cursor: pointer;
    border: 1px solid #3b5773;
    border-radius: 9px;
    padding: 8px 14px;
    color: #e2eeff !important;
    background: #14283c;
    font-size: 0.88rem;
    font-weight: 500;
    user-select: none;
    transition: all 0.15s ease;
}

.section-toggle-label:hover {
    background: #1f3750;
    border-color: #5c7c9e;
    color: #ffffff !important;
}

.section-toggle-label.is-checked,
.section-toggle-label:has(input:checked) {
    background: #47366e !important;
    border-color: #c4b5fd !important;
    color: #ffffff !important;
    box-shadow: 0 2px 8px rgba(139, 92, 246, 0.25);
}

.section-toggle-label input {
    accent-color: #c4b5fd;
    cursor: pointer;
    margin: 0;
}

/* Faculty recipients */

#form-assign-task .faculty-recipient {
    background: #11283c !important;
    border: 1px solid #36516b !important;
    border-radius: 9px;
    padding: 12px;
    color: #ffffff;
}

#form-assign-task .faculty-recipient .text-muted {
    color: #b8c9e1 !important;
}

/* Helper text contrast */

#form-assign-task .form-text {
    color: #b8c9e1 !important;
}

/* Monthly Attendance File Upload Box */
.attendance-file-box {
    background: #081624 !important;
    border: 1.5px dashed #243c53 !important;
    border-radius: 12px;
    transition: all 0.2s ease-in-out;
}

.attendance-file-box:hover {
    border-color: #10b981 !important;
    background: rgba(16, 185, 129, 0.04) !important;
}

.attendance-file-preview-card {
    background: #0b1c2c !important;
    border: 1px solid #10b981 !important;
}

@media (max-width: 600px) {
    #form-assign-task .assign-panel {
        padding: 14px;
    }
}

</style>

<!-- ============================================
     ASSIGN TASK PAGE
============================================ -->

<div class="row justify-content-center mb-4">

    <div class="col-lg-10">

        <!-- Breadcrumb -->

        <nav aria-label="breadcrumb" class="mb-3">

            <ol class="breadcrumb small">

                <li class="breadcrumb-item">
                    <a href="<?= base_url('tasks/index.php') ?>">
                        Tasks
                    </a>
                </li>

                <li class="breadcrumb-item active">
                    Assign Task
                </li>

            </ol>

        </nav>

        <!-- Page Heading -->

        <div class="d-flex align-items-center justify-content-between flex-wrap gap-3 mb-4">

            <div>

                <h1 class="h3 fw-bold mb-1">
                    Assign Department Task
                </h1>

                <p class="text-secondary small mb-0">
                    Delegate responsibilities and notify faculty members.
                </p>

            </div>

            <a
                class="btn btn-outline-secondary btn-sm"
                href="<?= base_url('tasks/index.php') ?>"
            >
                &larr; Back to Tasks
            </a>

        </div>

        <!-- Validation Errors -->

        <?php if (!empty($errors)): ?>

            <div class="alert alert-danger">

                <strong>
                    Please correct these errors:
                </strong>

                <ul class="mb-0 mt-2">

                    <?php foreach ($errors as $error): ?>

                        <li><?= e($error) ?></li>

                    <?php endforeach; ?>

                </ul>

            </div>

        <?php endif; ?>

        <!-- Main Assignment Card -->

        <div class="card shadow-sm border-0">

            <div class="card-header py-3 d-flex justify-content-between align-items-center">

                <h5 class="mb-0 fw-bold">

                    <i class="bi bi-clipboard2-plus me-2"></i>

                    Task Specification &amp; Delegation

                </h5>

                <span class="badge bg-primary-subtle text-primary">
                    Automatic Notifications
                </span>

            </div>

            <div class="card-body p-4">

                <form
                    id="form-assign-task"
                    action="<?= base_url('tasks/assign.php') ?>"
                    method="POST"
                    enctype="multipart/form-data"
                >

                    <?= csrf_field() ?>

                    <!-- ====================================
                         DEFAULT TASK TEMPLATES
                    ==================================== -->

                    <section class="assign-panel">

                        <h6 class="assign-panel-title">

                            <i class="bi bi-journal-check me-2"></i>

                            Default Task Templates

                        </h6>

                        <p class="assign-help">
                            Click a task to fill the form, or enter a custom title below.
                        </p>

                        <div class="row g-2">

                            <?php foreach (
                                $taskTemplates as $key => $template
                            ): ?>

                                <div class="col-md-4">

                                    <button
                                        type="button"
                                        class="template-choice"
                                        data-template="<?= e($key) ?>"
                                        data-title="<?= e($template['title']) ?>"
                                        data-category="<?= e($template['category']) ?>"
                                        data-priority="<?= e($template['priority']) ?>"
                                        data-description="<?= e($template['description']) ?>"
                                    >

                                        <i class="bi bi-check2-square me-2"></i>

                                        <strong>
                                            <?= e($template['title']) ?>
                                        </strong>

                                    </button>

                                </div>

                            <?php endforeach; ?>

                        </div>

                    </section>

                    <!-- ====================================
                         TASK TITLE
                    ==================================== -->

                    <div class="mb-3">

                        <label
                            class="form-label fw-semibold"
                            for="title"
                        >
                            Task Title
                            <span class="text-danger">*</span>
                        </label>

                        <input
                            type="text"
                            id="title"
                            name="title"
                            maxlength="255"
                            required
                            class="form-control form-control-lg"
                            placeholder="Enter task title or select a template above"
                            value="<?= e($formData['title']) ?>"
                        >

                    </div>

                    <!-- ====================================
                         CATEGORY / PRIORITY / DEADLINE
                    ==================================== -->

                    <div class="row g-3 mb-3">

                        <div class="col-md-4">

                            <label
                                for="category"
                                class="form-label fw-semibold"
                            >
                                Academic Category
                            </label>

                            <select
                                id="category"
                                name="category"
                                class="form-select"
                            >

                                <?php foreach ($categories as $cat): ?>

                                    <option
                                        value="<?= e($cat) ?>"
                                        <?= $formData['category'] === $cat ? 'selected' : '' ?>
                                    >
                                        <?= e($cat) ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <div class="col-md-4">

                            <label
                                for="priority"
                                class="form-label fw-semibold"
                            >
                                Priority Level
                            </label>

                            <select
                                id="priority"
                                name="priority"
                                class="form-select"
                            >

                                <?php foreach (
                                    [
                                        'low' => 'Low',
                                        'medium' => 'Medium (Standard)',
                                        'high' => 'High',
                                        'urgent' => 'Urgent'
                                    ] as $value => $label
                                ): ?>

                                    <option
                                        value="<?= $value ?>"
                                        <?= $formData['priority'] === $value ? 'selected' : '' ?>
                                    >
                                        <?= $label ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <div class="col-md-4">

                            <label
                                for="due_date"
                                class="form-label fw-semibold"
                            >
                                Target Deadline
                                <span class="text-danger">*</span>
                            </label>

                            <input
                                type="datetime-local"
                                id="due_date"
                                name="due_date"
                                class="form-control"
                                required
                                value="<?= e($formData['due_date']) ?>"
                            >

                        </div>

                    </div>

                    <!-- ====================================
                         TASK INSTRUCTIONS
                    ==================================== -->

                    <div class="mb-3">

                        <label
                            for="description"
                            class="form-label fw-semibold"
                        >
                            Detailed Instructions &amp; Scope
                        </label>

                        <textarea
                            id="description"
                            name="description"
                            rows="4"
                            class="form-control"
                            placeholder="Describe the expected deliverables..."
                        ><?= e($formData['description']) ?></textarea>

                    </div>

                    <!-- ====================================
                         SELECTED TARGET CLASSES COMPACT SUMMARY
                         Visible when sections are selected
                    ==================================== -->

                    <div
                        id="selected-sections-summary-panel"
                        class="assign-panel selected-sections-summary mb-3 <?= empty($formData['target_sections']) ? 'd-none' : '' ?>"
                    >

                        <div class="d-flex align-items-center justify-content-between flex-wrap gap-3">

                            <div>

                                <div class="d-flex align-items-center gap-2 flex-wrap mb-1">

                                    <span class="badge px-3 py-1.5 fw-semibold d-inline-flex align-items-center gap-1.5"
      style="background-color: #43316e !important; color: #ffffff !important;">

                                        <i class="bi bi-mortarboard-fill"></i>

                                        Target Classes: <span id="summary-section-count"><?= count($formData['target_sections']) ?></span> selected

                                    </span>

                                    <span class="text-secondary small">

                                        Attached to IAT Analysis

                                    </span>

                                </div>

                                <div id="summary-badges-container" class="d-flex flex-wrap gap-2 mt-2">

                                    <?php foreach ($formData['target_sections'] as $secKey): ?>

                                        <?php if (isset($validSections[$secKey])): ?>

                                            <span class="section-chip">

                                                <i class="bi bi-mortarboard text-purple-light"></i>

                                                <?= e($validSections[$secKey]) ?>

                                            </span>

                                        <?php endif; ?>

                                    <?php endforeach; ?>

                                </div>

                            </div>

                            <div>

                                <button
                                    type="button"
                                    id="btn-edit-sections"
                                    class="btn btn-sm btn-outline-purple d-inline-flex align-items-center gap-2 px-3 py-2 fw-semibold"
                                >

                                    <i class="bi bi-pencil-square"></i>

                                    <span>Edit Sections</span>

                                </button>

                            </div>

                        </div>

                    </div>

                    <!-- ====================================
                         SELECTED SEMESTER ANALYSIS COMPACT SUMMARY
                         Visible when semester scope is selected
                    ==================================== -->

                    <div
                        id="selected-semester-summary-panel"
                        class="assign-panel selected-sections-summary mb-3 <?= (empty($formData['target_semesters']) && empty($formData['target_semester_sections'])) ? 'd-none' : '' ?>"
                    >

                        <div class="d-flex align-items-center justify-content-between flex-wrap gap-3">

                            <div>

                                <div class="d-flex align-items-center gap-2 flex-wrap mb-1">

                                    <span class="badge bg-purple-subtle text-purple-light px-3 py-1.5 fw-semibold d-inline-flex align-items-center gap-1.5">

                                        <i class="bi bi-journal-bookmark-fill"></i>

                                        Semester Scope: <span id="summary-semester-count"><?= count($formData['target_semesters']) ?></span> semester(s), <span id="summary-sem-section-count"><?= count($formData['target_semester_sections']) ?></span> section(s)

                                    </span>

                                    <span class="text-secondary small">

                                        Attached to Semester Analysis

                                    </span>

                                </div>

                                <div id="summary-semester-badges-container" class="d-flex flex-wrap gap-2 mt-2">

                                    <?php foreach ($formData['target_semesters'] as $semKey): ?>

                                        <?php if (isset($validSemesters[$semKey])): ?>

                                            <span class="section-chip">

                                                <i class="bi bi-calendar2-check text-purple-light"></i>

                                                <?= e($validSemesters[$semKey]) ?>

                                            </span>

                                        <?php endif; ?>

                                    <?php endforeach; ?>

                                    <?php foreach ($formData['target_semester_sections'] as $secKey): ?>

                                        <?php if (isset($validSemesterSections[$secKey])): ?>

                                            <span class="section-chip">

                                                <i class="bi bi-mortarboard text-info"></i>

                                                <?= e($validSemesterSections[$secKey]) ?>

                                            </span>

                                        <?php endif; ?>

                                    <?php endforeach; ?>

                                </div>

                            </div>

                            <div>

                                <button
                                    type="button"
                                    id="btn-edit-semester-sections"
                                    class="btn btn-sm btn-outline-purple d-inline-flex align-items-center gap-2 px-3 py-2 fw-semibold"
                                >

                                    <i class="bi bi-pencil-square"></i>

                                    <span>Edit Selection</span>

                                </button>

                            </div>

                        </div>

                    </div>

                    <!-- ====================================
                         SELECTED MONTHLY ATTENDANCE COMPACT SUMMARY
                         Visible when attendance scope is selected
                    ==================================== -->

                    <div
                        id="selected-attendance-summary-panel"
                        class="assign-panel selected-sections-summary mb-3 <?= (empty($formData['target_attendance_sections']) && (empty($formData['title']) || strcasecmp($formData['title'], 'MONTHLY ATTENDANCE') !== 0)) ? 'd-none' : '' ?>"
                    >

                        <div class="d-flex align-items-center justify-content-between flex-wrap gap-3">

                            <div>

                                <div class="d-flex align-items-center gap-2 flex-wrap mb-1">

                                    <span class="badge bg-purple-subtle text-purple-light px-3 py-1.5 fw-semibold d-inline-flex align-items-center gap-1.5">

                                        <i class="bi bi-calendar-check-fill"></i>

                                        Reporting Period: <span id="summary-attendance-period"><?= e($formData['reporting_month'] . ' ' . $formData['reporting_year']) ?></span>

                                    </span>

                                    <span class="badge px-2.5 py-1.5 fw-semibold d-inline-flex align-items-center gap-1"
      style="background-color: #334155 !important; color: #ffffff !important;">
                                        <i class="bi bi-mortarboard-fill"></i>

                                        Classes: <span id="summary-attendance-section-count"><?= count($formData['target_attendance_sections']) ?></span> selected

                                    </span>

                                    <span id="summary-attendance-sheet-badge"
      class="badge px-2.5 py-1.5 fw-semibold d-inline-flex align-items-center gap-1 <?= empty($formData['attached_sheet_name']) ? 'd-none' : '' ?>"
      style="background-color: #166534 !important; color: #ffffff !important;">

                                        <i class="bi bi-file-earmark-excel-fill"></i>

                                        <span id="summary-attendance-sheet-text"><?= e($formData['attached_sheet_name']) ?></span>

                                    </span>

                                    <span class="small"
      style="color: #dbeafe !important;">

    Attached to Monthly Attendance

</span>

                                </div>

                                <div id="summary-attendance-badges-container" class="d-flex flex-wrap gap-2 mt-2">

                                    <?php foreach ($formData['target_attendance_sections'] as $secKey): ?>

                                        <?php if (isset($validSections[$secKey])): ?>

                                            <span class="section-chip">

                                                <i class="bi bi-mortarboard text-purple-light"></i>

                                                <?= e($validSections[$secKey]) ?>

                                            </span>

                                        <?php endif; ?>

                                    <?php endforeach; ?>

                                </div>

                            </div>

                            <div>

                                <button
                                    type="button"
                                    id="btn-edit-attendance"
                                    class="btn btn-sm btn-outline-purple d-inline-flex align-items-center gap-2 px-3 py-2 fw-semibold"
                                >

                                    <i class="bi bi-pencil-square"></i>

                                    <span>Edit Attendance</span>

                                </button>

                            </div>

                        </div>

                    </div>

                    <!-- ====================================
                         RESPONSIBILITY FILTER
                    ==================================== -->

                    <div class="mb-3">

                        <label
                            for="responsibility_code"
                            class="form-label fw-semibold"
                        >
                            Assign By Responsibility / Portfolio
                        </label>

                        <select
                            name="responsibility_code"
                            id="responsibility_code"
                            class="form-select"
                        >

                            <option
                                value="advisor_all"
                                <?= $formData['responsibility_code'] === 'advisor_all' ? 'selected' : '' ?>
                            >
                                Advisor / All Faculty
                            </option>

                            <?php foreach (
                                $portfolios as $portfolio
                            ): ?>

                                <option
                                    value="<?= e($portfolio['code']) ?>"
                                    <?= $formData['responsibility_code'] === $portfolio['code'] ? 'selected' : '' ?>
                                >
                                    <?= e($portfolio['display_name']) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                        <div class="form-text">
                            Advisor shows all faculty; other portfolios show matching faculty only.
                        </div>

                    </div>

                    <!-- ====================================
                         FACULTY RECIPIENTS
                    ==================================== -->

                    <div class="mb-4">

                        <div class="d-flex justify-content-between align-items-center gap-2 mb-2 flex-wrap">

                            <label class="form-label fw-semibold mb-0">

                                Assigned Faculty Recipients

                                <span class="text-danger">*</span>

                            </label>

                            <div class="btn-group btn-group-sm">

                                <button
                                    type="button"
                                    id="btn-select-all"
                                    class="btn btn-outline-secondary"
                                >
                                    Select All
                                </button>

                                <button
                                    type="button"
                                    id="btn-clear-all"
                                    class="btn btn-outline-secondary"
                                >
                                    Clear
                                </button>

                            </div>

                        </div>

                        <p
                            id="portfolio-match-count"
                            class="small text-info mb-2"
                            aria-live="polite"
                        ></p>

                        <div
                            id="portfolio-no-match"
                            class="alert alert-warning py-2 d-none"
                        >
                            No eligible faculty for this portfolio.
                        </div>

                        <div
                            class="border rounded-3 p-3"
                            style="max-height:250px;overflow-y:auto"
                        >

                            <?php if (empty($facultyList)): ?>

                                <p class="text-secondary mb-0">
                                    No active faculty accounts available.
                                </p>

                            <?php else: ?>

                                <div class="row g-2">

                                    <?php foreach (
                                        $facultyList as $faculty
                                    ): ?>

                                        <?php

                                        $id =
                                            (int) $faculty['id'];

                                        ?>

                                        <div
                                            class="col-md-6 portfolio-faculty-row"
                                            data-portfolio-codes="<?= e((string) ($faculty['responsibility_codes'] ?? '')) ?>"
                                        >

                                            <div class="faculty-recipient d-flex align-items-center gap-2">

                                                <input
                                                    class="form-check-input faculty-checkbox m-0"
                                                    type="checkbox"
                                                    name="faculty_ids[]"
                                                    value="<?= $id ?>"
                                                    id="fac-<?= $id ?>"
                                                    <?= in_array($id, $formData['faculty_ids'], true) ? 'checked' : '' ?>
                                                >

                                                <label
                                                    class="form-check-label w-100"
                                                    for="fac-<?= $id ?>"
                                                >

                                                    <span class="fw-semibold d-block">
                                                        <?= e($faculty['full_name']) ?>
                                                    </span>

                                                    <span class="text-muted small">

                                                        <?= e($faculty['designation'] ?? 'Faculty') ?>

                                                        &bull;

                                                        <?= e($faculty['email']) ?>

                                                        <?php if (!empty($faculty['phone'])): ?>

                                                            &bull;

                                                            <?= e($faculty['phone']) ?>

                                                        <?php endif; ?>

                                                    </span>

                                                </label>

                                            </div>

                                        </div>

                                    <?php endforeach; ?>

                                </div>

                            <?php endif; ?>

                        </div>

                    </div>

                    <!-- ====================================
                         REMARKS
                    ==================================== -->

                    <div class="mb-4">

                        <label
                            class="form-label fw-semibold"
                            for="remarks"
                        >
                            Assignment Remarks / Notes
                        </label>

                        <input
                            type="text"
                            id="remarks"
                            name="remarks"
                            class="form-control"
                            placeholder="Additional notes for faculty"
                            value="<?= e($formData['remarks']) ?>"
                        >

                    </div>

                    <!-- Notification Information -->

                    <div class="alert alert-info small">

                        <i class="bi bi-info-circle-fill me-2"></i>

                        After saving, TaskHub initiates faculty notifications.

                        Email and SMS depend on configured services.

                    </div>

                    <!-- ====================================
                         FORM ACTIONS
                    ==================================== -->

                    <div class="d-flex justify-content-end align-items-center gap-2 flex-wrap">

                        <a
                            class="btn btn-outline-secondary"
                            href="<?= base_url('tasks/index.php') ?>"
                        >
                            Cancel
                        </a>

                        <button
                            class="btn btn-primary fw-semibold"
                            type="submit"
                        >

                            <i class="bi bi-send-fill me-1"></i>

                            Create Task &amp; Dispatch Notifications

                        </button>

                    </div>

                    <!-- ====================================
                         IAT ANALYSIS YEAR & SECTION POPUP MODAL
                    ==================================== -->

                    <div
                        class="modal fade"
                        id="iatSectionModal"
                        tabindex="-1"
                        aria-labelledby="iatSectionModalLabel"
                        aria-hidden="true"
                        data-bs-backdrop="static"
                        data-bs-keyboard="true"
                    >

                        <div class="modal-dialog modal-dialog-centered modal-lg">

                            <div class="modal-content iat-modal-content">

                                <!-- Modal Header -->

                                <div class="modal-header">

                                    <div class="d-flex align-items-center gap-2">

                                        <span class="iat-modal-icon d-inline-flex align-items-center justify-content-center">

                                            <i class="bi bi-mortarboard-fill"></i>

                                        </span>

                                        <div>

                                            <h5 class="modal-title fw-bold text-white mb-0" id="iatSectionModalLabel">

                                                Select Target Year &amp; Sections

                                            </h5>

                                            <p class="text-secondary small mb-0">

                                                Choose the academic years and sections for this IAT Analysis task.

                                            </p>

                                        </div>

                                    </div>

                                    <button
                                        type="button"
                                        class="btn-close btn-close-white"
                                        data-bs-dismiss="modal"
                                        aria-label="Close"
                                        id="btn-modal-close-x"
                                    ></button>

                                </div>

                                <!-- Modal Body -->

                                <div class="modal-body p-4">

                                    <!-- Modal Toolbar: Counter, Select All, Clear -->

                                    <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap mb-3 p-2.5 rounded-3 iat-modal-toolbar">

                                        <div class="d-flex align-items-center gap-2">

                                            <span class="badge bg-purple-subtle text-purple-light fw-medium">

                                                <span id="modal-counter">0</span> of 12 Selected

                                            </span>

                                            <span class="text-secondary small">

                                                Tick all classes covered by this task

                                            </span>

                                        </div>

                                        <div
                                            class="btn-group btn-group-sm"
                                            role="group"
                                            aria-label="Section selection"
                                        >

                                            <button
                                                type="button"
                                                class="btn btn-outline-purple btn-sm"
                                                id="modal-select-all"
                                            >

                                                <i class="bi bi-check-all me-1"></i>

                                                Select All

                                            </button>

                                            <button
                                                type="button"
                                                class="btn btn-outline-secondary btn-sm text-light"
                                                id="modal-clear-all"
                                            >

                                                <i class="bi bi-x-circle me-1"></i>

                                                Clear

                                            </button>

                                        </div>

                                    </div>

                                    <!-- 4 Year Grid: 1st, 2nd, 3rd, 4th Year -->

                                    <div class="row g-3">

                                        <?php foreach (
                                            $yearSections as $year => $sections
                                        ): ?>

                                            <div class="col-md-6">

                                                <div class="iat-modal-year-card">

                                                    <div class="d-flex align-items-center justify-content-between gap-2 mb-2 pb-2 border-bottom border-secondary-subtle">

                                                        <div class="d-flex align-items-center gap-2">

                                                            <i class="bi bi-calendar3 text-purple-light"></i>

                                                            <strong class="text-white fs-6">

                                                                <?= e($year) ?>

                                                            </strong>

                                                        </div>

                                                        <button
                                                            type="button"
                                                            class="btn btn-xs btn-outline-purple year-select-btn"
                                                            data-year="<?= e($year) ?>"
                                                        >

                                                            Select Year

                                                        </button>

                                                    </div>

                                                    <div class="d-flex flex-wrap gap-2 pt-1">

                                                        <?php foreach (
                                                            $sections as $section
                                                        ): ?>

                                                            <?php

                                                            $value =
                                                                $year . ':' . $section;

                                                            $checkboxId =
                                                                'modal-sec-' . md5($value);

                                                            $isChecked =
                                                                in_array(
                                                                    $value,
                                                                    $formData['target_sections'],
                                                                    true
                                                                );

                                                            ?>

                                                            <label
                                                                class="section-toggle-label <?= $isChecked ? 'is-checked' : '' ?>"
                                                                for="<?= e($checkboxId) ?>"
                                                            >

                                                                <input
                                                                    type="checkbox"
                                                                    class="section-modal-check"
                                                                    name="target_sections[]"
                                                                    id="<?= e($checkboxId) ?>"
                                                                    value="<?= e($value) ?>"
                                                                    data-year="<?= e($year) ?>"
                                                                    data-section="<?= e($section) ?>"
                                                                    data-label="<?= e($validSections[$value]) ?>"
                                                                    <?= $isChecked ? 'checked' : '' ?>
                                                                >

                                                                <span>Section <?= e($section) ?></span>

                                                            </label>

                                                        <?php endforeach; ?>

                                                    </div>

                                                </div>

                                            </div>

                                        <?php endforeach; ?>

                                    </div>

                                </div>

                                <!-- Modal Footer -->

                                <div class="modal-footer border-top border-secondary-subtle justify-content-between">

                                    <span class="text-secondary small">

                                        <i class="bi bi-info-circle me-1"></i>

                                        Selections will be linked to faculty assignments

                                    </span>

                                    <div class="d-flex gap-2">

                                        <button
                                            type="button"
                                            class="btn btn-outline-secondary px-3"
                                            data-bs-dismiss="modal"
                                            id="btn-cancel-sections"
                                        >

                                            Cancel

                                        </button>

                                        <button
                                            type="button"
                                            class="btn btn-primary fw-semibold px-4"
                                            id="btn-apply-sections"
                                        >

                                            <i class="bi bi-check-lg me-1"></i>

                                            Apply Selection

                                        </button>

                                    </div>

                                </div>

                            </div>

                        </div>

                    </div>

                    <!-- ====================================
                         SEMESTER ANALYSIS YEAR/SEMESTER/SECTION POPUP MODAL
                    ==================================== -->

                    <div
                        class="modal fade"
                        id="semesterAnalysisModal"
                        tabindex="-1"
                        aria-labelledby="semesterAnalysisModalLabel"
                        aria-hidden="true"
                        data-bs-backdrop="static"
                        data-bs-keyboard="true"
                    >

                        <div class="modal-dialog modal-dialog-centered modal-lg">

                            <div class="modal-content iat-modal-content">

                                <!-- Modal Header -->

                                <div class="modal-header">

                                    <div class="d-flex align-items-center gap-2">

                                        <span class="iat-modal-icon d-inline-flex align-items-center justify-content-center">

                                            <i class="bi bi-journal-bookmark-fill"></i>

                                        </span>

                                        <div>

                                            <h5 class="modal-title fw-bold text-white mb-0" id="semesterAnalysisModalLabel">

                                                Select Semester Analysis Scope

                                            </h5>

                                            <p class="text-secondary small mb-0">

                                                Choose the academic years, semesters, and sections for this task.

                                            </p>

                                        </div>

                                    </div>

                                    <button
                                        type="button"
                                        class="btn-close btn-close-white"
                                        data-bs-dismiss="modal"
                                        aria-label="Close"
                                        id="btn-sem-modal-close-x"
                                    ></button>

                                </div>

                                <!-- Modal Body -->

                                <div class="modal-body p-4">

                                    <!-- Modal Toolbar: Counter, Select All, Clear -->

                                    <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap mb-3 p-2.5 rounded-3 iat-modal-toolbar">

                                        <div class="d-flex align-items-center gap-2">

                                            <span class="badge bg-purple-subtle text-purple-light fw-medium">

                                                <span id="sem-modal-counter">0</span> selected

                                            </span>

                                            <span class="text-secondary small">

                                                Choose target semesters and sections

                                            </span>

                                        </div>

                                        <div
                                            class="btn-group btn-group-sm"
                                            role="group"
                                            aria-label="Semester selection"
                                        >

                                            <button
                                                type="button"
                                                class="btn btn-outline-purple btn-sm"
                                                id="sem-modal-select-all"
                                            >

                                                <i class="bi bi-check-all me-1"></i>

                                                Select All

                                            </button>

                                            <button
                                                type="button"
                                                class="btn btn-outline-secondary btn-sm text-light"
                                                id="sem-modal-clear-all"
                                            >

                                                <i class="bi bi-x-circle me-1"></i>

                                                Clear

                                            </button>

                                        </div>

                                    </div>

                                    <!-- 4 Year Grid: 1st, 2nd, 3rd, 4th Year -->

                                    <div class="row g-3">

                                        <?php foreach (
                                            $semesterStructure as $year => $data
                                        ): ?>

                                            <div class="col-md-6">

                                                <div class="iat-modal-year-card">

                                                    <div class="d-flex align-items-center justify-content-between gap-2 mb-2 pb-2 border-bottom border-secondary-subtle">

                                                        <div class="d-flex align-items-center gap-2">

                                                            <i class="bi bi-calendar-range text-purple-light"></i>

                                                            <strong class="text-white fs-6">

                                                                <?= e($year) ?>

                                                            </strong>

                                                        </div>

                                                        <button
                                                            type="button"
                                                            class="btn btn-xs btn-outline-purple sem-year-select-btn"
                                                            data-year="<?= e($year) ?>"
                                                        >

                                                            Select Year

                                                        </button>

                                                    </div>

                                                    <!-- Semesters for this year -->

                                                    <div class="mb-2">

                                                        <span class="d-block text-secondary small fw-semibold mb-1">

                                                            Semesters

                                                        </span>

                                                        <div class="d-flex flex-wrap gap-2">

                                                            <?php foreach ($data['semesters'] as $sem): ?>

                                                                <?php

                                                                $semVal = $year . ':' . $sem;

                                                                $semId = 'sem-chk-' . md5($semVal);

                                                                $semChecked = in_array(
                                                                    $semVal,
                                                                    $formData['target_semesters'],
                                                                    true
                                                                );

                                                                ?>

                                                                <label
                                                                    class="section-toggle-label <?= $semChecked ? 'is-checked' : '' ?>"
                                                                    for="<?= e($semId) ?>"
                                                                >

                                                                    <input
                                                                        type="checkbox"
                                                                        class="sem-modal-check"
                                                                        name="target_semesters[]"
                                                                        id="<?= e($semId) ?>"
                                                                        value="<?= e($semVal) ?>"
                                                                        data-year="<?= e($year) ?>"
                                                                        data-type="semester"
                                                                        data-label="<?= e($validSemesters[$semVal]) ?>"
                                                                        <?= $semChecked ? 'checked' : '' ?>
                                                                    >

                                                                    <span><?= e($sem) ?></span>

                                                                </label>

                                                            <?php endforeach; ?>

                                                        </div>

                                                    </div>

                                                    <!-- Sections for this year -->

                                                    <div>

                                                        <span class="d-block text-secondary small fw-semibold mb-1">

                                                            Sections

                                                        </span>

                                                        <div class="d-flex flex-wrap gap-2">

                                                            <?php foreach ($data['sections'] as $sec): ?>

                                                                <?php

                                                                $secVal = $year . ':' . $sec;

                                                                $secId = 'sem-sec-chk-' . md5($secVal);

                                                                $secChecked = in_array(
                                                                    $secVal,
                                                                    $formData['target_semester_sections'],
                                                                    true
                                                                );

                                                                ?>

                                                                <label
                                                                    class="section-toggle-label <?= $secChecked ? 'is-checked' : '' ?>"
                                                                    for="<?= e($secId) ?>"
                                                                >

                                                                    <input
                                                                        type="checkbox"
                                                                        class="sem-modal-check"
                                                                        name="target_semester_sections[]"
                                                                        id="<?= e($secId) ?>"
                                                                        value="<?= e($secVal) ?>"
                                                                        data-year="<?= e($year) ?>"
                                                                        data-type="section"
                                                                        data-label="<?= e($validSemesterSections[$secVal]) ?>"
                                                                        <?= $secChecked ? 'checked' : '' ?>
                                                                    >

                                                                    <span>Section <?= e($sec) ?></span>

                                                                </label>

                                                            <?php endforeach; ?>

                                                        </div>

                                                    </div>

                                                </div>

                                            </div>

                                        <?php endforeach; ?>

                                    </div>

                                </div>

                                <!-- Modal Footer -->

                                <div class="modal-footer border-top border-secondary-subtle justify-content-between">

                                    <span class="text-secondary small">

                                        <i class="bi bi-info-circle me-1"></i>

                                        Semester scope will be attached to faculty assignments

                                    </span>

                                    <div class="d-flex gap-2">

                                        <button
                                            type="button"
                                            class="btn btn-outline-secondary px-3"
                                            data-bs-dismiss="modal"
                                            id="btn-cancel-sem-sections"
                                        >

                                            Cancel

                                        </button>

                                        <button
                                            type="button"
                                            class="btn btn-primary fw-semibold px-4"
                                            id="btn-apply-sem-sections"
                                        >

                                            <i class="bi bi-check-lg me-1"></i>

                                            Apply Selection

                                        </button>

                                    </div>

                                </div>

                            </div>

                        </div>

                    </div>

                    <!-- ====================================
                         MONTHLY ATTENDANCE POPUP MODAL
                    ==================================== -->

                    <div
                        class="modal fade"
                        id="monthlyAttendanceModal"
                        tabindex="-1"
                        aria-labelledby="monthlyAttendanceModalLabel"
                        aria-hidden="true"
                    >

                        <div class="modal-dialog modal-dialog-centered modal-lg">

                            <div class="modal-content iat-modal-content">

                                <!-- Modal Header -->
                                <div class="modal-header">

                                    <div class="d-flex align-items-center gap-3">

                                        <span class="iat-modal-icon d-inline-flex align-items-center justify-content-center">

                                            <i class="bi bi-calendar-check-fill"></i>

                                        </span>

                                        <div>

                                            <h5 class="modal-title fw-bold text-white mb-0" id="monthlyAttendanceModalLabel">

                                                Monthly Attendance Configuration

                                            </h5>

                                            <p class="text-secondary small mb-0">

                                                Configure reporting period, select target classes, and attach an analysis sheet

                                            </p>

                                        </div>

                                    </div>

                                    <button
                                        type="button"
                                        class="btn-close btn-close-white"
                                        data-bs-dismiss="modal"
                                        aria-label="Close"
                                        id="btn-att-modal-close-x"
                                    ></button>

                                </div>

                                <!-- Modal Body -->
                                <div class="modal-body p-4">

                                    <!-- 1. Reporting Period: Month & Year -->
                                    <div class="mb-4 p-3 rounded-3 iat-modal-toolbar">

                                        <div class="d-flex align-items-center gap-2 mb-2">

                                            <i class="bi bi-calendar3 text-purple-light fs-5"></i>

                                            <strong class="text-white fs-6">Reporting Period</strong>

                                            <span class="badge bg-secondary-subtle text-secondary small ms-auto">Attendance Period</span>

                                        </div>

                                        <div class="row g-3">

                                            <div class="col-md-7">

                                                <label for="reporting_month" class="form-label text-secondary small fw-semibold">

                                                    Reporting Month <span class="text-danger">*</span>

                                                </label>

                                                <select
                                                    id="reporting_month"
                                                    name="reporting_month"
                                                    class="form-select bg-dark text-white border-secondary"
                                                >

                                                    <?php foreach ($months as $m): ?>

                                                        <option
                                                            value="<?= e($m) ?>"
                                                            <?= $formData['reporting_month'] === $m ? 'selected' : '' ?>
                                                        >

                                                            <?= e($m) ?>

                                                        </option>

                                                    <?php endforeach; ?>

                                                </select>

                                            </div>

                                            <div class="col-md-5">

                                                <label for="reporting_year" class="form-label text-secondary small fw-semibold">

                                                    Calendar Year <span class="text-danger">*</span>

                                                </label>

                                                <select
                                                    id="reporting_year"
                                                    name="reporting_year"
                                                    class="form-select bg-dark text-white border-secondary"
                                                >

                                                    <?php 
                                                        $baseYear = (int)date('Y');
                                                        for ($y = $baseYear - 1; $y <= $baseYear + 3; $y++): 
                                                    ?>

                                                        <option
                                                            value="<?= $y ?>"
                                                            <?= (int)$formData['reporting_year'] === $y ? 'selected' : '' ?>
                                                        >

                                                            <?= $y ?>

                                                        </option>

                                                    <?php endfor; ?>

                                                </select>

                                            </div>

                                        </div>

                                    </div>

                                    <!-- 2. Student Years and Sections -->
                                    <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap mb-3 p-2.5 rounded-3 iat-modal-toolbar">

                                        <div class="d-flex align-items-center gap-2">

                                            <span class="badge bg-purple-subtle text-purple-light fw-bold px-2.5 py-1.5">

                                                <span id="att-modal-counter">0</span> of 12 Selected

                                            </span>

                                            <span class="text-secondary small d-none d-sm-inline">

                                                Select target years and sections

                                            </span>

                                        </div>

                                        <div class="d-flex align-items-center gap-2">

                                            <button
                                                type="button"
                                                class="btn btn-xs btn-outline-purple"
                                                id="att-modal-select-all"
                                            >

                                                <i class="bi bi-check-all me-1"></i>Select All

                                            </button>

                                            <button
                                                type="button"
                                                class="btn btn-xs btn-outline-secondary text-secondary"
                                                id="att-modal-clear-all"
                                            >

                                                <i class="bi bi-x-circle me-1"></i>Clear

                                            </button>

                                        </div>

                                    </div>

                                    <!-- 4 Year Cards Grid -->
                                    <div class="row g-3">

                                        <?php foreach ($yearSections as $year => $sections): ?>

                                            <div class="col-md-6">

                                                <div class="iat-modal-year-card">

                                                    <div class="d-flex align-items-center justify-content-between gap-2 mb-2 pb-2 border-bottom border-secondary-subtle">

                                                        <div class="d-flex align-items-center gap-2">

                                                            <i class="bi bi-mortarboard-fill text-purple-light"></i>

                                                            <strong class="text-white fs-6">

                                                                <?= e($year) ?>

                                                            </strong>

                                                        </div>

                                                        <button
                                                            type="button"
                                                            class="btn btn-xs btn-outline-purple att-year-select-btn"
                                                            data-year="<?= e($year) ?>"
                                                        >

                                                            Select Year

                                                        </button>

                                                    </div>

                                                    <div class="d-flex flex-wrap gap-2 pt-1">

                                                        <?php foreach ($sections as $section): ?>

                                                            <?php
                                                                $value = $year . ':' . $section;
                                                                $checkboxId = 'att-modal-sec-' . md5($value);
                                                                $isChecked = in_array(
                                                                    $value,
                                                                    $formData['target_attendance_sections'],
                                                                    true
                                                                );
                                                            ?>

                                                            <label
                                                                class="section-toggle-label <?= $isChecked ? 'is-checked' : '' ?>"
                                                                for="<?= e($checkboxId) ?>"
                                                            >

                                                                <input
                                                                    type="checkbox"
                                                                    class="attendance-modal-check"
                                                                    name="target_attendance_sections[]"
                                                                    id="<?= e($checkboxId) ?>"
                                                                    value="<?= e($value) ?>"
                                                                    data-year="<?= e($year) ?>"
                                                                    data-section="<?= e($section) ?>"
                                                                    data-label="<?= e($validSections[$value]) ?>"
                                                                    <?= $isChecked ? 'checked' : '' ?>
                                                                >

                                                                <span>Section <?= e($section) ?></span>

                                                            </label>

                                                        <?php endforeach; ?>

                                                    </div>

                                                </div>

                                            </div>

                                        <?php endforeach; ?>

                                    </div>

                                    <!-- 3. Upload Analysis Sheet (Optional) -->
                                    <div class="mt-4 pt-3 border-top border-secondary-subtle">

                                        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">

                                            <label class="form-label fw-bold text-white mb-0 d-flex align-items-center gap-2">

                                                <i class="bi bi-file-earmark-spreadsheet text-success fs-5"></i>

                                                Upload Analysis Sheet <span class="text-secondary fw-normal small">(Optional)</span>

                                            </label>

                                            <span class="badge bg-secondary-subtle text-secondary small">

                                                Max 10 MB &bull; .xlsx, .xls, .csv

                                            </span>

                                        </div>

                                        <p class="text-secondary small mb-3">

                                            The HOD can upload an existing spreadsheet for faculty to use when completing the attendance analysis.

                                        </p>

                                        <!-- Dropzone / File Picker Box -->
                                        <div class="attendance-file-box p-3" id="attendance-file-box">

                                            <!-- Hidden native file input -->
                                            <input
                                                type="file"
                                                id="attendance_analysis_sheet"
                                                name="attendance_analysis_sheet"
                                                class="d-none"
                                                accept=".xlsx,.xls,.csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel,text/csv"
                                            >

                                            <!-- Empty State: Choose File -->
                                            <div id="attendance-file-empty-state" class="text-center py-2">

                                                <button
                                                    type="button"
                                                    class="btn btn-outline-success btn-sm px-3 py-2 fw-semibold d-inline-flex align-items-center gap-2"
                                                    id="btn-choose-analysis-sheet"
                                                >

                                                    <i class="bi bi-cloud-arrow-up-fill fs-5"></i>

                                                    <span>Choose Analysis Sheet</span>

                                                </button>

                                                <div class="text-secondary small mt-2">

                                                    Click to select spreadsheet (.xlsx, .xls, .csv up to 10 MB)

                                                </div>

                                            </div>

                                            <!-- Selected File State -->
                                            <div id="attendance-file-selected-state" class="d-none d-flex align-items-center justify-content-between p-2.5 rounded-3 attendance-file-preview-card">

                                                <div class="d-flex align-items-center gap-3 text-truncate me-2">

                                                    <i class="bi bi-file-earmark-excel-fill text-success fs-3 flex-shrink-0"></i>

                                                    <div class="text-truncate">

                                                        <span id="attendance-filename-preview" class="fw-bold text-white small d-block text-truncate">template.xlsx</span>

                                                        <span id="attendance-filesize-preview" class="text-secondary small">24.5 KB</span>

                                                    </div>

                                                </div>

                                                <div class="d-flex align-items-center gap-2 flex-shrink-0">

                                                    <button
                                                        type="button"
                                                        class="btn btn-sm btn-outline-light py-1 px-2.5 d-inline-flex align-items-center gap-1"
                                                        id="btn-replace-analysis-sheet"
                                                        title="Replace spreadsheet"
                                                    >

                                                        <i class="bi bi-arrow-repeat"></i> Change

                                                    </button>

                                                    <button
                                                        type="button"
                                                        class="btn btn-sm btn-outline-danger py-1 px-2.5 d-inline-flex align-items-center gap-1"
                                                        id="btn-remove-analysis-sheet"
                                                        title="Remove spreadsheet"
                                                    >

                                                        <i class="bi bi-trash3"></i> Remove

                                                    </button>

                                                </div>

                                            </div>

                                            <div id="attendance-file-error" class="text-danger small mt-2 d-none"></div>

                                        </div>

                                    </div>

                                </div>

                                <!-- Modal Footer -->
                                <div class="modal-footer border-top border-secondary-subtle justify-content-between">

                                    <span class="text-secondary small">

                                        <i class="bi bi-info-circle me-1"></i>

                                        Reporting period and analysis sheet will be attached to the task

                                    </span>

                                    <div class="d-flex gap-2">

                                        <button
                                            type="button"
                                            class="btn btn-outline-secondary px-3"
                                            data-bs-dismiss="modal"
                                            id="btn-cancel-attendance"
                                        >

                                            Cancel

                                        </button>

                                        <button
                                            type="button"
                                            class="btn btn-primary fw-semibold px-4"
                                            id="btn-apply-attendance"
                                        >

                                            <i class="bi bi-check-lg me-1"></i>

                                            Apply Selection

                                        </button>

                                    </div>

                                </div>

                            </div>

                        </div>

                    </div>

                </form>

            </div>

        </div>

    </div>

</div>

<!-- ============================================
     INTERACTIVE JAVASCRIPT
============================================ -->

<script>

document.addEventListener('DOMContentLoaded', function () {

    const form =
        document.getElementById('form-assign-task');

    if (!form) return;

    /* Template elements */

    const titleInput =
        form.querySelector('#title');

    const categorySelect =
        form.querySelector('#category');

    const prioritySelect =
        form.querySelector('#priority');

    const descriptionTextarea =
        form.querySelector('#description');

    const templateButtons = Array.from(
        form.querySelectorAll('.template-choice')
    );

    /* ========================================
       IAT MODAL ELEMENTS & CONTROLS
    ======================================== */

    const modalEl =
        document.getElementById('iatSectionModal');

    let sectionModal = null;

    if (modalEl && window.bootstrap && window.bootstrap.Modal) {
        sectionModal =
            window.bootstrap.Modal.getOrCreateInstance(modalEl);
    }

    const modalChecks = Array.from(
        form.querySelectorAll('.section-modal-check')
    );

    const modalCounter =
        document.getElementById('modal-counter');

    const modalSelectAllBtn =
        document.getElementById('modal-select-all');

    const modalClearAllBtn =
        document.getElementById('modal-clear-all');

    const yearSelectBtns = Array.from(
        form.querySelectorAll('.year-select-btn')
    );

    const btnCancelSections =
        document.getElementById('btn-cancel-sections');

    const btnApplySections =
        document.getElementById('btn-apply-sections');

    const summaryPanel =
        document.getElementById('selected-sections-summary-panel');

    const summaryCount =
        document.getElementById('summary-section-count');

    const summaryBadges =
        document.getElementById('summary-badges-container');

    const btnEditSections =
        document.getElementById('btn-edit-sections');

    let appliedSelections = modalChecks
        .filter(cb => cb.checked)
        .map(cb => cb.value);

    function updateCheckboxVisual(cb) {
        const label = cb.closest('.section-toggle-label');
        if (label) {
            label.classList.toggle('is-checked', cb.checked);
        }
    }

    function updateModalCount() {
        if (!modalCounter) return;
        const count = modalChecks.filter(cb => cb.checked).length;
        modalCounter.textContent = count;
    }

    function renderSummary() {
        if (!summaryPanel || !summaryCount || !summaryBadges) return;

        summaryCount.textContent = appliedSelections.length;
        summaryBadges.innerHTML = '';

        if (appliedSelections.length === 0) {
            summaryPanel.classList.add('d-none');
            return;
        }

        summaryPanel.classList.remove('d-none');

        modalChecks.forEach(cb => {
            if (appliedSelections.includes(cb.value)) {
                const labelText = cb.dataset.label || cb.value;
                const chip = document.createElement('span');
                chip.className = 'section-chip';
                chip.innerHTML = '<i class="bi bi-mortarboard text-purple-light"></i> ' + labelText;
                summaryBadges.appendChild(chip);
            }
        });
    }

    function revertModalToApplied() {
        modalChecks.forEach(cb => {
            cb.checked = appliedSelections.includes(cb.value);
            updateCheckboxVisual(cb);
        });
        updateModalCount();
    }

    function openPopup() {
        revertModalToApplied();
        if (semSummaryPanel) {
            semSummaryPanel.classList.add('d-none');
        }
        if (attSummaryPanel) {
            attSummaryPanel.classList.add('d-none');
        }
        if (sectionModal) {
            sectionModal.show();
        } else if (modalEl && window.bootstrap && window.bootstrap.Modal) {
            sectionModal = window.bootstrap.Modal.getOrCreateInstance(modalEl);
            sectionModal.show();
        }
    }

    /* ========================================
       SEMESTER ANALYSIS MODAL ELEMENTS & CONTROLS
    ======================================== */

    const semModalEl =
        document.getElementById('semesterAnalysisModal');

    let semesterModal = null;

    if (semModalEl && window.bootstrap && window.bootstrap.Modal) {
        semesterModal =
            window.bootstrap.Modal.getOrCreateInstance(semModalEl);
    }

    const semModalChecks = Array.from(
        form.querySelectorAll('.sem-modal-check')
    );

    const semModalCounter =
        document.getElementById('sem-modal-counter');

    const semModalSelectAllBtn =
        document.getElementById('sem-modal-select-all');

    const semModalClearAllBtn =
        document.getElementById('sem-modal-clear-all');

    const semYearSelectBtns = Array.from(
        form.querySelectorAll('.sem-year-select-btn')
    );

    const btnCancelSemSections =
        document.getElementById('btn-cancel-sem-sections');

    const btnApplySemSections =
        document.getElementById('btn-apply-sem-sections');

    const semSummaryPanel =
        document.getElementById('selected-semester-summary-panel');

    const semSummaryCount =
        document.getElementById('summary-semester-count');

    const semSummarySecCount =
        document.getElementById('summary-sem-section-count');

    const semSummaryBadges =
        document.getElementById('summary-semester-badges-container');

    const btnEditSemSections =
        document.getElementById('btn-edit-semester-sections');

    let appliedSemesters = semModalChecks
        .filter(cb => cb.checked && cb.dataset.type === 'semester')
        .map(cb => cb.value);

    let appliedSemesterSections = semModalChecks
        .filter(cb => cb.checked && cb.dataset.type === 'section')
        .map(cb => cb.value);

    function updateSemModalCount() {
        if (!semModalCounter) return;
        const total = semModalChecks.filter(cb => cb.checked).length;
        semModalCounter.textContent = total;
    }

    function renderSemSummary() {
        if (!semSummaryPanel || !semSummaryCount || !semSummarySecCount || !semSummaryBadges) return;

        semSummaryCount.textContent = appliedSemesters.length;
        semSummarySecCount.textContent = appliedSemesterSections.length;
        semSummaryBadges.innerHTML = '';

        if (appliedSemesters.length === 0 && appliedSemesterSections.length === 0) {
            semSummaryPanel.classList.add('d-none');
            return;
        }

        semSummaryPanel.classList.remove('d-none');

        semModalChecks.forEach(cb => {
            const isSemChecked = cb.dataset.type === 'semester' && appliedSemesters.includes(cb.value);
            const isSecChecked = cb.dataset.type === 'section' && appliedSemesterSections.includes(cb.value);

            if (isSemChecked || isSecChecked) {
                const labelText = cb.dataset.label || cb.value;
                const chip = document.createElement('span');
                chip.className = 'section-chip';
                if (cb.dataset.type === 'semester') {
                    chip.innerHTML = '<i class="bi bi-calendar2-check text-purple-light"></i> ' + labelText;
                } else {
                    chip.innerHTML = '<i class="bi bi-mortarboard text-info"></i> ' + labelText;
                }
                semSummaryBadges.appendChild(chip);
            }
        });
    }

    function revertSemModalToApplied() {
        semModalChecks.forEach(cb => {
            if (cb.dataset.type === 'semester') {
                cb.checked = appliedSemesters.includes(cb.value);
            } else {
                cb.checked = appliedSemesterSections.includes(cb.value);
            }
            updateCheckboxVisual(cb);
        });
        updateSemModalCount();
    }

    function openSemPopup() {
        revertSemModalToApplied();
        if (summaryPanel) {
            summaryPanel.classList.add('d-none');
        }
        if (attSummaryPanel) {
            attSummaryPanel.classList.add('d-none');
        }
        if (semesterModal) {
            semesterModal.show();
        } else if (semModalEl && window.bootstrap && window.bootstrap.Modal) {
            semesterModal = window.bootstrap.Modal.getOrCreateInstance(semModalEl);
            semesterModal.show();
        }
    }

    /* ========================================
       DEFAULT TASK TEMPLATES
    ======================================== */

    templateButtons.forEach(function (button) {

        button.addEventListener('click', function () {

            const tmplTitle =
                button.dataset.title || '';

            const tmplCat =
                button.dataset.category || 'General';

            const tmplPriority =
                button.dataset.priority || 'medium';

            const tmplDesc =
                button.dataset.description || '';

            if (titleInput) {
                titleInput.value = tmplTitle;
            }

            if (categorySelect) {
                categorySelect.value = tmplCat;
            }

            if (prioritySelect) {
                prioritySelect.value = tmplPriority;
            }

            if (descriptionTextarea) {
                descriptionTextarea.value = tmplDesc;
            }

            templateButtons.forEach(btn => {
                btn.classList.remove('is-selected');
            });

            button.classList.add('is-selected');

            // If IAT ANALYSIS, open the IAT popup
            if (
                button.dataset.template === 'iat' ||
                tmplTitle.toUpperCase() === 'IAT ANALYSIS'
            ) {
                openPopup();
            }

            // If SEMESTER ANALYSIS, open the Semester popup
            if (
                button.dataset.template === 'semester' ||
                tmplTitle.toUpperCase() === 'SEMESTER ANALYSIS'
            ) {
                openSemPopup();
            }

            // If MONTHLY ATTENDANCE, open the Monthly Attendance popup
            if (
                button.dataset.template === 'attendance' ||
                tmplTitle.toUpperCase() === 'MONTHLY ATTENDANCE'
            ) {
                openAttendancePopup();
            }

        });

    });

    /* ========================================
       IAT MODAL CONTROLS
    ======================================== */

    modalChecks.forEach(function (cb) {
        cb.addEventListener('change', function () {
            updateCheckboxVisual(cb);
            updateModalCount();
        });
    });

    if (modalSelectAllBtn) {
        modalSelectAllBtn.addEventListener('click', function () {
            modalChecks.forEach(function (cb) {
                cb.checked = true;
                updateCheckboxVisual(cb);
            });
            updateModalCount();
        });
    }

    if (modalClearAllBtn) {
        modalClearAllBtn.addEventListener('click', function () {
            modalChecks.forEach(function (cb) {
                cb.checked = false;
                updateCheckboxVisual(cb);
            });
            updateModalCount();
        });
    }

    yearSelectBtns.forEach(function (btn) {
        btn.addEventListener('click', function () {
            const year = btn.dataset.year;
            const yearItems = modalChecks.filter(cb => cb.dataset.year === year);
            const shouldCheck = yearItems.some(cb => !cb.checked);

            yearItems.forEach(cb => {
                cb.checked = shouldCheck;
                updateCheckboxVisual(cb);
            });

            updateModalCount();
        });
    });

    if (btnCancelSections) {
        btnCancelSections.addEventListener('click', function () {
            revertModalToApplied();
        });
    }

    if (modalEl) {
        modalEl.addEventListener('hidden.bs.modal', function () {
            revertModalToApplied();
        });
    }

    if (btnApplySections) {
        btnApplySections.addEventListener('click', function () {
            appliedSelections = modalChecks
                .filter(cb => cb.checked)
                .map(cb => cb.value);

            renderSummary();

            if (sectionModal) {
                sectionModal.hide();
            }
        });
    }

    if (btnEditSections) {
        btnEditSections.addEventListener('click', function () {
            openPopup();
        });
    }

    /* ========================================
       SEMESTER ANALYSIS MODAL CONTROLS
    ======================================== */

    semModalChecks.forEach(function (cb) {
        cb.addEventListener('change', function () {
            updateCheckboxVisual(cb);
            updateSemModalCount();
        });
    });

    if (semModalSelectAllBtn) {
        semModalSelectAllBtn.addEventListener('click', function () {
            semModalChecks.forEach(function (cb) {
                cb.checked = true;
                updateCheckboxVisual(cb);
            });
            updateSemModalCount();
        });
    }

    if (semModalClearAllBtn) {
        semModalClearAllBtn.addEventListener('click', function () {
            semModalChecks.forEach(function (cb) {
                cb.checked = false;
                updateCheckboxVisual(cb);
            });
            updateSemModalCount();
        });
    }

    semYearSelectBtns.forEach(function (btn) {
        btn.addEventListener('click', function () {
            const year = btn.dataset.year;
            const yearItems = semModalChecks.filter(cb => cb.dataset.year === year);
            const shouldCheck = yearItems.some(cb => !cb.checked);

            yearItems.forEach(cb => {
                cb.checked = shouldCheck;
                updateCheckboxVisual(cb);
            });

            updateSemModalCount();
        });
    });

    if (btnCancelSemSections) {
        btnCancelSemSections.addEventListener('click', function () {
            revertSemModalToApplied();
        });
    }

    if (semModalEl) {
        semModalEl.addEventListener('hidden.bs.modal', function () {
            revertSemModalToApplied();
        });
    }

    if (btnApplySemSections) {
        btnApplySemSections.addEventListener('click', function () {
            appliedSemesters = semModalChecks
                .filter(cb => cb.checked && cb.dataset.type === 'semester')
                .map(cb => cb.value);

            appliedSemesterSections = semModalChecks
                .filter(cb => cb.checked && cb.dataset.type === 'section')
                .map(cb => cb.value);

            renderSemSummary();

            if (semesterModal) {
                semesterModal.hide();
            }
        });
    }

    if (btnEditSemSections) {
        btnEditSemSections.addEventListener('click', function () {
            openSemPopup();
        });
    }

    // Initialize states
    modalChecks.forEach(updateCheckboxVisual);
    updateModalCount();
    renderSummary();

    semModalChecks.forEach(updateCheckboxVisual);
    updateSemModalCount();
    renderSemSummary();

    /* ========================================
       MONTHLY ATTENDANCE MODAL ELEMENTS & CONTROLS
    ======================================== */

    const attModalEl =
        document.getElementById('monthlyAttendanceModal');

    let attendanceModal = null;

    if (attModalEl && window.bootstrap && window.bootstrap.Modal) {
        attendanceModal =
            window.bootstrap.Modal.getOrCreateInstance(attModalEl);
    }

    const attModalChecks = Array.from(
        form.querySelectorAll('.attendance-modal-check')
    );

    const attModalCounter =
        document.getElementById('att-modal-counter');

    const attModalSelectAllBtn =
        document.getElementById('att-modal-select-all');

    const attModalClearAllBtn =
        document.getElementById('att-modal-clear-all');

    const attYearSelectBtns = Array.from(
        form.querySelectorAll('.att-year-select-btn')
    );

    const btnCancelAttendance =
        document.getElementById('btn-cancel-attendance');

    const btnApplyAttendance =
        document.getElementById('btn-apply-attendance');

    const attSummaryPanel =
        document.getElementById('selected-attendance-summary-panel');

    const attSummaryCount =
        document.getElementById('summary-attendance-section-count');

    const attSummaryPeriod =
        document.getElementById('summary-attendance-period');

    const attSummaryBadges =
        document.getElementById('summary-attendance-badges-container');

    const attSummarySheetBadge =
        document.getElementById('summary-attendance-sheet-badge');

    const attSummarySheetText =
        document.getElementById('summary-attendance-sheet-text');

    const btnEditAttendance =
        document.getElementById('btn-edit-attendance');

    const reportingMonthSelect =
        document.getElementById('reporting_month');

    const reportingYearSelect =
        document.getElementById('reporting_year');

    // File upload elements
    const fileInput =
        document.getElementById('attendance_analysis_sheet');

    const btnChooseSheet =
        document.getElementById('btn-choose-analysis-sheet');

    const btnReplaceSheet =
        document.getElementById('btn-replace-analysis-sheet');

    const btnRemoveSheet =
        document.getElementById('btn-remove-analysis-sheet');

    const fileEmptyState =
        document.getElementById('attendance-file-empty-state');

    const fileSelectedState =
        document.getElementById('attendance-file-selected-state');

    const fileNamePreview =
        document.getElementById('attendance-filename-preview');

    const fileSizePreview =
        document.getElementById('attendance-filesize-preview');

    const fileErrorEl =
        document.getElementById('attendance-file-error');

    let appliedAttendanceSelections = attModalChecks
        .filter(cb => cb.checked)
        .map(cb => cb.value);

    let appliedAttendanceMonth = reportingMonthSelect ? reportingMonthSelect.value : '';
    let appliedAttendanceYear = reportingYearSelect ? reportingYearSelect.value : '';

    function formatBytes(bytes, decimals = 1) {
        if (!+bytes) return '0 Bytes';
        const k = 1024;
        const dm = decimals < 0 ? 0 : decimals;
        const sizes = ['Bytes', 'KB', 'MB', 'GB'];
        const i = Math.floor(Math.log(bytes) / Math.log(k));
        return `${parseFloat((bytes / Math.pow(k, i)).toFixed(dm))} ${sizes[i]}`;
    }

    function updateAttModalCount() {
        if (!attModalCounter) return;
        const count = attModalChecks.filter(cb => cb.checked).length;
        attModalCounter.textContent = count;
    }

    function renderAttendanceSummary() {
        if (!attSummaryPanel || !attSummaryCount || !attSummaryBadges) return;

        const hasSections = appliedAttendanceSelections.length > 0;
        const hasPeriod = appliedAttendanceMonth && appliedAttendanceYear;
        const hasFile = fileInput && fileInput.files && fileInput.files.length > 0;

        if (!hasSections && !hasPeriod && !hasFile) {
            attSummaryPanel.classList.add('d-none');
            return;
        }

        attSummaryPanel.classList.remove('d-none');

        if (attSummaryPeriod) {
            attSummaryPeriod.textContent = (appliedAttendanceMonth + ' ' + appliedAttendanceYear).trim();
        }

        attSummaryCount.textContent = appliedAttendanceSelections.length;
        attSummaryBadges.innerHTML = '';

        attModalChecks.forEach(cb => {
            if (appliedAttendanceSelections.includes(cb.value)) {
                const labelText = cb.dataset.label || cb.value;
                const chip = document.createElement('span');
                chip.className = 'section-chip';
                chip.innerHTML = '<i class="bi bi-mortarboard text-purple-light"></i> ' + labelText;
                attSummaryBadges.appendChild(chip);
            }
        });

        if (hasFile && fileInput.files[0]) {
            if (attSummarySheetBadge && attSummarySheetText) {
                attSummarySheetText.textContent = fileInput.files[0].name;
                attSummarySheetBadge.classList.remove('d-none');
            }
        } else {
            // Check if server preserved attached_sheet_name in formData
            const existingSheetText = attSummarySheetText ? attSummarySheetText.textContent.trim() : '';
            if (attSummarySheetBadge && !existingSheetText) {
                attSummarySheetBadge.classList.add('d-none');
            }
        }
    }

    function revertAttendanceModalToApplied() {
        attModalChecks.forEach(cb => {
            cb.checked = appliedAttendanceSelections.includes(cb.value);
            updateCheckboxVisual(cb);
        });
        if (reportingMonthSelect && appliedAttendanceMonth) {
            reportingMonthSelect.value = appliedAttendanceMonth;
        }
        if (reportingYearSelect && appliedAttendanceYear) {
            reportingYearSelect.value = appliedAttendanceYear;
        }
        updateAttModalCount();
    }

    function openAttendancePopup() {
        revertAttendanceModalToApplied();
        if (summaryPanel) {
            summaryPanel.classList.add('d-none');
        }
        if (semSummaryPanel) {
            semSummaryPanel.classList.add('d-none');
        }
        if (attendanceModal) {
            attendanceModal.show();
        } else if (attModalEl && window.bootstrap && window.bootstrap.Modal) {
            attendanceModal = window.bootstrap.Modal.getOrCreateInstance(attModalEl);
            attendanceModal.show();
        }
    }

    /* File upload handlers */

    function handleFileSelection(file) {
        if (!file) return;

        const allowedExtensions = ['xlsx', 'xls', 'csv'];
        const ext = file.name.split('.').pop().toLowerCase();
        const maxBytes = 10 * 1024 * 1024; // 10 MB

        if (fileErrorEl) {
            fileErrorEl.classList.add('d-none');
            fileErrorEl.textContent = '';
        }

        if (!allowedExtensions.includes(ext)) {
            if (fileErrorEl) {
                fileErrorEl.textContent = 'Invalid file type. Please select an Excel (.xlsx, .xls) or CSV file.';
                fileErrorEl.classList.remove('d-none');
            }
            if (fileInput) fileInput.value = '';
            return;
        }

        if (file.size > maxBytes) {
            if (fileErrorEl) {
                fileErrorEl.textContent = 'File is too large. Maximum allowed size is 10 MB (' + formatBytes(file.size) + ' selected).';
                fileErrorEl.classList.remove('d-none');
            }
            if (fileInput) fileInput.value = '';
            return;
        }

        // Valid file selected
        if (fileNamePreview) fileNamePreview.textContent = file.name;
        if (fileSizePreview) fileSizePreview.textContent = formatBytes(file.size);

        if (fileEmptyState) fileEmptyState.classList.add('d-none');
        if (fileSelectedState) fileSelectedState.classList.remove('d-none');
    }

    if (btnChooseSheet && fileInput) {
        btnChooseSheet.addEventListener('click', function () {
            fileInput.click();
        });
    }

    if (btnReplaceSheet && fileInput) {
        btnReplaceSheet.addEventListener('click', function () {
            fileInput.click();
        });
    }

    if (btnRemoveSheet && fileInput) {
        btnRemoveSheet.addEventListener('click', function () {
            fileInput.value = '';
            if (fileEmptyState) fileEmptyState.classList.remove('d-none');
            if (fileSelectedState) fileSelectedState.classList.add('d-none');
            if (fileErrorEl) {
                fileErrorEl.classList.add('d-none');
                fileErrorEl.textContent = '';
            }
            if (attSummarySheetBadge) {
                attSummarySheetBadge.classList.add('d-none');
            }
        });
    }

    if (fileInput) {
        fileInput.addEventListener('change', function () {
            if (fileInput.files && fileInput.files[0]) {
                handleFileSelection(fileInput.files[0]);
            }
        });
    }

    /* Modal interactions */

    attModalChecks.forEach(function (cb) {
        cb.addEventListener('change', function () {
            updateCheckboxVisual(cb);
            updateAttModalCount();
        });
    });

    if (attModalSelectAllBtn) {
        attModalSelectAllBtn.addEventListener('click', function () {
            attModalChecks.forEach(function (cb) {
                cb.checked = true;
                updateCheckboxVisual(cb);
            });
            updateAttModalCount();
        });
    }

    if (attModalClearAllBtn) {
        attModalClearAllBtn.addEventListener('click', function () {
            attModalChecks.forEach(function (cb) {
                cb.checked = false;
                updateCheckboxVisual(cb);
            });
            updateAttModalCount();
        });
    }

    attYearSelectBtns.forEach(function (btn) {
        btn.addEventListener('click', function () {
            const year = btn.dataset.year;
            const yearItems = attModalChecks.filter(cb => cb.dataset.year === year);
            const shouldCheck = yearItems.some(cb => !cb.checked);

            yearItems.forEach(cb => {
                cb.checked = shouldCheck;
                updateCheckboxVisual(cb);
            });

            updateAttModalCount();
        });
    });

    if (btnCancelAttendance) {
        btnCancelAttendance.addEventListener('click', function () {
            revertAttendanceModalToApplied();
        });
    }

    if (attModalEl) {
        attModalEl.addEventListener('hidden.bs.modal', function () {
            revertAttendanceModalToApplied();
        });
    }

    if (btnApplyAttendance) {
        btnApplyAttendance.addEventListener('click', function () {
            appliedAttendanceSelections = attModalChecks
                .filter(cb => cb.checked)
                .map(cb => cb.value);

            if (reportingMonthSelect) {
                appliedAttendanceMonth = reportingMonthSelect.value;
            }
            if (reportingYearSelect) {
                appliedAttendanceYear = reportingYearSelect.value;
            }

            renderAttendanceSummary();

            if (attendanceModal) {
                attendanceModal.hide();
            }
        });
    }

    if (btnEditAttendance) {
        btnEditAttendance.addEventListener('click', function () {
            openAttendancePopup();
        });
    }

    attModalChecks.forEach(updateCheckboxVisual);
    updateAttModalCount();
    renderAttendanceSummary();

    /* ========================================
       FACULTY FILTERING
    ======================================== */

    const portfolio =
        form.querySelector('#responsibility_code');

    const facultyRows = Array.from(
        form.querySelectorAll('.portfolio-faculty-row')
    );

    const matchCount =
        form.querySelector('#portfolio-match-count');

    const noMatch =
        form.querySelector('#portfolio-no-match');

    const selectAll =
        form.querySelector('#btn-select-all');

    const clearAll =
        form.querySelector('#btn-clear-all');

    function updateFacultyFilter(clearSelection) {

        if (!portfolio) return;

        const code = portfolio.value;

        let count = 0;

        facultyRows.forEach(function (row) {

            const codes = (
                row.dataset.portfolioCodes || ''
            ).split(',').filter(Boolean);

            const matches =
                code === 'advisor_all' ||
                codes.includes(code);

            const checkbox =
                row.querySelector('.faculty-checkbox');

            row.classList.toggle(
                'd-none',
                !matches
            );

            if (checkbox) {

                if (clearSelection || !matches) {
                    checkbox.checked = false;
                }

                checkbox.disabled = !matches;

            }

            if (matches) {
                count++;
            }

        });

        if (matchCount) {
            matchCount.textContent =
                count + ' eligible faculty member(s) shown';
        }

        if (noMatch) {
            noMatch.classList.toggle(
                'd-none',
                count > 0 || facultyRows.length === 0
            );
        }

        if (selectAll) {
            selectAll.disabled = count === 0;
        }

    }

    /* Portfolio change */

    if (portfolio) {
        portfolio.addEventListener('change', function () {
            updateFacultyFilter(true);
        });
    }

    /* Select all eligible faculty */

    if (selectAll) {
        selectAll.addEventListener('click', function () {

            facultyRows.forEach(function (row) {

                const checkbox =
                    row.querySelector('.faculty-checkbox');

                if (
                    checkbox &&
                    !checkbox.disabled
                ) {
                    checkbox.checked = true;
                }

            });

        });
    }

    /* Clear faculty */

    if (clearAll) {
        clearAll.addEventListener('click', function () {

            facultyRows.forEach(function (row) {

                const checkbox =
                    row.querySelector('.faculty-checkbox');

                if (checkbox) {
                    checkbox.checked = false;
                }

            });

        });
    }

    updateFacultyFilter(false);

});

</script>

<?php

require_once dirname(__DIR__) . '/includes/footer.php';

?>
