<?php
/**
 * CSE Department TaskHub - Faculty Notifications Portal
 *
 * PHP version 8.2+
 * Displays in-app notifications belonging exclusively to the
 * authenticated user.
 *
 * Cancelled tasks:
 * - Keep their notifications visible.
 * - Hide Open Task / Deliverable buttons.
 * - Show a Task Cancelled label.
 */

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/notifications.php';

// Route Guard
require_login();

$userId = current_user_id();
$pageTitle = 'My Notifications & Alerts';
$activeNav = 'notifications';

// ------------------------------------------------------------
// 1. Handle POST Actions
// ------------------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $submittedToken = $_POST['csrf_token'] ?? null;

    $isAjax =
        (
            !empty($_SERVER['HTTP_X_REQUESTED_WITH'])
            && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest'
        )
        || (
            !empty($_SERVER['CONTENT_TYPE'])
            && str_contains($_SERVER['CONTENT_TYPE'], 'application/json')
        );

    if (!validate_csrf_token($submittedToken)) {

        if ($isAjax) {
            json_response([
                'success' => false,
                'error' => 'Security token (CSRF) expired. Please refresh.'
            ], 403);
        }

        set_flash(
            'danger',
            'Security validation failed (CSRF). Please try again.'
        );

        redirect('notifications.php');
    }

    $action = sanitize_input($_POST['action'] ?? '');
    $targetId = (int)($_POST['notification_id'] ?? 0);

    if ($action === 'mark_read' && $targetId > 0) {

        $ok = mark_notification_as_read($targetId, $userId);

        if ($isAjax) {
            json_response([
                'success' => $ok,
                'unread_count' => get_unread_notification_count($userId)
            ]);
        }

        set_flash('success', 'Notification marked as read.');
        redirect('notifications.php');
    }

    if ($action === 'mark_unread' && $targetId > 0) {

        $ok = mark_notification_as_unread($targetId, $userId);

        if ($isAjax) {
            json_response([
                'success' => $ok,
                'unread_count' => get_unread_notification_count($userId)
            ]);
        }

        set_flash('info', 'Notification marked as unread.');
        redirect('notifications.php');
    }

    if ($action === 'mark_all_read') {

        $ok = mark_all_notifications_as_read($userId);

        if ($isAjax) {
            json_response([
                'success' => $ok,
                'unread_count' => 0
            ]);
        }

        set_flash(
            'success',
            'All notifications have been marked as read.'
        );

        redirect('notifications.php');
    }

    if ($action === 'delete' && $targetId > 0) {

        $ok = delete_notification($targetId, $userId);

        if ($isAjax) {
            json_response([
                'success' => $ok,
                'unread_count' => get_unread_notification_count($userId)
            ]);
        }

        set_flash('info', 'Notification removed.');
        redirect('notifications.php');
    }

    redirect('notifications.php');
}

// ------------------------------------------------------------
// 2. Fetch Notifications and Metrics
// ------------------------------------------------------------

$filter = sanitize_input($_GET['filter'] ?? 'all');

if (!in_array($filter, ['all', 'unread', 'read'], true)) {
    $filter = 'all';
}

$unreadCount = get_unread_notification_count($userId);

$totalCount = (int)db_fetch_value(
    "SELECT COUNT(*) FROM notifications WHERE user_id = :uid",
    [':uid' => $userId]
);

$readCount = max(0, $totalCount - $unreadCount);

$notifications = get_user_notifications(
    $userId,
    ($filter === 'all' ? null : $filter),
    100
);

// ------------------------------------------------------------
// 3. Identify Cancelled Tasks Linked to Notifications
// ------------------------------------------------------------

// These arrays allow us to check cancelled tasks in batches,
// rather than executing a query for every notification.

$notificationTargetUrls = [];
$notificationReferences = [];

$referenceIds = [
    'tasks' => [],
    'task_assignments' => [],
    'task_submissions' => []
];

foreach ($notifications as $notification) {

    $notificationId = (int)$notification['id'];

    $targetUrl = get_notification_target_url($notification);

    $notificationTargetUrls[$notificationId] = $targetUrl;

    // Support common notification reference column names.
    $entityType = (string)(
        $notification['related_type']
        ?? $notification['entity_type']
        ?? $notification['related_entity_type']
        ?? ''
    );

    $entityId = (int)(
        $notification['related_id']
        ?? $notification['entity_id']
        ?? $notification['related_entity_id']
        ?? 0
    );

    // Normalize singular entity names.
    $entityType = match ($entityType) {
        'task' => 'tasks',
        'task_assignment' => 'task_assignments',
        'task_submission' => 'task_submissions',
        default => $entityType
    };

    // For old notifications, extract the reference from the URL
    // if the entity reference is unavailable.

    if (
        (!isset($referenceIds[$entityType]) || $entityId <= 0)
        && is_string($targetUrl)
        && $targetUrl !== ''
    ) {

        $path = trim(
            (string)(parse_url($targetUrl, PHP_URL_PATH) ?: ''),
            '/'
        );

        $queryParams = [];

        parse_str(
            (string)(parse_url($targetUrl, PHP_URL_QUERY) ?: ''),
            $queryParams
        );

        if (
            str_ends_with($path, 'tasks/view.php')
            || str_ends_with($path, 'tasks/edit.php')
        ) {

            $entityType = 'tasks';
            $entityId = (int)($queryParams['id'] ?? 0);

        } elseif (
            str_ends_with($path, 'submissions/submit.php')
            || str_ends_with($path, 'submissions/history.php')
        ) {

            $entityType = 'task_assignments';
            $entityId = (int)($queryParams['assignment_id'] ?? 0);

        } elseif (
            str_ends_with($path, 'submissions/review.php')
        ) {

            $entityType = 'task_submissions';
            $entityId = (int)($queryParams['highlight'] ?? 0);
        }
    }

    if (
        isset($referenceIds[$entityType])
        && $entityId > 0
    ) {

        $notificationReferences[$notificationId] = [
            $entityType,
            $entityId
        ];

        $referenceIds[$entityType][$entityId] = $entityId;
    }
}

// ------------------------------------------------------------
// 4. Fetch Cancelled Records From Database
// ------------------------------------------------------------

$cancelledReferences = [
    'tasks' => [],
    'task_assignments' => [],
    'task_submissions' => []
];

foreach ($referenceIds as $entityType => $ids) {

    if (empty($ids)) {
        continue;
    }

    $placeholders = implode(
        ',',
        array_fill(0, count($ids), '?')
    );

    $query = match ($entityType) {

        'tasks' => "
            SELECT id AS reference_id
            FROM tasks
            WHERE status = 'cancelled'
              AND id IN ($placeholders)
        ",

        'task_assignments' => "
            SELECT ta.id AS reference_id
            FROM task_assignments ta
            JOIN tasks t ON t.id = ta.task_id
            WHERE t.status = 'cancelled'
              AND ta.id IN ($placeholders)
        ",

        'task_submissions' => "
            SELECT ts.id AS reference_id
            FROM task_submissions ts
            JOIN tasks t ON t.id = ts.task_id
            WHERE t.status = 'cancelled'
              AND ts.id IN ($placeholders)
        "
    };

    $rows = db_fetch_all(
        $query,
        array_values($ids)
    );

    foreach ($rows as $row) {

        $cancelledReferences[$entityType][
            (int)$row['reference_id']
        ] = true;
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<!-- Notifications Header -->

<div class="row align-items-center mb-4">

    <div class="col-md-7">

        <div class="d-flex align-items-center gap-2 mb-1">

            <span class="d-inline-flex align-items-center justify-content-center bg-primary bg-opacity-10 text-primary rounded-3 p-2">
                <i class="bi bi-bell-fill fs-4"></i>
            </span>

            <h1 class="h3 fw-bold mb-0">
                Department Notifications &amp; Alerts
            </h1>

        </div>

        <p class="text-secondary small mb-0">
            Real-time delivery of task delegations, deadline updates,
            and HOD deliverable reviews.
        </p>

    </div>

    <div class="col-md-5 text-md-end mt-3 mt-md-0">

        <?php if ($unreadCount > 0): ?>

            <form action="<?= base_url('notifications.php') ?>"
                  method="POST"
                  class="d-inline">

                <?= csrf_field() ?>

                <input type="hidden"
                       name="action"
                       value="mark_all_read">

                <button type="submit"
                        class="btn btn-sm btn-outline-primary shadow-sm"
                        id="btn-mark-all-read">

                    <i class="bi bi-check2-all me-1"></i>
                    Mark All as Read

                </button>

            </form>

        <?php endif; ?>

        <a href="<?= base_url('submissions/index.php') ?>"
           class="btn btn-sm btn-light border shadow-sm ms-1">

            <i class="bi bi-kanban me-1"></i>
            My Tasks

        </a>

    </div>

</div>

<!-- Notification Filters -->

<div class="card shadow-sm border-0 mb-4">

    <div class="card-header bg-white py-2 border-bottom">

        <ul class="nav nav-pills card-header-pills">

            <li class="nav-item">

                <a class="nav-link <?= ($filter === 'all') ? 'active fw-semibold' : 'text-secondary' ?>"
                   href="<?= base_url('notifications.php?filter=all') ?>">

                    All

                    <span class="badge <?= ($filter === 'all') ? 'bg-light text-dark' : 'bg-secondary-subtle text-secondary' ?> ms-1">
                        <?= $totalCount ?>
                    </span>

                </a>

            </li>

            <li class="nav-item">

                <a class="nav-link <?= ($filter === 'unread') ? 'active fw-semibold' : 'text-secondary' ?>"
                   href="<?= base_url('notifications.php?filter=unread') ?>">

                    Unread

                    <span class="badge <?= ($filter === 'unread') ? 'bg-light text-dark' : 'bg-danger text-white' ?> ms-1">
                        <?= $unreadCount ?>
                    </span>

                </a>

            </li>

            <li class="nav-item">

                <a class="nav-link <?= ($filter === 'read') ? 'active fw-semibold' : 'text-secondary' ?>"
                   href="<?= base_url('notifications.php?filter=read') ?>">

                    Read

                    <span class="badge <?= ($filter === 'read') ? 'bg-light text-dark' : 'bg-secondary-subtle text-secondary' ?> ms-1">
                        <?= $readCount ?>
                    </span>

                </a>

            </li>

        </ul>

    </div>

    <!-- Notifications List -->

    <div class="card-body p-0">

        <?php if (empty($notifications)): ?>

            <div class="text-center py-5">

                <div class="d-inline-flex align-items-center justify-content-center bg-light rounded-circle p-4 mb-3 text-muted">

                    <i class="bi bi-bell-slash fs-1"></i>

                </div>

                <h5 class="fw-semibold text-secondary mb-1">
                    No notifications found
                </h5>

                <p class="text-muted small mb-3">

                    <?php if ($filter === 'unread'): ?>

                        You're all caught up!
                        You have no unread notifications at this time.

                    <?php else: ?>

                        Notifications regarding task assignments,
                        review feedback, and reminders will appear here.

                    <?php endif; ?>

                </p>

                <a href="<?= base_url('submissions/index.php') ?>"
                   class="btn btn-primary btn-sm">

                    <i class="bi bi-file-earmark-arrow-up me-1"></i>
                    View Assigned Deliverables

                </a>

            </div>

        <?php else: ?>

            <div class="list-group list-group-flush"
                 id="notification-list">

                <?php foreach ($notifications as $notif):

                    $isUnread = ((int)$notif['is_read'] === 0);

                    $notificationId = (int)$notif['id'];

                    $targetUrl = $notificationTargetUrls[$notificationId] ?? null;

                    $type = $notif['type'] ?? 'system';

                    $reference = $notificationReferences[$notificationId] ?? null;

                    // Determine whether this notification belongs
                    // to a task which is now cancelled.

                    $taskIsCancelled =
                        $reference !== null
                        && isset(
                            $cancelledReferences[
                                $reference[0]
                            ][
                                $reference[1]
                            ]
                        );

                    // Cancellation notifications themselves are
                    // informational, not actionable.

                    $isCancellationAlert = str_starts_with(
                        (string)($notif['title'] ?? ''),
                        'Task Cancelled:'
                    );

                    $hideTaskButton =
                        $taskIsCancelled || $isCancellationAlert;

                    // Notification icon, color, and label.

                    $iconData = match ($type) {

                        'task_assigned' => [
                            'bi-clipboard2-plus-fill',
                            'text-primary',
                            'bg-primary-subtle',
                            'Task Assigned'
                        ],

                        'submission_received' => [
                            'bi-file-earmark-check-fill',
                            'text-info',
                            'bg-info-subtle',
                            'Submission Received'
                        ],

                        'submission_reviewed' => [
                            (
                                str_contains(
                                    strtolower($notif['title']),
                                    'approved'
                                )
                                ? 'bi-check-circle-fill'
                                : 'bi-exclamation-diamond-fill'
                            ),
                            (
                                str_contains(
                                    strtolower($notif['title']),
                                    'approved'
                                )
                                ? 'text-success'
                                : 'text-danger'
                            ),
                            (
                                str_contains(
                                    strtolower($notif['title']),
                                    'approved'
                                )
                                ? 'bg-success-subtle'
                                : 'bg-danger-subtle'
                            ),
                            'HOD Review'
                        ],

                        'reminder' => [
                            'bi-alarm-fill',
                            'text-warning',
                            'bg-warning-subtle',
                            'Deadline Reminder'
                        ],

                        default => [
                            'bi-bell-fill',
                            'text-secondary',
                            'bg-secondary-subtle',
                            'Department Alert'
                        ]
                    };
                ?>

                    <div class="list-group-item p-3 border-bottom transition-all <?= $isUnread ? 'bg-primary bg-opacity-10 border-start border-4 border-primary' : 'bg-white' ?>"
                         id="notif-item-<?= $notificationId ?>">

                        <div class="d-flex align-items-start gap-3">

                            <!-- Notification Icon -->

                            <div class="rounded-circle d-flex align-items-center justify-content-center p-2 mt-1 <?= $iconData[2] ?>"
                                 style="width:40px;height:40px;min-width:40px;">

                                <i class="bi <?= $iconData[0] ?> <?= $iconData[1] ?> fs-5"></i>

                            </div>

                            <div class="flex-grow-1">

                                <!-- Notification Title -->

                                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-1">

                                    <div class="d-flex align-items-center gap-2">

                                        <h6 class="mb-0 fw-bold text-dark">
                                            <?= e($notif['title']) ?>
                                        </h6>

                                        <span class="badge <?= $iconData[2] ?> <?= $iconData[1] ?> border small"
                                              style="font-size:0.68rem;">

                                            <?= e($iconData[3]) ?>

                                        </span>

                                        <?php if ($isUnread): ?>

                                            <span class="badge bg-danger rounded-pill"
                                                  style="font-size:0.65rem;">

                                                New

                                            </span>

                                        <?php endif; ?>

                                    </div>

                                    <div class="text-muted small d-flex align-items-center gap-2">

                                        <span title="<?= e(format_datetime($notif['created_at'])) ?>">

                                            <i class="bi bi-clock me-1"></i>

                                            <?= e(time_ago($notif['created_at'])) ?>

                                        </span>

                                    </div>

                                </div>

                                <!-- Notification Message -->

                                <p class="mb-2 text-secondary small line-height-base"
                                   style="white-space:pre-line;">

                                    <?= e($notif['message']) ?>

                                </p>

                                <!-- Notification Actions -->

                                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pt-1 border-top border-light">

                                    <div class="d-flex align-items-center gap-2">

                                        <?php if (
                                            !empty($targetUrl)
                                            && !$hideTaskButton
                                        ): ?>

                                            <a href="<?= base_url($targetUrl) ?>"
                                               class="btn btn-sm btn-primary py-1 px-2 fw-medium"
                                               style="font-size:0.78rem;">

                                                <i class="bi bi-box-arrow-up-right me-1"></i>

                                                Open Task / Deliverable

                                            </a>

                                        <?php endif; ?>

                                        <!-- Cancelled Task Badge -->

                                        <?php if ($hideTaskButton): ?>

                                            <span class="badge bg-secondary-subtle text-secondary border small">

                                                <i class="bi bi-x-circle me-1"></i>

                                                Task Cancelled

                                            </span>

                                        <?php endif; ?>

                                        <!-- Notification Channel Label -->

                                        
                                    </div>

                                    <!-- Read / Unread / Delete -->

                                    <div class="d-flex align-items-center gap-1">

                                        <?php if ($isUnread): ?>

                                            <form action="<?= base_url('notifications.php') ?>"
                                                  method="POST"
                                                  class="d-inline">

                                                <?= csrf_field() ?>

                                                <input type="hidden"
                                                       name="action"
                                                       value="mark_read">

                                                <input type="hidden"
                                                       name="notification_id"
                                                       value="<?= $notificationId ?>">

                                                <button type="submit"
                                                        class="btn btn-sm btn-outline-secondary py-0 px-2"
                                                        style="font-size:0.75rem;"
                                                        title="Mark as read">

                                                    <i class="bi bi-check2"></i>
                                                    Mark Read

                                                </button>

                                            </form>

                                        <?php else: ?>

                                            <form action="<?= base_url('notifications.php') ?>"
                                                  method="POST"
                                                  class="d-inline">

                                                <?= csrf_field() ?>

                                                <input type="hidden"
                                                       name="action"
                                                       value="mark_unread">

                                                <input type="hidden"
                                                       name="notification_id"
                                                       value="<?= $notificationId ?>">

                                                <button type="submit"
                                                        class="btn btn-sm btn-link text-muted p-0 px-1 text-decoration-none"
                                                        style="font-size:0.75rem;"
                                                        title="Mark as unread">

                                                    <i class="bi bi-arrow-counterclockwise"></i>
                                                    Mark Unread

                                                </button>

                                            </form>

                                        <?php endif; ?>

                                        <!-- Delete Notification -->

                                        <form action="<?= base_url('notifications.php') ?>"
                                              method="POST"
                                              class="d-inline"
                                              onsubmit="return confirm('Remove this notification?');">

                                            <?= csrf_field() ?>

                                            <input type="hidden"
                                                   name="action"
                                                   value="delete">

                                            <input type="hidden"
                                                   name="notification_id"
                                                   value="<?= $notificationId ?>">

                                            <button type="submit"
                                                    class="btn btn-sm btn-link text-danger p-0 px-1"
                                                    style="font-size:0.75rem;"
                                                    title="Delete">

                                                <i class="bi bi-trash"></i>

                                            </button>

                                        </form>

                                    </div>

                                </div>

                            </div>

                        </div>

                    </div>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

    </div>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
