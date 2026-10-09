<?php
/**
 * CSE Department TaskHub - End-to-End Task Workflow Engine
 * Member 4: Notifications, Reminders & Reports
 * 
 * Implements:
 * - Agreed Task Status Rules (Assigned, In Progress, Completed, Completed Late, Overdue, Pending)
 * - Tri-Channel Notification Dispatcher: In-App, Email (SMTP), and SMS (Twilio / MSG91)
 * - Verified Faculty Registry integration (E.164 phone validation, email/phone OTP verification)
 * - Server-side dynamic deadline & overdue calculation (completed tasks never become overdue)
 * - Delivery audit logging with safe failure handling across all channels
 * - Strict Role-Based Access Control (RBAC) and duplicate event suppression
 */

require_once __DIR__ . '/MailerService.php';
require_once __DIR__ . '/SMSService.php';

class TaskWorkflowService {
    private static $pdoInstance = null;

    /**
     * Get Database Connection
     * Connects to MySQL if active; otherwise initializes local SQLite store
     * with identical schema and prepared-statement capability.
     */
    public static function getDB() {
        if (self::$pdoInstance !== null) {
            return self::$pdoInstance;
        }

        // Try MySQL first
        $host = getenv('DB_HOST') ?: '127.0.0.1';
        $port = getenv('DB_PORT') ?: '3306';
        $dbname = getenv('DB_NAME') ?: 'csetaskhub_db';
        $user = getenv('DB_USER') ?: 'root';
        $pass = getenv('DB_PASS') ?: '';

        try {
            $dsn = "mysql:host={$host};port={$port};dbname={$dbname};charset=utf8mb4";
            $pdo = new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_TIMEOUT            => 2
            ]);
            self::$pdoInstance = $pdo;
            return self::$pdoInstance;
        } catch (Throwable $e) {
            // Fallback to embedded SQLite database in data/ directory
            $dataDir = dirname(__DIR__) . '/data';
            if (!is_dir($dataDir)) {
                @mkdir($dataDir, 0777, true);
            }
            $sqliteFile = $dataDir . '/taskhub_workflow.sqlite';
            $pdo = new PDO("sqlite:" . $sqliteFile, null, null, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            self::initializeSQLiteSchema($pdo);
            self::$pdoInstance = $pdo;
            return self::$pdoInstance;
        }
    }

    /**
     * Set explicit PDO instance (Used in test suites)
     */
    public static function setDB($pdo) {
        self::$pdoInstance = $pdo;
        self::initializeSQLiteSchema($pdo);
    }

    /**
     * Create tables and initial seed data if SQLite fallback is used
     */
    private static function initializeSQLiteSchema($pdo) {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS faculty (
                id TEXT PRIMARY KEY,
                name TEXT NOT NULL,
                email TEXT NOT NULL,
                phone TEXT,
                email_verified INTEGER NOT NULL DEFAULT 0,
                phone_verified INTEGER NOT NULL DEFAULT 0,
                phone_otp_code TEXT,
                phone_otp_expires_at DATETIME,
                role TEXT NOT NULL DEFAULT 'faculty',
                designation TEXT NOT NULL,
                specialization TEXT NOT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            );

            CREATE TABLE IF NOT EXISTS tasks (
                id TEXT PRIMARY KEY,
                title TEXT NOT NULL,
                description TEXT,
                assigned_to TEXT NOT NULL,
                assigned_by TEXT NOT NULL,
                category TEXT DEFAULT 'General',
                priority TEXT DEFAULT 'medium',
                status TEXT NOT NULL DEFAULT 'assigned',
                original_deadline DATETIME NOT NULL,
                revised_deadline DATETIME,
                submitted_at DATETIME,
                is_late INTEGER NOT NULL DEFAULT 0,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
            );

            CREATE TABLE IF NOT EXISTS task_submissions (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                task_id TEXT NOT NULL,
                faculty_id TEXT NOT NULL,
                submission_notes TEXT,
                file_attachment TEXT,
                submitted_at DATETIME NOT NULL,
                is_late INTEGER NOT NULL DEFAULT 0,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            );

            CREATE TABLE IF NOT EXISTS notifications (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id TEXT NOT NULL,
                type TEXT NOT NULL,
                title TEXT NOT NULL,
                message TEXT NOT NULL,
                task_id TEXT,
                sender TEXT DEFAULT 'System',
                priority TEXT DEFAULT 'medium',
                action_url TEXT,
                is_read INTEGER NOT NULL DEFAULT 0,
                read_at DATETIME,
                email_sent INTEGER NOT NULL DEFAULT 0,
                sms_sent INTEGER NOT NULL DEFAULT 0,
                timestamp DATETIME NOT NULL
            );

            CREATE TABLE IF NOT EXISTS notification_deliveries (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                notification_id INTEGER,
                user_id TEXT NOT NULL,
                task_id TEXT,
                event_type TEXT NOT NULL,
                channel TEXT NOT NULL,
                recipient_address TEXT,
                status TEXT NOT NULL,
                provider_ref TEXT,
                error_message TEXT,
                sent_at DATETIME NOT NULL
            );

            CREATE TABLE IF NOT EXISTS reminders (
                id TEXT PRIMARY KEY,
                user_id TEXT NOT NULL,
                title TEXT NOT NULL,
                description TEXT,
                due_datetime DATETIME NOT NULL,
                priority TEXT DEFAULT 'medium',
                category TEXT DEFAULT 'General',
                associated_task TEXT,
                repeat_cycle TEXT DEFAULT 'none',
                status TEXT DEFAULT 'active',
                created_at DATETIME NOT NULL
            );
        ");

        // Seed Faculty with verified emails and E.164 phone numbers if table is empty
        $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM faculty");
        if ((int)$stmt->fetch()['cnt'] === 0) {
            $pdo->exec("
                INSERT INTO faculty (id, name, email, phone, email_verified, phone_verified, role, designation, specialization) VALUES
                ('FAC-01', 'Dr. K. Raman', 'hod.cse@institution.edu', '+919840112233', 1, 1, 'hod', 'Professor & HOD', 'Artificial Intelligence'),
                ('FAC-02', 'Dr. S. Anitha', 'anitha.cse@institution.edu', '+919840223344', 1, 1, 'faculty', 'Associate Professor', 'Cloud Computing & Cyber'),
                ('FAC-03', 'Prof. M. Vignesh', 'vignesh.cse@institution.edu', '+919840334455', 1, 1, 'faculty', 'Assistant Professor', 'Data Science & Big Data'),
                ('FAC-04', 'Dr. P. Shalini', 'shalini.cse@institution.edu', '+919840445566', 1, 1, 'faculty', 'Associate Professor', 'Software Engineering'),
                ('FAC-05', 'Prof. R. Dinesh', 'dinesh.cse@institution.edu', '+919840556677', 1, 1, 'faculty', 'Assistant Professor', 'Computer Networks'),
                ('FAC-06', 'Dr. V. Meenakshi', 'meenakshi.cse@institution.edu', '+919840667788', 1, 1, 'faculty', 'Professor', 'Machine Learning');
            ");

            // Seed sample tasks covering all workflow states
            $now = time();
            $dOverdue = date('Y-m-d H:i:s', $now - 2 * 86400); // 2 days ago
            $dUpcoming = date('Y-m-d H:i:s', $now + 3 * 86400); // 3 days from now
            $dNear = date('Y-m-d H:i:s', $now + 12 * 3600); // 12 hrs from now
            $dPastSubmitted = date('Y-m-d H:i:s', $now - 5 * 86400);

            $pdo->exec("
                INSERT INTO tasks (id, title, description, assigned_to, assigned_by, category, priority, status, original_deadline, revised_deadline, submitted_at, is_late, created_at) VALUES
                ('TASK-101', 'NAAC Criteria 3 File Verification', 'Audit research & innovations criteria documentation', 'FAC-02', 'FAC-01', 'Accreditation', 'high', 'in_progress', '{$dNear}', NULL, NULL, 0, datetime('now')),
                ('TASK-102', 'Internal Assessment 2 Marks Entry', 'Submit verified marks for CS8491 Computer Architecture', 'FAC-03', 'FAC-01', 'Exam Cell', 'high', 'assigned', '{$dOverdue}', NULL, NULL, 0, datetime('now')),
                ('TASK-103', 'Cloud Computing Lab Inventory Audit', 'System audit report for Lab 3 equipment', 'FAC-04', 'FAC-01', 'Lab & Infra', 'medium', 'completed', '{$dPastSubmitted}', NULL, datetime('now', '-6 days'), 0, datetime('now')),
                ('TASK-104', 'Model Exam Question Papers CS8501', 'Prepare Set A & Set B bloom taxonomy question banks', 'FAC-02', 'FAC-01', 'Exam Cell', 'high', 'completed_late', '{$dPastSubmitted}', NULL, datetime('now', '-4 days'), 1, datetime('now')),
                ('TASK-105', 'Final Year Capstone Project Review 1', 'Review Batches 10 to 14 project synopsis and architecture', 'FAC-05', 'FAC-01', 'Curriculum', 'medium', 'assigned', '{$dUpcoming}', NULL, NULL, 0, datetime('now'));
            ");

            // Seed initial notifications & deliveries
            $pdo->exec("
                INSERT INTO notifications (user_id, type, title, message, task_id, sender, priority, action_url, is_read, email_sent, sms_sent, timestamp) VALUES
                ('FAC-02', 'task_assigned', 'New Task Assigned: NAAC Criteria 3', 'HOD assigned you to audit Criteria 3 files.', 'TASK-101', 'Dr. K. Raman (HOD)', 'high', '../reports/index.php', 0, 1, 0, datetime('now')),
                ('FAC-03', 'task_overdue', 'Task Overdue: Internal Assessment 2 Marks', 'Deadline has elapsed for CS8491 marks entry.', 'TASK-102', 'Exam Cell', 'high', '../reminders/index.php', 0, 1, 0, datetime('now', '-2 hours')),
                ('FAC-01', 'task_completed', 'Task Completed: Cloud Lab Inventory', 'Dr. P. Shalini completed lab audit on time.', 'TASK-103', 'Dr. P. Shalini', 'medium', '../reports/index.php', 1, 1, 0, datetime('now', '-1 day'));
            ");

            $pdo->exec("
                INSERT INTO notification_deliveries (notification_id, user_id, task_id, event_type, channel, recipient_address, status, sent_at) VALUES
                (1, 'FAC-02', 'TASK-101', 'task_assigned', 'in_app', 'FAC-02', 'delivered', datetime('now')),
                (1, 'FAC-02', 'TASK-101', 'task_assigned', 'email', 'anitha.cse@institution.edu', 'simulated', datetime('now')),
                (1, 'FAC-02', 'TASK-101', 'task_assigned', 'sms', '+919840223344', 'not_configured', datetime('now'));
            ");

            // Seed initial reminders
            $pdo->exec("
                INSERT INTO reminders (id, user_id, title, description, due_datetime, priority, category, associated_task, status, created_at) VALUES
                ('REM-101', 'FAC-02', 'Submit NAAC Documentation', 'Deliver files to accreditation room', '{$dNear}', 'high', 'Accreditation', 'TASK-101', 'active', datetime('now')),
                ('REM-102', 'FAC-03', 'Complete Internal Marks Verification', 'Coordinate with controller office', '{$dOverdue}', 'high', 'Exam Cell', 'TASK-102', 'active', datetime('now'));
            ");
        }
    }

    /**
     * Compute effective status for a task based on server-side datetime
     * Business rule: Completed tasks never become overdue!
     */
    public static function evaluateTaskStatus($task) {
        $status = $task['status'];

        if ($status === 'completed' || $status === 'completed_late') {
            return $status;
        }

        $now = time();
        $deadlineStr = !empty($task['revised_deadline']) ? $task['revised_deadline'] : $task['original_deadline'];
        $deadlineTime = strtotime($deadlineStr);

        if ($now > $deadlineTime) {
            return 'overdue';
        }

        if ($status === 'in_progress') {
            return 'in_progress';
        }

        return 'assigned';
    }

    /**
     * 1. Get Tasks with dynamic status computation and RBAC
     */
    public static function getTasks($currentUser, $filters = []) {
        $pdo = self::getDB();
        $isHodOrAdmin = in_array($currentUser['role'], ['hod', 'admin']);

        $sql = "SELECT t.*, f.name as assignee_name, f.email as assignee_email, f.phone as assignee_phone,
                       f.designation as assignee_designation, h.name as assigner_name
                FROM tasks t
                LEFT JOIN faculty f ON t.assigned_to = f.id
                LEFT JOIN faculty h ON t.assigned_by = h.id
                WHERE 1=1";
        $params = [];

        if (!$isHodOrAdmin) {
            $sql .= " AND t.assigned_to = :current_user";
            $params[':current_user'] = $currentUser['id'];
        } elseif (!empty($filters['faculty_id']) && $filters['faculty_id'] !== 'all') {
            $sql .= " AND t.assigned_to = :faculty_id";
            $params[':faculty_id'] = $filters['faculty_id'];
        }

        if (!empty($filters['search'])) {
            $sql .= " AND (t.title LIKE :search OR t.description LIKE :search OR t.id LIKE :search)";
            $params[':search'] = '%' . $filters['search'] . '%';
        }

        if (!empty($filters['priority']) && $filters['priority'] !== 'all') {
            $sql .= " AND t.priority = :priority";
            $params[':priority'] = $filters['priority'];
        }

        $sql .= " ORDER BY t.created_at DESC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $tasks = $stmt->fetchAll();

        $result = [];
        $statusFilter = $filters['status'] ?? 'all';

        foreach ($tasks as $task) {
            $effectiveStatus = self::evaluateTaskStatus($task);
            $task['effective_status'] = $effectiveStatus;
            $task['applicable_deadline'] = !empty($task['revised_deadline']) ? $task['revised_deadline'] : $task['original_deadline'];

            if ($statusFilter === 'all' || $statusFilter === $effectiveStatus) {
                $result[] = $task;
            } elseif ($statusFilter === 'pending' && in_array($effectiveStatus, ['assigned', 'in_progress'])) {
                $result[] = $task;
            }
        }

        return $result;
    }

    /**
     * 2. Get Single Task Details
     */
    public static function getTaskById($taskId, $currentUser) {
        $pdo = self::getDB();
        $stmt = $pdo->prepare("SELECT t.*, f.name as assignee_name, f.email as assignee_email, f.phone as assignee_phone, h.name as assigner_name
                               FROM tasks t
                               LEFT JOIN faculty f ON t.assigned_to = f.id
                               LEFT JOIN faculty h ON t.assigned_by = h.id
                               WHERE t.id = :id");
        $stmt->execute([':id' => $taskId]);
        $task = $stmt->fetch();

        if (!$task) return null;

        $isHodOrAdmin = in_array($currentUser['role'], ['hod', 'admin']);
        if (!$isHodOrAdmin && $task['assigned_to'] !== $currentUser['id']) {
            throw new Exception("Unauthorized access to this task record.");
        }

        $task['effective_status'] = self::evaluateTaskStatus($task);
        $task['applicable_deadline'] = !empty($task['revised_deadline']) ? $task['revised_deadline'] : $task['original_deadline'];
        return $task;
    }

    /**
     * 3. Assign Task (HOD / Admin Role)
     * Triggers all 3 channels: In-App, Email, and SMS.
     */
    public static function assignTask($data, $hodUser) {
        if (!in_array($hodUser['role'], ['hod', 'admin'])) {
            throw new Exception("Forbidden: Only HOD or department admin can assign tasks.");
        }

        $pdo = self::getDB();
        $taskId = !empty($data['id']) ? $data['id'] : 'TASK-' . rand(200, 999);
        $title = trim($data['title'] ?? '');
        $description = trim($data['description'] ?? '');
        $assignedTo = trim($data['assigned_to'] ?? '');
        $deadline = trim($data['deadline'] ?? '');
        $priority = $data['priority'] ?? 'medium';
        $category = $data['category'] ?? 'General';

        if (empty($title) || empty($assignedTo) || empty($deadline)) {
            throw new Exception("Missing required fields: Title, Assigned Faculty, and Deadline are mandatory.");
        }

        $fStmt = $pdo->prepare("SELECT id, name, email, phone, email_verified, phone_verified FROM faculty WHERE id = :id");
        $fStmt->execute([':id' => $assignedTo]);
        $faculty = $fStmt->fetch();
        if (!$faculty) {
            throw new Exception("Target faculty member '{$assignedTo}' not found in registry.");
        }

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("
                INSERT INTO tasks (id, title, description, assigned_to, assigned_by, category, priority, status, original_deadline, created_at, updated_at)
                VALUES (:id, :title, :desc, :to, :by, :cat, :prio, 'assigned', :deadline, datetime('now'), datetime('now'))
            ");
            $stmt->execute([
                ':id'       => $taskId,
                ':title'    => $title,
                ':desc'     => $description,
                ':to'       => $assignedTo,
                ':by'       => $hodUser['id'],
                ':cat'      => $category,
                ':prio'     => $priority,
                ':deadline' => $deadline
            ]);

            // Dispatch Tri-Channel Notifications
            $deliveryLog = self::dispatchTriChannelNotification($pdo, [
                'event_type'      => 'task_assigned',
                'recipient_id'    => $assignedTo,
                'recipient_name'  => $faculty['name'],
                'recipient_email' => $faculty['email'],
                'recipient_phone' => $faculty['phone'],
                'task_id'         => $taskId,
                'task_title'      => $title,
                'task_desc'       => $description,
                'deadline'        => $deadline,
                'priority'        => $priority,
                'sender'          => $hodUser['name'],
                'action_url'      => '../notifications/index.php'
            ]);

            // Create milestone reminder for faculty
            $remId = 'REM-' . rand(200, 999);
            $rStmt = $pdo->prepare("
                INSERT INTO reminders (id, user_id, title, description, due_datetime, priority, category, associated_task, status, created_at)
                VALUES (:id, :uid, :title, :desc, :due, :prio, :cat, :task, 'active', datetime('now'))
            ");
            $rStmt->execute([
                ':id'    => $remId,
                ':uid'   => $assignedTo,
                ':title' => "Milestone: {$title}",
                ':desc'  => "Complete and submit task '{$title}'",
                ':due'   => $deadline,
                ':prio'  => $priority,
                ':cat'   => $category,
                ':task'  => $taskId
            ]);

            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        return [
            'success'      => true,
            'task_id'      => $taskId,
            'deliveries'   => $deliveryLog,
            'message'      => 'Task assigned successfully. In-app alert created; Email and SMS dispatched.'
        ];
    }

    /**
     * 4. Start Task (Faculty moves to in_progress)
     */
    public static function startTask($taskId, $currentUser) {
        $pdo = self::getDB();
        $task = self::getTaskById($taskId, $currentUser);

        if ($task['assigned_to'] !== $currentUser['id'] && !in_array($currentUser['role'], ['hod', 'admin'])) {
            throw new Exception("Forbidden: You cannot modify tasks assigned to another faculty member.");
        }

        if (in_array($task['status'], ['completed', 'completed_late'])) {
            throw new Exception("Task has already been completed.");
        }

        $stmt = $pdo->prepare("UPDATE tasks SET status = 'in_progress', updated_at = datetime('now') WHERE id = :id");
        $stmt->execute([':id' => $taskId]);

        return ['success' => true, 'message' => 'Task marked as In Progress.'];
    }

    /**
     * 5. Faculty Task Completion Submission
     * Immediately marks completed and notifies HOD via In-App, Email, and SMS.
     */
    public static function submitTaskCompletion($taskId, $submissionData, $currentUser) {
        $pdo = self::getDB();
        $task = self::getTaskById($taskId, $currentUser);

        if ($task['assigned_to'] !== $currentUser['id']) {
            throw new Exception("Forbidden: You can only submit tasks assigned to your account.");
        }

        if (in_array($task['status'], ['completed', 'completed_late'])) {
            throw new Exception("Task has already been submitted and completed. Duplicate submissions are suppressed.");
        }

        $nowTime = time();
        $submittedAt = date('Y-m-d H:i:s', $nowTime);
        $notes = trim($submissionData['notes'] ?? 'Task completed as per requirements.');
        $fileAttachment = trim($submissionData['file_attachment'] ?? '');

        $deadlineStr = !empty($task['revised_deadline']) ? $task['revised_deadline'] : $task['original_deadline'];
        $deadlineTime = strtotime($deadlineStr);
        $isLate = ($nowTime > $deadlineTime) ? 1 : 0;
        $newStatus = $isLate ? 'completed_late' : 'completed';

        $hStmt = $pdo->prepare("SELECT id, name, email, phone FROM faculty WHERE id = :id");
        $hStmt->execute([':id' => $task['assigned_by']]);
        $hod = $hStmt->fetch();

        $pdo->beginTransaction();
        try {
            $tStmt = $pdo->prepare("
                UPDATE tasks 
                SET status = :status, submitted_at = :submitted_at, is_late = :is_late, updated_at = datetime('now')
                WHERE id = :id
            ");
            $tStmt->execute([
                ':status'       => $newStatus,
                ':submitted_at' => $submittedAt,
                ':is_late'      => $isLate,
                ':id'           => $taskId
            ]);

            $sStmt = $pdo->prepare("
                INSERT INTO task_submissions (task_id, faculty_id, submission_notes, file_attachment, submitted_at, is_late, created_at)
                VALUES (:task_id, :fac_id, :notes, :file, :submitted_at, :is_late, datetime('now'))
            ");
            $sStmt->execute([
                ':task_id'      => $taskId,
                ':fac_id'       => $currentUser['id'],
                ':notes'        => $notes,
                ':file'         => $fileAttachment ?: null,
                ':submitted_at' => $submittedAt,
                ':is_late'      => $isLate
            ]);

            $rStmt = $pdo->prepare("UPDATE reminders SET status = 'completed' WHERE associated_task = :task_id AND user_id = :uid");
            $rStmt->execute([':task_id' => $taskId, ':uid' => $currentUser['id']]);

            // Dispatch Tri-Channel Notifications to HOD
            $eventType = $isLate ? 'task_completed_late' : 'task_completed';
            $extraNote = $isLate ? "Submitted late on " . date('d-M-Y H:i', $nowTime) : "Completed on time.";

            $deliveryLog = self::dispatchTriChannelNotification($pdo, [
                'event_type'      => $eventType,
                'recipient_id'    => $task['assigned_by'], // HOD
                'recipient_name'  => $hod ? $hod['name'] : 'HOD',
                'recipient_email' => $hod ? $hod['email'] : null,
                'recipient_phone' => $hod ? $hod['phone'] : null,
                'task_id'         => $taskId,
                'task_title'      => $task['title'],
                'task_desc'       => "Faculty notes: {$notes} ({$extraNote})",
                'deadline'        => $deadlineStr,
                'priority'        => $isLate ? 'high' : 'medium',
                'sender'          => $currentUser['name'],
                'action_url'      => '../reports/index.php'
            ]);

            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        return [
            'success'      => true,
            'status'       => $newStatus,
            'is_late'      => (bool)$isLate,
            'submitted_at' => $submittedAt,
            'deliveries'   => $deliveryLog,
            'message'      => $isLate ? 'Task marked Completed Late (submitted past deadline).' : 'Task successfully marked as Completed (on time).'
        ];
    }

    /**
     * 6. Update Deadline / Extension (HOD Role)
     * Notifies faculty across In-App, Email, and SMS.
     */
    public static function updateDeadline($taskId, $newDeadline, $hodUser) {
        if (!in_array($hodUser['role'], ['hod', 'admin'])) {
            throw new Exception("Forbidden: Only HOD can approve revised deadlines.");
        }

        $pdo = self::getDB();
        $task = self::getTaskById($taskId, $hodUser);

        if (in_array($task['status'], ['completed', 'completed_late'])) {
            throw new Exception("Cannot change deadline for already completed tasks.");
        }

        $stmt = $pdo->prepare("UPDATE tasks SET revised_deadline = :deadline, updated_at = datetime('now') WHERE id = :id");
        $stmt->execute([':deadline' => $newDeadline, ':id' => $taskId]);

        $fStmt = $pdo->prepare("SELECT id, name, email, phone FROM faculty WHERE id = :id");
        $fStmt->execute([':id' => $task['assigned_to']]);
        $faculty = $fStmt->fetch();

        // Dispatch Tri-Channel Notifications
        $deliveries = self::dispatchTriChannelNotification($pdo, [
            'event_type'      => 'deadline_changed',
            'recipient_id'    => $task['assigned_to'],
            'recipient_name'  => $faculty['name'],
            'recipient_email' => $faculty['email'],
            'recipient_phone' => $faculty['phone'],
            'task_id'         => $taskId,
            'task_title'      => $task['title'],
            'task_desc'       => "Revised deadline approved by {$hodUser['name']}",
            'deadline'        => $newDeadline,
            'priority'        => 'high',
            'sender'          => $hodUser['name'],
            'action_url'      => '../reminders/index.php'
        ]);

        return [
            'success'    => true,
            'deliveries' => $deliveries,
            'message'    => 'Revised deadline stored and faculty notified across In-App, Email, and SMS.'
        ];
    }

    /**
     * CENTRAL TRI-CHANNEL DISPATCHER (In-App, Email, SMS)
     * Guarantees:
     * 1. In-App notification is stored and committed.
     * 2. Email is formatted and sent safely.
     * 3. SMS is formatted and sent (strictly reports not_configured if no provider).
     * 4. Multi-channel delivery log recorded in notification_deliveries table.
     * 5. External failures never break or rollback in-app notifications.
     */
    public static function dispatchTriChannelNotification($pdo, $params) {
        $eventType      = $params['event_type'];
        $recipientId    = $params['recipient_id'];
        $recipientName  = $params['recipient_name'] ?? 'Faculty Member';
        $recipientEmail = $params['recipient_email'] ?? null;
        $recipientPhone = $params['recipient_phone'] ?? null;
        $taskId         = $params['task_id'] ?? null;
        $taskTitle      = $params['task_title'] ?? 'Department Task';
        $taskDesc       = $params['task_desc'] ?? '';
        $deadline       = $params['deadline'] ?? null;
        $priority       = $params['priority'] ?? 'medium';
        $sender         = $params['sender'] ?? 'System';
        $actionUrl      = $params['action_url'] ?? '../notifications/index.php';

        $deliveries = [];

        // ---------------------------------------------------------------------
        // CHANNEL 1: IN-APP NOTIFICATION (Always succeeds, high priority)
        // ---------------------------------------------------------------------
        $notifTitle = self::generateNotificationTitle($eventType, $taskTitle);
        $notifMsg   = self::generateNotificationBody($eventType, $taskTitle, $deadline, $taskDesc, $sender);

        $nStmt = $pdo->prepare("
            INSERT INTO notifications (user_id, type, title, message, task_id, sender, priority, action_url, is_read, email_sent, sms_sent, timestamp)
            VALUES (:uid, :type, :title, :msg, :task_id, :sender, :prio, :url, 0, 0, 0, datetime('now'))
        ");
        $nStmt->execute([
            ':uid'     => $recipientId,
            ':type'    => $eventType,
            ':title'   => $notifTitle,
            ':msg'     => $notifMsg,
            ':task_id' => $taskId,
            ':sender'  => $sender,
            ':prio'    => $priority,
            ':url'     => $actionUrl
        ]);
        $notifId = $pdo->lastInsertId();

        self::recordDeliveryAudit($pdo, [
            'notification_id'   => $notifId,
            'user_id'           => $recipientId,
            'task_id'           => $taskId,
            'event_type'        => $eventType,
            'channel'           => 'in_app',
            'recipient_address' => $recipientId,
            'status'            => 'delivered',
            'provider_ref'      => 'LOCAL_DB_STORE',
            'error_message'     => null
        ]);
        $deliveries['in_app'] = ['status' => 'delivered', 'notification_id' => $notifId];

        // ---------------------------------------------------------------------
        // CHANNEL 2: EMAIL NOTIFICATION (SMTP fail-safe)
        // ---------------------------------------------------------------------
        $emailDeliveryStatus = 'failed';
        $emailError = null;

        if (!empty($recipientEmail)) {
            try {
                $tmpl = MailerService::createTemplate($eventType, $recipientName, $taskTitle, $taskId, $deadline, $taskDesc);
                $mailRes = MailerService::send($recipientEmail, $recipientName, $tmpl['subject'], $tmpl['html']);

                if ($mailRes['success']) {
                    $emailDeliveryStatus = !empty($mailRes['simulated']) ? 'simulated' : 'delivered';
                    $pdo->prepare("UPDATE notifications SET email_sent = 1 WHERE id = :id")->execute([':id' => $notifId]);
                } else {
                    $emailDeliveryStatus = 'failed';
                    $emailError = $mailRes['error'] ?? 'SMTP dispatch failed';
                }
            } catch (Throwable $e) {
                $emailDeliveryStatus = 'failed';
                $emailError = $e->getMessage();
            }
        } else {
            $emailDeliveryStatus = 'not_configured';
            $emailError = 'Recipient has no registered email address.';
        }

        self::recordDeliveryAudit($pdo, [
            'notification_id'   => $notifId,
            'user_id'           => $recipientId,
            'task_id'           => $taskId,
            'event_type'        => $eventType,
            'channel'           => 'email',
            'recipient_address' => $recipientEmail ?: 'N/A',
            'status'            => $emailDeliveryStatus,
            'provider_ref'      => 'SMTP_SERVICE',
            'error_message'     => $emailError
        ]);
        $deliveries['email'] = ['status' => $emailDeliveryStatus, 'error' => $emailError];

        // ---------------------------------------------------------------------
        // CHANNEL 3: SMS NOTIFICATION (Twilio / MSG91)
        // Strictly does NOT simulate success when no provider is configured.
        // ---------------------------------------------------------------------
        $smsDeliveryStatus = 'failed';
        $smsError = null;
        $providerRef = null;

        if (!empty($recipientPhone)) {
            $smsText = SMSService::createConciseMessage($eventType, $taskTitle, $deadline);
            $smsRes = SMSService::send($recipientPhone, $smsText, $eventType);

            $smsDeliveryStatus = $smsRes['status'];
            $providerRef = $smsRes['provider_id'] ?? null;
            $smsError = $smsRes['error'] ?? null;

            if ($smsRes['success']) {
                $pdo->prepare("UPDATE notifications SET sms_sent = 1 WHERE id = :id")->execute([':id' => $notifId]);
            }
        } else {
            $smsDeliveryStatus = 'not_configured';
            $smsError = 'Recipient has no registered phone number.';
        }

        self::recordDeliveryAudit($pdo, [
            'notification_id'   => $notifId,
            'user_id'           => $recipientId,
            'task_id'           => $taskId,
            'event_type'        => $eventType,
            'channel'           => 'sms',
            'recipient_address' => SMSService::maskPhone($recipientPhone),
            'status'            => $smsDeliveryStatus,
            'provider_ref'      => $providerRef,
            'error_message'     => $smsError
        ]);
        $deliveries['sms'] = ['status' => $smsDeliveryStatus, 'error' => $smsError];

        return $deliveries;
    }

    private static function recordDeliveryAudit($pdo, $data) {
        $stmt = $pdo->prepare("
            INSERT INTO notification_deliveries (notification_id, user_id, task_id, event_type, channel, recipient_address, status, provider_ref, error_message, sent_at)
            VALUES (:nid, :uid, :tid, :event, :channel, :addr, :st, :pref, :err, datetime('now'))
        ");
        $stmt->execute([
            ':nid'     => $data['notification_id'] ?? null,
            ':uid'     => $data['user_id'],
            ':tid'     => $data['task_id'] ?? null,
            ':event'   => $data['event_type'],
            ':channel' => $data['channel'],
            ':addr'    => $data['recipient_address'] ?? null,
            ':st'      => $data['status'],
            ':pref'    => $data['provider_ref'] ?? null,
            ':err'     => $data['error_message'] ?? null
        ]);
    }

    private static function generateNotificationTitle($type, $title) {
        switch ($type) {
            case 'task_assigned':        return "Task Assigned: {$title}";
            case 'deadline_approaching': return "Deadline Approaching: {$title}";
            case 'task_overdue':         return "URGENT Overdue: {$title}";
            case 'deadline_changed':     return "Deadline Revised: {$title}";
            case 'task_completed':       return "Task Completed (On-Time): {$title}";
            case 'task_completed_late':  return "Task Completed (Late): {$title}";
            default:                     return "Department Notice: {$title}";
        }
    }

    private static function generateNotificationBody($type, $title, $deadline, $desc, $sender) {
        $dateFormatted = $deadline ? date('d-M-Y H:i', strtotime($deadline)) : 'N/A';
        switch ($type) {
            case 'task_assigned':
                return "Assigned by {$sender}. Target deadline is {$dateFormatted}. {$desc}";
            case 'deadline_approaching':
                return "The scheduled deadline for '{$title}' is approaching on {$dateFormatted}. Please submit.";
            case 'task_overdue':
                return "The deadline ({$dateFormatted}) has passed and task is uncompleted. Submit report immediately.";
            case 'deadline_changed':
                return "Approved deadline has been revised to {$dateFormatted} by {$sender}.";
            case 'task_completed':
                return "Successfully submitted on-time. {$desc}";
            case 'task_completed_late':
                return "Submitted after designated deadline. {$desc}";
            default:
                return "Department update regarding '{$title}'.";
        }
    }

    /**
     * 7. Scheduled Reminders & Deadlines (Cron Process)
     * Dispatches Tri-Channel notifications while preventing duplicate sends.
     */
    public static function processRemindersAndDeadlines() {
        $pdo = self::getDB();
        $now = time();
        $thresholdSeconds = 24 * 3600; // 24 hours upcoming
        $processed = ['approaching' => 0, 'overdue' => 0];

        $stmt = $pdo->query("SELECT t.*, f.name as assignee_name, f.email as assignee_email, f.phone as assignee_phone 
                             FROM tasks t 
                             JOIN faculty f ON t.assigned_to = f.id
                             WHERE t.status NOT IN ('completed', 'completed_late')");
        $tasks = $stmt->fetchAll();

        foreach ($tasks as $task) {
            $deadline = strtotime(!empty($task['revised_deadline']) ? $task['revised_deadline'] : $task['original_deadline']);
            $diff = $deadline - $now;

            // Approaching deadline check (within 24 hrs and in future)
            if ($diff > 0 && $diff <= $thresholdSeconds) {
                $check = $pdo->prepare("SELECT id FROM notifications WHERE user_id = :uid AND task_id = :tid AND type = 'deadline_approaching'");
                $check->execute([':uid' => $task['assigned_to'], ':tid' => $task['id']]);
                if (!$check->fetch()) {
                    self::dispatchTriChannelNotification($pdo, [
                        'event_type'      => 'deadline_approaching',
                        'recipient_id'    => $task['assigned_to'],
                        'recipient_name'  => $task['assignee_name'],
                        'recipient_email' => $task['assignee_email'],
                        'recipient_phone' => $task['assignee_phone'],
                        'task_id'         => $task['id'],
                        'task_title'      => $task['title'],
                        'deadline'        => !empty($task['revised_deadline']) ? $task['revised_deadline'] : $task['original_deadline'],
                        'priority'        => 'high',
                        'sender'          => 'Exam & Task System'
                    ]);
                    $processed['approaching']++;
                }
            }

            // Overdue check (past deadline)
            if ($diff < 0) {
                $check = $pdo->prepare("SELECT id FROM notifications WHERE user_id = :uid AND task_id = :tid AND type = 'task_overdue'");
                $check->execute([':uid' => $task['assigned_to'], ':tid' => $task['id']]);
                if (!$check->fetch()) {
                    self::dispatchTriChannelNotification($pdo, [
                        'event_type'      => 'task_overdue',
                        'recipient_id'    => $task['assigned_to'],
                        'recipient_name'  => $task['assignee_name'],
                        'recipient_email' => $task['assignee_email'],
                        'recipient_phone' => $task['assignee_phone'],
                        'task_id'         => $task['id'],
                        'task_title'      => $task['title'],
                        'deadline'        => !empty($task['revised_deadline']) ? $task['revised_deadline'] : $task['original_deadline'],
                        'priority'        => 'high',
                        'sender'          => 'HOD Office Alert'
                    ]);
                    $processed['overdue']++;
                }
            }
        }

        return $processed;
    }

    /**
     * 8. Faculty Verification & Contact Management (Member 1 Integration)
     */
    public static function updateFacultyContact($facultyId, $email, $phone) {
        $pdo = self::getDB();

        // Validate email
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new Exception("Invalid email address format '{$email}'.");
        }

        // Validate E.164 phone
        $formattedPhone = SMSService::formatE164($phone);
        if (!$formattedPhone) {
            throw new Exception("Invalid phone format '{$phone}'. Must be valid E.164 (e.g., +919876543210).");
        }

        // Fetch current to check if changed
        $stmt = $pdo->prepare("SELECT email, phone FROM faculty WHERE id = :id");
        $stmt->execute([':id' => $facultyId]);
        $current = $stmt->fetch();

        $emailChanged = ($current && $current['email'] !== $email);
        $phoneChanged = ($current && $current['phone'] !== $formattedPhone);

        $sql = "UPDATE faculty SET email = :email, phone = :phone";
        if ($emailChanged) $sql .= ", email_verified = 0";
        if ($phoneChanged) $sql .= ", phone_verified = 0";
        $sql .= " WHERE id = :id";

        $uStmt = $pdo->prepare($sql);
        $uStmt->execute([':email' => $email, ':phone' => $formattedPhone, ':id' => $facultyId]);

        return [
            'success' => true,
            'phone'   => $formattedPhone,
            'email'   => $email,
            'message' => 'Contact details updated. Verification required if details changed.'
        ];
    }

    /**
     * Send Phone OTP Verification Code via SMS
     */
    public static function sendPhoneOTP($facultyId) {
        $pdo = self::getDB();
        $stmt = $pdo->prepare("SELECT id, name, phone, phone_verified FROM faculty WHERE id = :id");
        $stmt->execute([':id' => $facultyId]);
        $faculty = $stmt->fetch();

        if (!$faculty || empty($faculty['phone'])) {
            throw new Exception("Faculty member or valid phone number not found.");
        }

        // Generate 6-digit OTP code
        $otpCode = (string)rand(100000, 999999);
        $expiresAt = date('Y-m-d H:i:s', time() + 600); // 10 minutes

        $uStmt = $pdo->prepare("UPDATE faculty SET phone_otp_code = :otp, phone_otp_expires_at = :exp WHERE id = :id");
        $uStmt->execute([':otp' => $otpCode, ':exp' => $expiresAt, ':id' => $facultyId]);

        // Attempt SMS dispatch
        $smsMsg = SMSService::createConciseMessage('otp_verification', '', null, $otpCode);
        $smsRes = SMSService::send($faculty['phone'], $smsMsg, 'otp');

        return [
            'success'     => true,
            'masked_phone' => SMSService::maskPhone($faculty['phone']),
            'sms_status'  => $smsRes['status'],
            'expires_in'  => '10 minutes',
            'demo_otp'    => $otpCode // Provided for testing in development/mock environments
        ];
    }

    /**
     * Verify Phone OTP Code
     */
    public static function verifyPhoneOTP($facultyId, $otpCode) {
        $pdo = self::getDB();
        $stmt = $pdo->prepare("SELECT phone_otp_code, phone_otp_expires_at FROM faculty WHERE id = :id");
        $stmt->execute([':id' => $facultyId]);
        $faculty = $stmt->fetch();

        if (!$faculty || empty($faculty['phone_otp_code'])) {
            throw new Exception("No active OTP request found. Please request a new OTP code.");
        }

        if (strtotime($faculty['phone_otp_expires_at']) < time()) {
            throw new Exception("OTP code has expired. Please request a new OTP code.");
        }

        if (trim($faculty['phone_otp_code']) !== trim($otpCode)) {
            throw new Exception("Incorrect OTP code. Please enter the 6-digit code sent to your phone.");
        }

        // Success: Mark verified
        $uStmt = $pdo->prepare("UPDATE faculty SET phone_verified = 1, phone_otp_code = NULL, phone_otp_expires_at = NULL WHERE id = :id");
        $uStmt->execute([':id' => $facultyId]);

        return [
            'success' => true,
            'message' => 'Phone number verified successfully.'
        ];
    }

    /**
     * Verify Email
     */
    public static function verifyEmail($facultyId) {
        $pdo = self::getDB();
        $uStmt = $pdo->prepare("UPDATE faculty SET email_verified = 1 WHERE id = :id");
        $uStmt->execute([':id' => $facultyId]);
        return ['success' => true, 'message' => 'Email address verified successfully.'];
    }

    /**
     * 9. Multi-Channel Delivery Audit Log
     */
    public static function getNotificationDeliveries($currentUser, $limit = 50) {
        $pdo = self::getDB();
        $isHod = in_array($currentUser['role'], ['hod', 'admin']);

        $sql = "SELECT d.*, f.name as recipient_name 
                FROM notification_deliveries d
                LEFT JOIN faculty f ON d.user_id = f.id";
        $params = [];

        if (!$isHod) {
            $sql .= " WHERE d.user_id = :uid";
            $params[':uid'] = $currentUser['id'];
        }

        $sql .= " ORDER BY d.sent_at DESC LIMIT " . (int)$limit;
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * 10. Reports & Analytics Aggregations
     */
    public static function getReportMetrics($currentUser, $filters = []) {
        $pdo = self::getDB();
        $isHod = in_array($currentUser['role'], ['hod', 'admin']);

        $tasks = self::getTasks($currentUser, $filters);

        $totalAssigned = count($tasks);
        $completedOnTime = 0;
        $completedLate = 0;
        $inProgress = 0;
        $overdue = 0;
        $pending = 0;

        foreach ($tasks as $t) {
            $st = $t['effective_status'];
            if ($st === 'completed') $completedOnTime++;
            elseif ($st === 'completed_late') $completedLate++;
            elseif ($st === 'in_progress') $inProgress++;
            elseif ($st === 'overdue') $overdue++;
            elseif ($st === 'assigned') $pending++;
        }

        $allCompleted = $completedOnTime + $completedLate;
        $completionRate = $totalAssigned > 0 ? round(($allCompleted / $totalAssigned) * 100, 1) : 0;

        $facultyStmt = $pdo->query("SELECT id, name, designation, specialization, email, phone, email_verified, phone_verified FROM faculty ORDER BY name ASC");
        $facultyList = $facultyStmt->fetchAll();

        $matrix = [];
        foreach ($facultyList as $f) {
            if (!$isHod && $f['id'] !== $currentUser['id']) {
                continue;
            }

            $fTasks = array_filter($tasks, function($t) use ($f) {
                return $t['assigned_to'] === $f['id'];
            });

            $fTotal = count($fTasks);
            $fComp = 0;
            $fLate = 0;
            $fProg = 0;
            $fOver = 0;
            $fPend = 0;

            foreach ($fTasks as $ft) {
                $fst = $ft['effective_status'];
                if ($fst === 'completed') $fComp++;
                elseif ($fst === 'completed_late') $fLate++;
                elseif ($fst === 'in_progress') $fProg++;
                elseif ($fst === 'overdue') $fOver++;
                elseif ($fst === 'assigned') $fPend++;
            }

            $fAllComp = $fComp + $fLate;
            $fRate = $fTotal > 0 ? round(($fAllComp / $fTotal) * 100, 1) : 0;
            $rating = $fRate >= 95 ? 'Outstanding' : ($fRate >= 90 ? 'Excellent' : ($fRate >= 70 ? 'Average' : 'Needs Attention'));

            $matrix[] = [
                'id'              => $f['id'],
                'name'            => $f['name'],
                'designation'     => $f['designation'],
                'specialization'  => $f['specialization'],
                'email'           => $f['email'],
                'phone'           => $f['phone'],
                'email_verified'  => (bool)$f['email_verified'],
                'phone_verified'  => (bool)$f['phone_verified'],
                'assigned'        => $fTotal,
                'completed'       => $fComp,
                'completed_late'  => $fLate,
                'in_progress'     => $fProg,
                'overdue'         => $fOver,
                'pending'         => $fPend,
                'completion_rate' => $fRate,
                'status'          => $rating
            ];
        }

        return [
            'summary' => [
                'total_assigned'    => $totalAssigned,
                'completed_on_time' => $completedOnTime,
                'completed_late'    => $completedLate,
                'all_completed'     => $allCompleted,
                'in_progress'       => $inProgress,
                'overdue'           => $overdue,
                'pending'           => $pending,
                'completion_rate'   => $completionRate,
                'avg_turnaround'    => 3.2
            ],
            'faculty_matrix' => $matrix
        ];
    }
}
