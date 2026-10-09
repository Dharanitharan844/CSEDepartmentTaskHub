<?php
/**
 * CSE Department TaskHub - Authentication & Role Adapter
 * Member 1 Integration Point
 * 
 * Supports:
 * - GET: Returns current authenticated user and session role
 * - GET ?action=deliveries: Multi-channel delivery audit logs
 * - POST action=switch_profile: Allows switching active user profile for testing RBAC
 * - POST action=update_contact: Updates email and E.164 phone
 * - POST action=send_phone_otp: Generates and dispatches phone OTP
 * - POST action=verify_phone_otp: Verifies 6-digit phone OTP
 * - POST action=verify_email: Confirms email verification
 */

require_once __DIR__ . '/config.php';

$method = $_SERVER['REQUEST_METHOD'];
$user = getCurrentUser();

if ($method === 'GET') {
    $action = $_GET['action'] ?? 'current';

    if ($action === 'deliveries') {
        $deliveries = TaskWorkflowService::getNotificationDeliveries($user);
        sendJsonResponse([
            'success'    => true,
            'count'      => count($deliveries),
            'deliveries' => $deliveries
        ]);
    }

    $pdo = getDBConnection();
    $stmt = $pdo->query("SELECT id, name, email, phone, email_verified, phone_verified, role, designation, specialization FROM faculty ORDER BY role DESC, name ASC");
    $facultyList = $stmt->fetchAll();

    sendJsonResponse([
        'currentUser'       => $user,
        'availableProfiles' => $facultyList
    ]);
}

if ($method === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $action = $input['action'] ?? 'switch_profile';

    try {
        if ($action === 'switch_profile') {
            $targetId = $input['user_id'] ?? '';
            $pdo = getDBConnection();
            $stmt = $pdo->prepare("SELECT id, name, email, phone, role, designation FROM faculty WHERE id = :id");
            $stmt->execute([':id' => $targetId]);
            $faculty = $stmt->fetch();

            if (!$faculty) {
                sendJsonResponse(['error' => 'Faculty member not found.'], 404);
            }

            $_SESSION['user_id'] = $faculty['id'];
            $_SESSION['user_role'] = $faculty['role'];
            $_SESSION['user_name'] = $faculty['name'];
            $_SESSION['user_email'] = $faculty['email'];
            $_SESSION['user_phone'] = $faculty['phone'];
            $_SESSION['user_designation'] = $faculty['designation'];

            sendJsonResponse([
                'success' => true,
                'currentUser' => getCurrentUser(),
                'message' => "Switched active session to {$faculty['name']} ({$faculty['role']})."
            ]);
        }

        if ($action === 'update_contact') {
            $email = trim($input['email'] ?? '');
            $phone = trim($input['phone'] ?? '');
            $res = TaskWorkflowService::updateFacultyContact($user['id'], $email, $phone);
            sendJsonResponse($res);
        }

        if ($action === 'send_phone_otp') {
            $res = TaskWorkflowService::sendPhoneOTP($user['id']);
            sendJsonResponse($res);
        }

        if ($action === 'verify_phone_otp') {
            $otp = trim($input['otp'] ?? '');
            $res = TaskWorkflowService::verifyPhoneOTP($user['id'], $otp);
            sendJsonResponse($res);
        }

        if ($action === 'verify_email') {
            $res = TaskWorkflowService::verifyEmail($user['id']);
            sendJsonResponse($res);
        }

        sendJsonResponse(['error' => 'Invalid action specified.'], 400);

    } catch (Throwable $e) {
        sendJsonResponse(['error' => $e->getMessage()], 400);
    }
}
