<?php
/**
 * CSE Department TaskHub - Scheduled Deadline & Personal Reminder Runner
 * 
 * PHP version 8.2+ (CLI Execution Only)
 * 
 * Scheduled execution runner designed for Windows Task Scheduler or cron.
 * 1. Scans upcoming departmental task deadlines (default: 72h ahead).
 * 2. Scans pending personal reminders that have reached their scheduled remind time.
 * 3. Enforces 24-hour duplicate prevention to prevent reminder spamming.
 * 4. Dispatches multi-channel notifications (In-App DB + Gmail SMTP, SMS log).
 * 5. Strictly rejects non-CLI web browser execution.
 * 
 * =============================================================================
 * WINDOWS TASK SCHEDULER SETUP FOR LARAGON:
 * =============================================================================
 * One-line Command (Run in elevated PowerShell / Command Prompt):
 * schtasks /create /tn "CSEDepartmentTaskHub_Reminders" /tr "\"C:\laragon\bin\php\php-8.3.33-Win32-vs16-x64\php.exe\" \"C:\laragon\www\CSEDepartmentTaskHub\cron\send_reminders.php\"" /sc hourly /mo 1 /ru SYSTEM
 * 
 * GUI Configuration:
 * - Program/script : C:\laragon\bin\php\php-8.3.33-Win32-vs16-x64\php.exe
 * - Arguments      : C:\laragon\www\CSEDepartmentTaskHub\cron\send_reminders.php
 * - Start in       : C:\laragon\www\CSEDepartmentTaskHub
 * - Trigger        : Daily or Hourly recurrence
 * =============================================================================
 */

declare(strict_types=1);

// -----------------------------------------------------------------------------
// Security Guard: Restrict strictly to CLI execution
// -----------------------------------------------------------------------------
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo "403 Forbidden: Access denied. This script can only be executed via the command-line interface (CLI).\n";
    exit(1);
}

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/notifications.php';

// Parse CLI command-line options
$shortOpts = "h:vf";
$longOpts  = [
    "hours-ahead::",
    "force",
    "dry-run",
    "verbose"
];
$options = getopt($shortOpts, $longOpts) ?: [];

$hoursAhead        = isset($options['hours-ahead']) ? (int)$options['hours-ahead'] : (isset($options['h']) ? (int)$options['h'] : 72);
$isForce           = isset($options['force']) || isset($options['f']);
$isDryRun          = isset($options['dry-run']);
$isVerbose         = isset($options['verbose']) || isset($options['v']);
$preventDuplicates = !$isForce;

$startTime = microtime(true);
$runTimestamp = date('Y-m-d H:i:s');

echo "======================================================================\n";
echo "CSE Department TaskHub - Scheduled Reminder Runner\n";
echo "======================================================================\n";
echo "Execution Time : {$runTimestamp}\n";
echo "Scan Window    : Approaching tasks within {$hoursAhead} hours\n";
echo "Duplicate Guard: " . ($preventDuplicates ? "Active (24-Hour Idempotency Window)" : "DISABLED (--force mode)") . "\n";
echo "Dry Run Mode   : " . ($isDryRun ? "YES (Simulation only)" : "NO (Live Dispatch)") . "\n";
echo "Channels Active: In-App DB (Yes) | Email (SMTP: " . (SMTP_ENABLED ? 'ENABLED' : 'DISABLED') . ") | SMS (" . SMS_PROVIDER . " mode)\n";
echo "----------------------------------------------------------------------\n\n";

// -----------------------------------------------------------------------------
// Part 1: Department Task Deadline Reminders
// -----------------------------------------------------------------------------
echo "[1/2] Scanning Department Tasks Approaching Deadlines...\n";

$taskSummary = [
    'scanned' => 0,
    'sent'    => 0,
    'skipped' => 0,
    'errors'  => 0
];

try {
    $taskSql = "
        SELECT 
            ta.id AS assignment_id,
            ta.assigned_to,
            t.id AS task_id,
            t.title AS task_title,
            t.due_date,
            t.priority,
            t.category,
            u.full_name AS faculty_name,
            u.email AS faculty_email
        FROM task_assignments ta
        JOIN tasks t ON ta.task_id = t.id
        JOIN users u ON ta.assigned_to = u.id
        WHERE ta.status IN ('pending', 'in_progress')
          AND t.status NOT IN ('completed', 'cancelled')
          AND t.due_date IS NOT NULL
          AND t.due_date >= NOW()
          AND t.due_date <= DATE_ADD(NOW(), INTERVAL :hours HOUR)
        ORDER BY t.due_date ASC
    ";
    $assignments = db_fetch_all($taskSql, [':hours' => $hoursAhead]);
    $taskSummary['scanned'] = count($assignments);

    echo "      Found {$taskSummary['scanned']} assignment(s) approaching deadline within {$hoursAhead}h.\n";

    foreach ($assignments as $idx => $asgn) {
        $aid   = (int)$asgn['assignment_id'];
        $uid   = (int)$asgn['assigned_to'];
        $title = $asgn['task_title'];
        $name  = $asgn['faculty_name'];
        $due   = format_datetime($asgn['due_date']);

        if ($preventDuplicates && was_recently_reminded($uid, 'task_assignments', $aid, 24)) {
            $taskSummary['skipped']++;
            echo "      - [SKIP DUPLICATE] #{$aid} '{$title}' -> {$name} (Already reminded in past 24h)\n";
            continue;
        }

        if ($isDryRun) {
            $taskSummary['sent']++;
            echo "      - [DRY RUN] Would remind #{$aid} '{$title}' -> {$name} ({$due})\n";
            continue;
        }

        $res = send_task_deadline_reminder($aid);
        if (!empty($res['in_app'])) {
            $taskSummary['sent']++;
            $emailStatus = $res['email']['status'] ?? 'skipped';
            echo "      - [SENT] Task #{$aid} '{$title}' -> {$name} (In-App: OK, Email: {$emailStatus})\n";
        } else {
            $taskSummary['errors']++;
            echo "      - [FAIL] Task #{$aid} '{$title}' -> {$name} (Error: " . ($res['error'] ?? 'unknown') . ")\n";
        }
    }
} catch (Throwable $e) {
    echo "      [ERROR] Department tasks scan exception: " . $e->getMessage() . "\n";
    $taskSummary['errors']++;
}

// -----------------------------------------------------------------------------
// Part 2: Faculty Personal Reminders
// -----------------------------------------------------------------------------
echo "\n[2/2] Scanning Due Personal Reminders...\n";

$personalSummary = [
    'scanned' => 0,
    'sent'    => 0,
    'skipped' => 0,
    'errors'  => 0
];

try {
    $personalSql = "
        SELECT 
            pr.id,
            pr.user_id,
            pr.task_id,
            pr.title,
            pr.note,
            pr.remind_at,
            u.full_name AS faculty_name,
            u.email AS faculty_email,
            t.title AS task_title
        FROM personal_reminders pr
        JOIN users u ON pr.user_id = u.id
        LEFT JOIN tasks t ON pr.task_id = t.id
        WHERE pr.status = 'pending'
          AND pr.remind_at <= NOW()
        ORDER BY pr.remind_at ASC
    ";
    $duePersonal = db_fetch_all($personalSql);
    $personalSummary['scanned'] = count($duePersonal);

    echo "      Found {$personalSummary['scanned']} due personal reminder(s).\n";

    foreach ($duePersonal as $idx => $rem) {
        $rid   = (int)$rem['id'];
        $uid   = (int)$rem['user_id'];
        $title = $rem['title'];
        $name  = $rem['faculty_name'];
        $time  = format_datetime($rem['remind_at']);

        if ($preventDuplicates && was_recently_reminded($uid, 'personal_reminders', $rid, 24)) {
            $personalSummary['skipped']++;
            echo "      - [SKIP DUPLICATE] Reminder #{$rid} '{$title}' -> {$name} (Already alerted in past 24h)\n";
            continue;
        }

        if ($isDryRun) {
            $personalSummary['sent']++;
            echo "      - [DRY RUN] Would alert Reminder #{$rid} '{$title}' -> {$name} ({$time})\n";
            continue;
        }

        $res = send_personal_reminder_alert($rid);
        if (!empty($res['in_app'])) {
            $personalSummary['sent']++;
            $emailStatus = $res['email']['status'] ?? 'skipped';
            echo "      - [SENT] Reminder #{$rid} '{$title}' -> {$name} (In-App: OK, Email: {$emailStatus})\n";
        } else {
            $personalSummary['errors']++;
            echo "      - [FAIL] Reminder #{$rid} '{$title}' -> {$name} (Error: " . ($res['error'] ?? 'unknown') . ")\n";
        }
    }
} catch (Throwable $e) {
    echo "      [ERROR] Personal reminders scan exception: " . $e->getMessage() . "\n";
    $personalSummary['errors']++;
}

$elapsed = round(microtime(true) - $startTime, 3);

// -----------------------------------------------------------------------------
// Audit Log Record
// -----------------------------------------------------------------------------
if (!$isDryRun) {
    try {
        log_activity(
            'cron_reminders_run',
            'system',
            0,
            [
                'task_reminders'     => $taskSummary,
                'personal_reminders' => $personalSummary,
                'elapsed_seconds'    => $elapsed,
                'hours_ahead'        => $hoursAhead,
                'force'              => $isForce
            ],
            null
        );
    } catch (Throwable $e) {
        // Non-blocking log
    }
}

// -----------------------------------------------------------------------------
// Summary Report
// -----------------------------------------------------------------------------
echo "\n======================================================================\n";
echo "REMINDER RUNNER EXECUTION SUMMARY\n";
echo "======================================================================\n";
printf("  %-32s : Scanned: %d | Sent: %d | Skipped: %d | Errors: %d\n", "Department Task Deadlines", $taskSummary['scanned'], $taskSummary['sent'], $taskSummary['skipped'], $taskSummary['errors']);
printf("  %-32s : Scanned: %d | Sent: %d | Skipped: %d | Errors: %d\n", "Faculty Personal Reminders", $personalSummary['scanned'], $personalSummary['sent'], $personalSummary['skipped'], $personalSummary['errors']);
echo "----------------------------------------------------------------------\n";
echo "  Total Reminders Dispatched     : " . ($taskSummary['sent'] + $personalSummary['sent']) . "\n";
echo "  Total Duplicate Skips (24h)    : " . ($taskSummary['skipped'] + $personalSummary['skipped']) . "\n";
echo "  Execution Duration             : {$elapsed} seconds\n";
echo "======================================================================\n";

exit(($taskSummary['errors'] > 0 || $personalSummary['errors'] > 0) ? 1 : 0);
