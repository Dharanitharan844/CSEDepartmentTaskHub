<?php
/**
 * CSE Department TaskHub - Secure Attachment Download Controller
 * 
 * PHP version 8.2+
 * Enforces role and ownership authorization checks before streaming
 * deliverable documents and audit artifacts.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth.php';

// Authentication Guard
require_login();

$userId = current_user_id();
$attachmentId = (int)($_GET['id'] ?? 0);

if ($attachmentId <= 0) {
    http_response_code(400);
    die('Invalid attachment identifier.');
}

// Fetch attachment metadata and associated task/assignment ownership
$sql = "
    SELECT 
        a.id,
        a.task_id,
        a.submission_id,
        a.uploaded_by,
        a.file_name,
        a.original_name,
        a.file_path,
        a.file_size,
        a.mime_type,
        ta.assigned_to,
        t.created_by AS task_creator_id
    FROM task_attachments a
    LEFT JOIN task_submissions ts ON a.submission_id = ts.id
    LEFT JOIN task_assignments ta ON ts.assignment_id = ta.id
    LEFT JOIN tasks t ON a.task_id = t.id
    WHERE a.id = :id
    LIMIT 1
";

$attachment = db_fetch_one($sql, [':id' => $attachmentId]);

if (!$attachment) {
    http_response_code(404);
    die('Attachment not found in system records.');
}

// Authorization Policy:
// 1. HOD or System Admin can download any departmental attachment.
// 2. The uploading faculty member can download their own files.
// 3. The faculty member assigned to the task can download.
$isAuthorized = (
    is_hod() || 
    is_admin() || 
    ((int)$attachment['uploaded_by'] === $userId) || 
    ((int)$attachment['assigned_to'] === $userId) ||
    ((int)$attachment['task_creator_id'] === $userId)
);

// If not yet authorized, check if current user is an assigned faculty member for this task
if (!$isAuthorized && !empty($attachment['task_id'])) {
    $assignedCheck = db_fetch_one(
        "SELECT 1 FROM task_assignments WHERE task_id = :task_id AND assigned_to = :user_id LIMIT 1",
        [':task_id' => (int)$attachment['task_id'], ':user_id' => $userId]
    );
    if ($assignedCheck) {
        $isAuthorized = true;
    }
}

if (!$isAuthorized) {
    http_response_code(403);
    die('Access Denied. You do not have permission to download this academic deliverable.');
}

// Locate file on server disk
$targetPath = UPLOADS_PATH . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $attachment['file_path']);

if (!file_exists($targetPath)) {
    // Fallback: check directly in tasks or submissions folder
    $fallbackTasks = UPLOADS_PATH . DIRECTORY_SEPARATOR . 'tasks' . DIRECTORY_SEPARATOR . $attachment['file_name'];
    $fallbackSubmissions = UPLOADS_PATH . DIRECTORY_SEPARATOR . 'submissions' . DIRECTORY_SEPARATOR . $attachment['file_name'];
    if (file_exists($fallbackTasks)) {
        $targetPath = $fallbackTasks;
    } elseif (file_exists($fallbackSubmissions)) {
        $targetPath = $fallbackSubmissions;
    } else {
        http_response_code(404);
        die('The requested file artifact could not be located on the storage server.');
    }
}

// Strict path traversal defense: verify file is strictly inside UPLOADS_PATH
$realUploads = realpath(UPLOADS_PATH);
$realTarget = realpath($targetPath);
if (!$realTarget || !$realUploads || !str_starts_with($realTarget, $realUploads)) {
    http_response_code(403);
    die('Access Denied. Insecure file path detected.');
}

// Clear any previous output buffers to avoid corrupting binary download
while (ob_get_level() > 0) {
    ob_end_clean();
}

$safeDownloadName = basename($attachment['original_name']);
// Sanitize filename for HTTP header
$safeDownloadName = str_replace(['"', "\r", "\n"], '', $safeDownloadName);

header('Content-Description: File Transfer');
header('Content-Type: ' . ($attachment['mime_type'] ?: 'application/octet-stream'));
header('Content-Disposition: attachment; filename="' . $safeDownloadName . '"');
header('Content-Transfer-Encoding: binary');
header('Expires: 0');
header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
header('Pragma: public');
header('Content-Length: ' . filesize($targetPath));

readfile($targetPath);
exit;
