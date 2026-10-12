<?php
/**
 * CSE Department TaskHub - Three-Channel Notification System Core
 * 
 * PHP version 8.2+
 * Orchestrates:
 * 1. Channel 1: In-App Database Notifications (notifications table)
 * 2. Channel 2: Configurable SMTP Mailer (HTML + text emails to users.email)
 * 3. Channel 3: Configurable SMS Gateway (Twilio / MSG91 to faculty_profiles.phone)
 * 
 * Includes recipient isolation, unread counters, mark-as-read actions,
 * delivery logging, credential protection, and non-blocking failure tolerance.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/sms.php';

// -----------------------------------------------------------------------------
// 1. Core Multi-Channel Dispatcher
// -----------------------------------------------------------------------------

/**
 * Dispatches a notification across In-App DB, Email, and SMS channels.
 * 
 * Guarantees that in-app notification persists even if email or SMS delivery fails.
 * 
 * @param int         $userId     Target user ID (from users table)
 * @param string      $title      Notification title / subject
 * @param string      $message    Detailed notification text
 * @param string      $type       task_assigned|submission_received|submission_reviewed|reminder|system
 * @param string|null $entityType tasks|task_assignments|task_submissions
 * @param int|null    $entityId   Entity reference ID
 * @param array       $options    Additional metadata, custom URL, deadline, etc.
 * 
 * @return array{notification_id: int, in_app: bool, email: array, sms: array}
 */
function notify_user(
    int $userId,
    string $title,
    string $message,
    string $type = 'system',
    ?string $entityType = null,
    ?int $entityId = null,
    array $options = []
): array {
    $result = [
        'notification_id' => 0,
        'in_app'          => false,
        'email'           => ['status' => 'skipped', 'recipient' => '', 'error' => null],
        'sms'             => ['status' => 'skipped', 'recipient' => '', 'error' => null]
    ];

    if ($userId <= 0) {
        return $result;
    }

    // -------------------------------------------------------------------------
    // Channel 1: In-App Database Notification (Always Attempted First)
    // -------------------------------------------------------------------------
    try {
        $insertSql = "
            INSERT INTO notifications (user_id, title, message, type, entity_type, entity_id, is_read, created_at)
            VALUES (:uid, :title, :message, :type, :etype, :eid, 0, NOW())
        ";
        $stmt = db_query($insertSql, [
            ':uid'     => $userId,
            ':title'   => mb_substr($title, 0, 200),
            ':message' => $message,
            ':type'    => $type,
            ':etype'   => $entityType,
            ':eid'     => $entityId
        ]);

        $notificationId = (int)db_last_insert_id();
        $result['notification_id'] = $notificationId;
        $result['in_app'] = true;
    } catch (Throwable $e) {
        error_log("[CSEDepartmentTaskHub Notifications] In-App DB insert failed for user {$userId}: " . $e->getMessage());
        return $result;
    }

    // -------------------------------------------------------------------------
    // Fetch Recipient Profile & Contact Information
    // -------------------------------------------------------------------------
    $recipient = null;
    try {
        $userSql = "
            SELECT 
                u.id, 
                u.full_name, 
                u.email, 
                u.status,
                fp.phone, 
                fp.designation,
                fp.department
            FROM users u
            LEFT JOIN faculty_profiles fp ON fp.user_id = u.id
            WHERE u.id = :uid
            LIMIT 1
        ";
        $recipient = db_fetch_one($userSql, [':uid' => $userId]);
    } catch (Throwable $e) {
        error_log("[CSEDepartmentTaskHub Notifications] Failed to fetch recipient info for user {$userId}: " . $e->getMessage());
    }

    if (!$recipient) {
        return $result;
    }

    // Determine target action URL for external links
    $actionRelativeUrl = $options['action_url'] ?? get_notification_target_url([
        'entity_type' => $entityType,
        'entity_id'   => $entityId,
        'type'        => $type
    ]);

    $baseUrl = defined('APP_BASE_URL') ? rtrim(APP_BASE_URL, '/') : 'http://localhost/CSEDepartmentTaskHub';
    $fullActionUrl = (str_starts_with($actionRelativeUrl, 'http://') || str_starts_with($actionRelativeUrl, 'https://'))
        ? $actionRelativeUrl
        : $baseUrl . '/' . ltrim($actionRelativeUrl, '/');

    // -------------------------------------------------------------------------
    // Channel 2: Email Notification via Configurable SMTP Mailer
    // -------------------------------------------------------------------------
    if (!empty($recipient['email'])) {
        try {
            $emailSubject = sprintf('[%s] %s', APP_SHORT_NAME, $title);
            $htmlBody = build_notification_email_html($recipient, $title, $message, $type, $fullActionUrl, $options);
            $plainTextBody = build_notification_email_text($recipient, $title, $message, $fullActionUrl, $options);

            $mailer = new SmtpMailer();
            $emailRes = $mailer->send($recipient['email'], $recipient['full_name'], $emailSubject, $htmlBody, $plainTextBody);

            $emailStatus = 'failed';
            if ($emailRes['success']) {
                $emailStatus = ($emailRes['driver'] === 'log') ? 'logged' : 'sent';
            }

            $result['email'] = [
                'status'    => $emailStatus,
                'driver'    => $emailRes['driver'],
                'recipient' => $recipient['email'],
                'error'     => $emailRes['error']
            ];
        } catch (Throwable $e) {
            $safeError = str_replace(defined('SMTP_PASS') ? SMTP_PASS : '', '***', $e->getMessage());
            error_log("[CSEDepartmentTaskHub Notifications] Email channel exception for {$recipient['email']}: {$safeError}");
            $result['email'] = [
                'status'    => 'failed',
                'recipient' => $recipient['email'],
                'error'     => $safeError
            ];
        }
    }

    // -------------------------------------------------------------------------
    // Channel 3: SMS Notification via Configurable Twilio / MSG91 Gateway
    // -------------------------------------------------------------------------
    if (!empty($recipient['phone'])) {
        try {
            $smsText = sprintf('[%s] %s: %s View: %s', APP_SHORT_NAME, $title, $message, $fullActionUrl);
            $smsGateway = new SmsGateway();
            $smsRes = $smsGateway->send($recipient['phone'], $smsText);

            $result['sms'] = [
                'status'    => $smsRes['success'] ? 'sent' : 'failed',
                'provider'  => $smsRes['provider'],
                'recipient' => $smsRes['recipient'],
                'error'     => $smsRes['error']
            ];
        } catch (Throwable $e) {
            $safeError = $e->getMessage();
            error_log("[CSEDepartmentTaskHub Notifications] SMS channel exception for {$recipient['phone']}: {$safeError}");
            $result['sms'] = [
                'status'    => 'failed',
                'recipient' => $recipient['phone'],
                'error'     => $safeError
            ];
        }
    }

    // -------------------------------------------------------------------------
    // Audit Logging
    // -------------------------------------------------------------------------
    try {
        if (function_exists('log_activity')) {
            log_activity(
                'notification_dispatch',
                'notifications',
                $result['notification_id'],
                [
                    'target_user_id' => $userId,
                    'type'           => $type,
                    'in_app'         => $result['in_app'],
                    'email_status'   => $result['email']['status'],
                    'sms_status'     => $result['sms']['status']
                ]
            );
        }
    } catch (Throwable) {
        // Non-critical audit logging failure ignored
    }

    return $result;
}

// -----------------------------------------------------------------------------
// 2. Query & User State Helpers
// -----------------------------------------------------------------------------

/**
 * Get count of unread notifications for a specific user
 */
function get_unread_notification_count(int $userId): int
{
    if ($userId <= 0) {
        return 0;
    }

    try {
        $sql = "SELECT COUNT(*) FROM notifications WHERE user_id = :uid AND is_read = 0";
        return (int)db_fetch_value($sql, [':uid' => $userId]);
    } catch (Throwable $e) {
        error_log("[CSEDepartmentTaskHub] Failed to get unread count: " . $e->getMessage());
        return 0;
    }
}

/**
 * Retrieve notifications belonging to a specific faculty user with optional filter
 * 
 * @param int         $userId  Logged-in faculty ID
 * @param string|null $filter  all|unread|read
 * @param int         $limit
 * @param int         $offset
 * 
 * @return array<array<string, mixed>>
 */
function get_user_notifications(int $userId, ?string $filter = null, int $limit = 50, int $offset = 0): array
{
    if ($userId <= 0) {
        return [];
    }

    try {
        $sql = "SELECT * FROM notifications WHERE user_id = :uid";
        $params = [':uid' => $userId];

        if ($filter === 'unread') {
            $sql .= " AND is_read = 0";
        } elseif ($filter === 'read') {
            $sql .= " AND is_read = 1";
        }

        $sql .= " ORDER BY created_at DESC, id DESC LIMIT {$limit} OFFSET {$offset}";

        return db_fetch_all($sql, $params);
    } catch (Throwable $e) {
        error_log("[CSEDepartmentTaskHub] Failed to fetch notifications: " . $e->getMessage());
        return [];
    }
}

/**
 * Mark a single notification as read, with strict user ownership validation
 */
function mark_notification_as_read(int $notificationId, int $userId): bool
{
    if ($notificationId <= 0 || $userId <= 0) {
        return false;
    }

    try {
        $sql = "UPDATE notifications SET is_read = 1, read_at = NOW() WHERE id = :nid AND user_id = :uid";
        return db_execute($sql, [':nid' => $notificationId, ':uid' => $userId]);
    } catch (Throwable $e) {
        error_log("[CSEDepartmentTaskHub] Failed to mark notification as read: " . $e->getMessage());
        return false;
    }
}

/**
 * Mark a single notification as unread, with strict user ownership validation
 */
function mark_notification_as_unread(int $notificationId, int $userId): bool
{
    if ($notificationId <= 0 || $userId <= 0) {
        return false;
    }

    try {
        $sql = "UPDATE notifications SET is_read = 0, read_at = NULL WHERE id = :nid AND user_id = :uid";
        return db_execute($sql, [':nid' => $notificationId, ':uid' => $userId]);
    } catch (Throwable $e) {
        error_log("[CSEDepartmentTaskHub] Failed to mark notification as unread: " . $e->getMessage());
        return false;
    }
}

/**
 * Mark ALL unread notifications as read for a given faculty user
 */
function mark_all_notifications_as_read(int $userId): bool
{
    if ($userId <= 0) {
        return false;
    }

    try {
        $sql = "UPDATE notifications SET is_read = 1, read_at = NOW() WHERE user_id = :uid AND is_read = 0";
        return db_execute($sql, [':uid' => $userId]);
    } catch (Throwable $e) {
        error_log("[CSEDepartmentTaskHub] Failed to mark all notifications as read: " . $e->getMessage());
        return false;
    }
}

/**
 * Delete a notification with strict user ownership validation
 */
function delete_notification(int $notificationId, int $userId): bool
{
    if ($notificationId <= 0 || $userId <= 0) {
        return false;
    }

    try {
        $sql = "DELETE FROM notifications WHERE id = :nid AND user_id = :uid";
        return db_execute($sql, [':nid' => $notificationId, ':uid' => $userId]);
    } catch (Throwable $e) {
        error_log("[CSEDepartmentTaskHub] Failed to delete notification: " . $e->getMessage());
        return false;
    }
}

/**
 * Resolve target navigation destination link for a notification
 */
function get_notification_target_url(array $notification): string
{
    $entityType = $notification['entity_type'] ?? null;
    $entityId   = (int)($notification['entity_id'] ?? 0);
    $type       = $notification['type'] ?? '';

    if ($entityType === 'task_assignments' && $entityId > 0) {
        return 'submissions/submit.php?assignment_id=' . $entityId;
    }

    if ($entityType === 'personal_reminders') {
        return 'reminders.php';
    }

    if ($entityType === 'task_submissions' && $entityId > 0) {
        // If entity is submission, look up its assignment_id
        $sub = db_fetch_one("SELECT assignment_id FROM task_submissions WHERE id = :sid", [':sid' => $entityId]);
        if ($sub && !empty($sub['assignment_id'])) {
            return 'submissions/history.php?assignment_id=' . (int)$sub['assignment_id'];
        }
        return 'submissions/index.php';
    }

    if ($entityType === 'tasks' && $entityId > 0) {
        return 'submissions/index.php';
    }

    return 'submissions/index.php';
}

// -----------------------------------------------------------------------------
// 3. Email Template Builders
// -----------------------------------------------------------------------------

function build_notification_email_html(array $user, string $title, string $message, string $type, string $actionUrl, array $options): string
{
    $name = htmlspecialchars($user['full_name'] ?? 'Faculty Member', ENT_QUOTES, 'UTF-8');
    $safeTitle = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
    $safeMessage = nl2br(htmlspecialchars($message, ENT_QUOTES, 'UTF-8'));
    $safeUrl = htmlspecialchars($actionUrl, ENT_QUOTES, 'UTF-8');

    // Determine badge and color by type
    $typeConfig = match ($type) {
        'task_assigned'       => ['#0d6efd', 'NEW TASK ASSIGNMENT'],
        'submission_reviewed' => ['#198754', 'DELIVERABLE EVALUATION UPDATE'],
        'reminder'            => ['#d63384', 'DEADLINE REMINDER'],
        default               => ['#495057', 'DEPARTMENT NOTICE']
    };

    $badgeColor = $typeConfig[0];
    $badgeText  = $typeConfig[1];
    $deadlineHtml = '';
    if (!empty($options['deadline'])) {
        $safeDeadline = htmlspecialchars($options['deadline'], ENT_QUOTES, 'UTF-8');
        $deadlineHtml = "<p style='margin: 8px 0; color: #dc3545; font-weight: 600;'><strong>Target Deadline:</strong> {$safeDeadline}</p>";
    }

    return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{$safeTitle}</title>
</head>
<body style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; background-color: #f4f6f9; margin: 0; padding: 24px; color: #212529;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width: 620px; margin: 0 auto; background-color: #ffffff; border-radius: 8px; overflow: hidden; box-shadow: 0 2px 8px rgba(0,0,0,0.06); border: 1px solid #e9ecef;">
        <!-- Header -->
        <tr>
            <td style="background-color: #1a2238; padding: 24px 30px; text-align: left; border-bottom: 3px solid #0d6efd;">
                <h2 style="margin: 0; color: #ffffff; font-size: 18px; font-weight: 700; letter-spacing: 0.5px;">CSE Department TaskHub</h2>
                <p style="margin: 4px 0 0; color: #adb5bd; font-size: 12px; text-transform: uppercase; letter-spacing: 1px;">Department of Computer Science &amp; Engineering</p>
            </td>
        </tr>
        <!-- Body -->
        <tr>
            <td style="padding: 30px;">
                <div style="display: inline-block; background-color: {$badgeColor}; color: #ffffff; font-size: 11px; font-weight: 700; padding: 4px 10px; border-radius: 4px; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 16px;">
                    {$badgeText}
                </div>
                <h3 style="margin: 0 0 16px; color: #1a2238; font-size: 20px;">{$safeTitle}</h3>
                <p style="margin: 0 0 16px; color: #495057; font-size: 15px; line-height: 1.5;">Dear {$name},</p>
                <div style="background-color: #f8f9fa; border-left: 4px solid {$badgeColor}; padding: 16px 20px; margin-bottom: 20px; border-radius: 0 6px 6px 0; font-size: 14px; line-height: 1.6; color: #2b3035;">
                    {$safeMessage}
                    {$deadlineHtml}
                </div>
                <div style="text-align: center; margin: 28px 0;">
                    <a href="{$safeUrl}" style="background-color: #0d6efd; color: #ffffff; font-size: 14px; font-weight: 600; text-decoration: none; padding: 12px 28px; border-radius: 6px; display: inline-block; box-shadow: 0 2px 4px rgba(13,110,253,0.3);">
                        Open in TaskHub &rarr;
                    </a>
                </div>
                <p style="font-size: 12px; color: #6c757d; line-height: 1.4; margin-top: 24px; border-top: 1px solid #e9ecef; padding-top: 16px;">
                    If the button does not work, copy and paste this link into your browser:<br>
                    <a href="{$safeUrl}" style="color: #0d6efd; word-break: break-all;">{$safeUrl}</a>
                </p>
            </td>
        </tr>
        <!-- Footer -->
        <tr>
            <td style="background-color: #f8f9fa; padding: 18px 30px; text-align: center; font-size: 11px; color: #6c757d; border-top: 1px solid #e9ecef;">
                This is an automated departmental notification from CSE Department TaskHub.<br>
                Please do not reply directly to this email.
            </td>
        </tr>
    </table>
</body>
</html>
HTML;
}

function build_notification_email_text(array $user, string $title, string $message, string $actionUrl, array $options): string
{
    $name = $user['full_name'] ?? 'Faculty Member';
    $deadline = !empty($options['deadline']) ? "\nDeadline: " . $options['deadline'] : '';

    return <<<TEXT
[CSE Department TaskHub]
{$title}

Dear {$name},

{$message}{$deadline}

You can view the details and submit required deliverables at:
{$actionUrl}

---
Department of Computer Science & Engineering
Automated Notification System
TEXT;
}

// -----------------------------------------------------------------------------
// 4. Deadline Reminder Dispatchers
// -----------------------------------------------------------------------------

/**
 * Dispatch an individual deadline reminder for a specific task assignment
 */
function send_task_deadline_reminder(int $assignmentId): array
{
    if ($assignmentId <= 0) {
        return ['success' => false, 'error' => 'Invalid assignment ID'];
    }

    try {
        $sql = "
            SELECT 
                ta.id AS assignment_id,
                ta.assigned_to,
                t.title AS task_title,
                t.due_date,
                t.category,
                t.priority
            FROM task_assignments ta
            JOIN tasks t ON ta.task_id = t.id
            WHERE ta.id = :aid
        ";
        $asgn = db_fetch_one($sql, [':aid' => $assignmentId]);
        if (!$asgn) {
            return ['success' => false, 'error' => 'Assignment not found'];
        }

        $dueFormatted = format_datetime($asgn['due_date']);
        $title = "Deadline Reminder: {$asgn['task_title']}";
        $message = "Target completion deadline for '{$asgn['task_title']}' is {$dueFormatted}. Please ensure all deliverable evidence and calculation matrices are submitted on time.";

        return notify_user(
            (int)$asgn['assigned_to'],
            $title,
            $message,
            'reminder',
            'task_assignments',
            $assignmentId,
            [
                'deadline'   => $dueFormatted,
                'action_url' => "submissions/submit.php?assignment_id={$assignmentId}"
            ]
        );
    } catch (Throwable $e) {
        error_log("[CSEDepartmentTaskHub Notifications] Reminder error: " . $e->getMessage());
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Checks if a reminder notification was already sent to a user for an entity in the past X hours.
 * Prevents duplicate reminder spam within 24 hours.
 */
function was_recently_reminded(int $userId, string $entityType, int $entityId, int $hoursWindow = 24): bool
{
    if ($userId <= 0 || $entityId <= 0 || empty($entityType)) {
        return false;
    }

    try {
        $sql = "
            SELECT id FROM notifications 
            WHERE user_id = :uid 
              AND type = 'reminder' 
              AND entity_type = :etype 
              AND entity_id = :eid 
              AND created_at >= DATE_SUB(NOW(), INTERVAL :hours HOUR)
            LIMIT 1
        ";
        $row = db_fetch_one($sql, [
            ':uid'   => $userId,
            ':etype' => $entityType,
            ':eid'   => $entityId,
            ':hours' => $hoursWindow
        ]);
        return !empty($row);
    } catch (Throwable $e) {
        error_log("[CSEDepartmentTaskHub] Duplicate reminder check failed: " . $e->getMessage());
        return false;
    }
}

/**
 * Scan and dispatch reminders for tasks approaching their deadline.
 * Supports optional 24-hour duplicate prevention.
 * 
 * @param int  $hoursAhead         Window in hours (e.g. 72 hours / 3 days ahead)
 * @param bool $preventDuplicates  If true, skips assignments already alerted in last 24h
 * @return array{total_scanned: int, sent_count: int, skipped_duplicates: int, results: array}
 */
function send_due_task_reminders(int $hoursAhead = 72, bool $preventDuplicates = true): array
{
    $summary = [
        'total_scanned'      => 0,
        'sent_count'         => 0,
        'skipped_duplicates' => 0,
        'results'            => []
    ];

    try {
        $sql = "
            SELECT 
                ta.id AS assignment_id,
                ta.assigned_to,
                t.title AS task_title,
                t.due_date
            FROM task_assignments ta
            JOIN tasks t ON ta.task_id = t.id
            WHERE ta.status IN ('pending', 'in_progress')
              AND t.status NOT IN ('completed', 'cancelled')
              AND t.due_date IS NOT NULL
              AND t.due_date >= NOW()
              AND t.due_date <= DATE_ADD(NOW(), INTERVAL :hours HOUR)
            ORDER BY t.due_date ASC
        ";
        $assignments = db_fetch_all($sql, [':hours' => $hoursAhead]);
        $summary['total_scanned'] = count($assignments);

        foreach ($assignments as $asgn) {
            $aid = (int)$asgn['assignment_id'];
            $uid = (int)$asgn['assigned_to'];

            if ($preventDuplicates && was_recently_reminded($uid, 'task_assignments', $aid, 24)) {
                $summary['skipped_duplicates']++;
                continue;
            }

            $res = send_task_deadline_reminder($aid);
            $summary['results'][] = $res;
            if (!empty($res['in_app'])) {
                $summary['sent_count']++;
            }
        }
    } catch (Throwable $e) {
        error_log("[CSEDepartmentTaskHub Notifications] Batch task reminder scan failure: " . $e->getMessage());
    }

    return $summary;
}

/**
 * Dispatch an individual personal reminder alert
 */
function send_personal_reminder_alert(int $reminderId): array
{
    if ($reminderId <= 0) {
        return ['success' => false, 'error' => 'Invalid reminder ID'];
    }

    try {
        $sql = "
            SELECT 
                pr.*,
                t.title AS task_title
            FROM personal_reminders pr
            LEFT JOIN tasks t ON pr.task_id = t.id
            WHERE pr.id = :rid
        ";
        $rem = db_fetch_one($sql, [':rid' => $reminderId]);
        if (!$rem) {
            return ['success' => false, 'error' => 'Personal reminder not found'];
        }

        $dueFormatted = format_datetime($rem['remind_at']);
        $title = "Personal Reminder: {$rem['title']}";
        $message = "Personal reminder alert for '{$rem['title']}'. Scheduled due time: {$dueFormatted}.";
        if (!empty($rem['task_title'])) {
            $message .= "\nLinked Department Task: '{$rem['task_title']}'";
        }
        if (!empty($rem['note'])) {
            $message .= "\nChecklist / Notes: {$rem['note']}";
        }

        return notify_user(
            (int)$rem['user_id'],
            $title,
            $message,
            'reminder',
            'personal_reminders',
            $reminderId,
            [
                'deadline'   => $dueFormatted,
                'action_url' => 'reminders.php'
            ]
        );
    } catch (Throwable $e) {
        error_log("[CSEDepartmentTaskHub Notifications] Personal reminder error: " . $e->getMessage());
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Scan and dispatch alerts for due personal reminders.
 * Supports optional 24-hour duplicate prevention.
 * 
 * @param bool $preventDuplicates If true, skips personal reminders already alerted in last 24h
 * @return array{total_scanned: int, sent_count: int, skipped_duplicates: int, results: array}
 */
function send_due_personal_reminders(bool $preventDuplicates = true): array
{
    $summary = [
        'total_scanned'      => 0,
        'sent_count'         => 0,
        'skipped_duplicates' => 0,
        'results'            => []
    ];

    try {
        $sql = "
            SELECT id, user_id, title, remind_at
            FROM personal_reminders
            WHERE status = 'pending'
              AND remind_at <= NOW()
            ORDER BY remind_at ASC
        ";
        $reminders = db_fetch_all($sql);
        $summary['total_scanned'] = count($reminders);

        foreach ($reminders as $rem) {
            $rid = (int)$rem['id'];
            $uid = (int)$rem['user_id'];

            if ($preventDuplicates && was_recently_reminded($uid, 'personal_reminders', $rid, 24)) {
                $summary['skipped_duplicates']++;
                continue;
            }

            $res = send_personal_reminder_alert($rid);
            $summary['results'][] = $res;
            if (!empty($res['in_app'])) {
                $summary['sent_count']++;
            }
        }
    } catch (Throwable $e) {
        error_log("[CSEDepartmentTaskHub Notifications] Batch personal reminder scan failure: " . $e->getMessage());
    }

    return $summary;
}

