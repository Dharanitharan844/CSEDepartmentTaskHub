<?php
/**
 * CSE Department TaskHub - Scheduled Reminder & Deadline Processing
 * Member 4: Notifications, Reminders & Reports
 * 
 * Execution:
 * CLI (Cron / Windows Task Scheduler):
 * php C:\xampp\htdocs\CSEDepartmentTaskHub\cron\process_reminders.php
 * 
 * Webhook / Trigger:
 * GET http://localhost/CSEDepartmentTaskHub/api/cron_reminders.php
 */

require_once dirname(__DIR__) . '/includes/TaskWorkflowService.php';

$isCli = (php_sapi_name() === 'cli');

try {
    $results = TaskWorkflowService::processRemindersAndDeadlines();
    $timestamp = date('Y-m-d H:i:s');
    $output = "[{$timestamp}] Processed reminders successfully. Dispatched {$results['approaching']} approaching deadline notifications and {$results['overdue']} overdue alerts.\n";

    // Write to logs
    $logDir = dirname(__DIR__) . '/logs';
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0777, true);
    }
    @file_put_contents($logDir . '/cron_reminders.log', $output, FILE_APPEND);

    if ($isCli) {
        echo $output;
    } else {
        header('Content-Type: application/json');
        echo json_encode([
            'success' => true,
            'timestamp' => $timestamp,
            'processed' => $results,
            'message' => 'Scheduled deadline check completed.'
        ]);
    }
} catch (Throwable $e) {
    $err = "[" . date('Y-m-d H:i:s') . "] CRON_ERROR: " . $e->getMessage() . "\n";
    @file_put_contents(dirname(__DIR__) . '/logs/cron_reminders.log', $err, FILE_APPEND);
    if ($isCli) {
        fwrite(STDERR, $err);
        exit(1);
    } else {
        http_response_code(500);
        header('Content-Type: application/json');
        echo json_encode(['error' => $e->getMessage()]);
    }
}
