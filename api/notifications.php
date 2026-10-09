<?php
/**
 * CSE Department TaskHub - Notifications API Endpoint
 * Member 4: Notifications, Reminders & Reports
 * 
 * Supports:
 * - GET ?filter=(all|unread|task_assigned|deadline_approaching|task_overdue|submission_reviewed)
 * - GET ?action=unread_count
 * - POST action=mark_read (id)
 * - POST action=mark_all_read
 * - POST action=create (data)
 */

require_once __DIR__ . '/config.php';

$user = getCurrentUser();
$method = $_SERVER['REQUEST_METHOD'];
$pdo = getDBConnection();

// Fallback message if DB is not yet set up
if (!$pdo) {
    // When DB is offline, return response indicating mock fallback is recommended
    sendJsonResponse([
        'status' => 'mock_recommended',
        'message' => 'Database connection not initialized. Use TaskHubConfig.USE_MOCK_DATA = true for frontend standalone development.'
    ]);
}

try {
    if ($method === 'GET') {
        $action = $_GET['action'] ?? 'list';

        if ($action === 'unread_count') {
            $stmt = $pdo->prepare("SELECT COUNT(*) as unread_count FROM notifications WHERE user_id = :uid AND is_read = 0");
            $stmt->execute([':uid' => $user['id']]);
            $row = $stmt->fetch();
            sendJsonResponse(['count' => (int)$row['unread_count']]);
        }

        // List notifications with filter
        $filter = $_GET['filter'] ?? 'all';
        $sql = "SELECT id, type, title, message, task_id, sender, timestamp, is_read, priority, action_url 
                FROM notifications WHERE user_id = :uid";
        $params = [':uid' => $user['id']];

        if ($filter === 'unread') {
            $sql .= " AND is_read = 0";
        } elseif ($filter !== 'all') {
            $sql .= " AND type = :filter_type";
            $params[':filter_type'] = $filter;
        }

        $sql .= " ORDER BY timestamp DESC LIMIT 50";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $results = $stmt->fetchAll();

        sendJsonResponse($results);
    }

    if ($method === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
        $action = $input['action'] ?? '';

        if ($action === 'mark_read') {
            $id = $input['id'] ?? '';
            $now = date('Y-m-d H:i:s');
            $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1, read_at = :read_at WHERE id = :id AND user_id = :uid");
            $stmt->execute([':read_at' => $now, ':id' => $id, ':uid' => $user['id']]);
            sendJsonResponse(['success' => true]);
        }

        if ($action === 'mark_all_read') {
            $now = date('Y-m-d H:i:s');
            $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1, read_at = :read_at WHERE user_id = :uid");
            $stmt->execute([':read_at' => $now, ':uid' => $user['id']]);
            sendJsonResponse(['success' => true]);
        }

        if ($action === 'create') {
            $data = $input['data'] ?? [];
            $targetUser = $data['user_id'] ?? $user['id'];
            $now = date('Y-m-d H:i:s');
            $stmt = $pdo->prepare("INSERT INTO notifications (user_id, type, title, message, task_id, sender, priority, action_url, timestamp, is_read, read_at, email_sent) 
                                   VALUES (:uid, :type, :title, :message, :task_id, :sender, :priority, :action_url, :timestamp, 0, NULL, 0)");
            $stmt->execute([
                ':uid'        => $targetUser,
                ':type'       => $data['type'] ?? 'task_assigned',
                ':title'      => $data['title'] ?? '',
                ':message'    => $data['message'] ?? '',
                ':task_id'    => $data['taskId'] ?? null,
                ':sender'     => $data['sender'] ?? 'System',
                ':priority'   => $data['priority'] ?? 'medium',
                ':action_url' => $data['actionUrl'] ?? null,
                ':timestamp'  => $now
            ]);
            sendJsonResponse(['success' => true, 'id' => $pdo->lastInsertId()]);
        }

        sendJsonResponse(['error' => 'Invalid action'], 400);
    }

} catch (PDOException $e) {
    sendJsonResponse(['error' => 'Database error: ' . $e->getMessage()], 500);
}
