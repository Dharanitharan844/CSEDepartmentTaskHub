<?php
/**
 * CSE Department TaskHub - Task Workflow API Endpoint
 * Integration points for Member 2 (Task Assignment) & Member 3 (Faculty Completion)
 * 
 * Supports:
 * - GET ?action=list (with search, priority, status filters, strictly RBAC-scoped)
 * - GET ?action=get&id=...
 * - POST action=assign (HOD only)
 * - POST action=start (Faculty: moves to in_progress)
 * - POST action=submit (Faculty: immediate completion, on-time vs late calculation)
 * - POST action=update_deadline (HOD only: deadline extension)
 */

require_once __DIR__ . '/config.php';

$user = requireAuth();
$method = $_SERVER['REQUEST_METHOD'];

try {
    if ($method === 'GET') {
        $action = $_GET['action'] ?? 'list';

        if ($action === 'list') {
            $filters = [
                'status'     => $_GET['status'] ?? 'all',
                'priority'   => $_GET['priority'] ?? 'all',
                'search'     => $_GET['search'] ?? '',
                'faculty_id' => $_GET['faculty_id'] ?? 'all'
            ];
            $tasks = TaskWorkflowService::getTasks($user, $filters);
            sendJsonResponse([
                'success' => true,
                'currentUser' => $user,
                'count'   => count($tasks),
                'tasks'   => $tasks
            ]);
        }

        if ($action === 'get') {
            $taskId = $_GET['id'] ?? '';
            if (empty($taskId)) {
                sendJsonResponse(['error' => 'Missing task ID.'], 400);
            }
            $task = TaskWorkflowService::getTaskById($taskId, $user);
            if (!$task) {
                sendJsonResponse(['error' => 'Task not found.'], 404);
            }
            sendJsonResponse(['success' => true, 'task' => $task]);
        }

        sendJsonResponse(['error' => 'Invalid action.'], 400);
    }

    if ($method === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
        $action = $input['action'] ?? '';

        // 1. Assign Task (HOD only)
        if ($action === 'assign') {
            $data = $input['data'] ?? $input;
            $res = TaskWorkflowService::assignTask($data, $user);
            sendJsonResponse($res);
        }

        // 2. Start Task (Faculty moves to in_progress)
        if ($action === 'start') {
            $taskId = $input['task_id'] ?? $input['id'] ?? '';
            $res = TaskWorkflowService::startTask($taskId, $user);
            sendJsonResponse($res);
        }

        // 3. Submit Task Completion (Faculty immediately completes, on-time/late calculated)
        if ($action === 'submit') {
            $taskId = $input['task_id'] ?? $input['id'] ?? '';
            $submissionData = [
                'notes'           => $input['notes'] ?? 'Task completed as required.',
                'file_attachment' => $input['file_attachment'] ?? ''
            ];
            $res = TaskWorkflowService::submitTaskCompletion($taskId, $submissionData, $user);
            sendJsonResponse($res);
        }

        // 4. Update Deadline (HOD only)
        if ($action === 'update_deadline') {
            $taskId = $input['task_id'] ?? $input['id'] ?? '';
            $newDeadline = $input['deadline'] ?? '';
            if (empty($taskId) || empty($newDeadline)) {
                sendJsonResponse(['error' => 'Task ID and new deadline are required.'], 400);
            }
            $res = TaskWorkflowService::updateDeadline($taskId, $newDeadline, $user);
            sendJsonResponse($res);
        }

        sendJsonResponse(['error' => 'Invalid action specified.'], 400);
    }
} catch (Throwable $e) {
    sendJsonResponse(['error' => $e->getMessage()], 400);
}
