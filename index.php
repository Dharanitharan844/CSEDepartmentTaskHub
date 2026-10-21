<?php
declare(strict_types=1);

/**
 * CSE Department TaskHub
 * Professional Faculty and HOD Dashboard
 * PHP 8.2 | Bootstrap 5.3 | MySQL
 */

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';

// Preserve existing development initialization.
if (APP_ENV === 'development') {
    require_once __DIR__ . '/database/init_db.php';
    run_database_init();
}

$pageTitle = 'Dashboard';
$activeNav = 'home';

$loggedIn = is_logged_in();
$isManager = $loggedIn && (is_hod() || is_admin());

$userName = $loggedIn
    ? (current_user()['full_name'] ?? 'Faculty Member')
    : 'Guest';

$stats = [];
$statsError = false;

/*
 * Fetch real statistics.
 * Never display hardcoded task counts.
 */
if ($loggedIn) {
    try {
        if ($isManager) {

            // HOD / Admin overview
            $stats = [
                [
                    'title' => 'Department Tasks',
                    'count' => (int) db_fetch_value(
                        "SELECT COUNT(*) FROM tasks WHERE status <> 'cancelled'"
                    ),
                    'icon' => 'bi-list-task',
                    'color' => 'purple'
                ],
                [
                    'title' => 'Faculty Members',
                    'count' => (int) db_fetch_value(
                        'SELECT COUNT(*) FROM faculty_profiles'
                    ),
                    'icon' => 'bi-people',
                    'color' => 'cyan'
                ],
                [
                    'title' => 'Task Assignments',
                    'count' => (int) db_fetch_value(
                        "SELECT COUNT(*) FROM task_assignments ta
                         JOIN tasks t ON t.id = ta.task_id
                         WHERE t.status <> 'cancelled'"
                    ),
                    'icon' => 'bi-clipboard-check',
                    'color' => 'amber'
                ],
                [
                    'title' => 'Pending Reviews',
                    'count' => (int) db_fetch_value(
                        "SELECT COUNT(*)
                         FROM task_submissions ts
                         JOIN tasks t ON t.id = ts.task_id
                         WHERE t.status <> 'cancelled'
                         AND ts.review_status = 'PENDING_REVIEW'
                         AND ts.attempt_number = (
                             SELECT MAX(ts2.attempt_number)
                             FROM task_submissions ts2
                             WHERE ts2.assignment_id =
                                   ts.assignment_id
                         )"
                    ),
                    'icon' => 'bi-hourglass-split',
                    'color' => 'green'
                ]
            ];

        } else {

            // Faculty overview: only their assignments
            $userId = current_user_id();

            $summary = db_fetch_one(
                "SELECT
                    COUNT(DISTINCT ta.id) AS total_tasks,

                    COUNT(DISTINCT CASE
                        WHEN latest_sub.id IS NULL
                        OR latest_sub.review_status =
                            'REVISION_REQUIRED'
                        THEN ta.id END
                    ) AS action_needed,

                    COUNT(DISTINCT CASE
                        WHEN latest_sub.review_status =
                            'PENDING_REVIEW'
                        THEN ta.id END
                    ) AS under_review,

                    COUNT(DISTINCT CASE
                        WHEN latest_sub.review_status =
                            'APPROVED'
                        THEN ta.id END
                    ) AS approved

                 FROM task_assignments ta

                 LEFT JOIN (
                     SELECT ts1.*
                     FROM task_submissions ts1
                     JOIN (
                         SELECT
                             assignment_id,
                             MAX(attempt_number) AS max_attempt
                         FROM task_submissions
                         GROUP BY assignment_id
                     ) ts2
                     ON ts1.assignment_id = ts2.assignment_id
                     AND ts1.attempt_number = ts2.max_attempt
                 ) latest_sub
                 ON latest_sub.assignment_id = ta.id

                 WHERE ta.assigned_to = :uid",
                [':uid' => $userId]
            ) ?: [];

            $stats = [
                [
                    'title' => 'Assigned Tasks',
                    'count' => (int) ($summary['total_tasks'] ?? 0),
                    'icon' => 'bi-clipboard2-check',
                    'color' => 'purple'
                ],
                [
                    'title' => 'Action Needed',
                    'count' => (int) ($summary['action_needed'] ?? 0),
                    'icon' => 'bi-clock-history',
                    'color' => 'amber'
                ],
                [
                    'title' => 'Under Review',
                    'count' => (int) ($summary['under_review'] ?? 0),
                    'icon' => 'bi-hourglass-split',
                    'color' => 'cyan'
                ],
                [
                    'title' => 'Approved',
                    'count' => (int) ($summary['approved'] ?? 0),
                    'icon' => 'bi-check-circle',
                    'color' => 'green'
                ]
            ];
        }

    } catch (Throwable $exception) {
        error_log(
            'Dashboard statistics error: ' .
            $exception->getMessage()
        );

        $statsError = true;
        $stats = [];
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<style>
/* ==========================================
   TASKHUB PREMIUM DASHBOARD
   Smart Faculty Inspired Theme
========================================== */

#taskhub-dashboard {
    color: #f5f3ff;
}

/* Welcome section */
#taskhub-dashboard .welcome-panel {
    background: linear-gradient(
        115deg,
        #242044,
        #44336f
    );

    padding: 38px;
    border-radius: 18px;
    margin-bottom: 28px;
}

#taskhub-dashboard .welcome-label {
    font-size: 12px;
    letter-spacing: 1.5px;
    text-transform: uppercase;
    color: #d0c0ff;
    font-weight: 700;
}

#taskhub-dashboard .welcome-title {
    font-size: clamp(26px, 3vw, 38px);
    font-weight: 700;
    color: #ffffff !important;
    margin: 15px 0 12px;
}

#taskhub-dashboard .welcome-description {
    color: #d0cbe5;
    font-size: 15px;
    line-height: 1.7;
    max-width: 680px;
}

/* Section headings */
#taskhub-dashboard .section-heading {
    color: #ffffff !important;
    font-size: 19px;
    font-weight: 700;
    margin-bottom: 18px;
}

/* Statistics */
#taskhub-dashboard .stat-box {
    background: #122235;
    padding: 24px;
    border-radius: 15px;
    height: 100%;
    border: 1px solid rgba(196,181,253,.10);
}

#taskhub-dashboard .stat-icon {
    width: 46px;
    height: 46px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 12px;
    font-size: 21px;
    margin-bottom: 18px;
}

#taskhub-dashboard .purple {
    background: #332650;
    color: #c4b5fd;
}

#taskhub-dashboard .amber {
    background: #44351f;
    color: #fcd34d;
}

#taskhub-dashboard .cyan {
    background: #193b49;
    color: #67e8f9;
}

#taskhub-dashboard .green {
    background: #183f35;
    color: #86efac;
}

#taskhub-dashboard .stat-number {
    font-size: 30px;
    color: #ffffff;
    font-weight: 700;
}

#taskhub-dashboard .stat-title {
    color: #b9c8df;
    font-size: 14px;
    margin-top: 4px;
}

/* Action cards */
#taskhub-dashboard .quick-action {
    display: flex;
    align-items: center;
    gap: 14px;
    background: #182a42;
    padding: 20px;
    border-radius: 13px;
    color: #ece5ff !important;
    text-decoration: none;
    height: 100%;
    transition: background .2s ease;
}

#taskhub-dashboard .quick-action:hover {
    background: #302b52;
}

#taskhub-dashboard .quick-action i {
    font-size: 22px;
    color: #c4b5fd;
}

#taskhub-dashboard .quick-action span {
    font-weight: 600;
}

#taskhub-dashboard .quick-action .bi-arrow-up-right {
    margin-left: auto;
    font-size: 15px;
}

/* Hero action button */
#taskhub-dashboard .hero-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    background: #b6a0fd;
    padding: 11px 19px;
    color: #14132a !important;
    font-weight: 700;
    text-decoration: none;
    border-radius: 10px;
}

#taskhub-dashboard .hero-btn:hover {
    background: #d0c2ff;
}

/* Information */
#taskhub-dashboard .dashboard-note {
    background: #192940;
    border-radius: 12px;
    padding: 18px;
    color: #c0d0e5;
    line-height: 1.6;
}

/* Mobile */
@media (max-width: 767px) {
    #taskhub-dashboard .welcome-panel {
        padding: 25px;
    }

    #taskhub-dashboard .welcome-title {
        font-size: 27px;
    }
}

@media (prefers-reduced-motion: reduce) {
    #taskhub-dashboard .quick-action {
        transition: none;
    }
}
</style>

<div id="taskhub-dashboard">

    <!-- Welcome Banner -->
    <section class="welcome-panel">

        <div class="row align-items-center g-3">

            <div class="col-lg-9">

                <div class="welcome-label">
                    <i class="bi bi-mortarboard-fill me-2"></i>
                    Department of Computer Science &amp; Engineering
                </div>

                <h1 class="welcome-title">

                    <?php if ($loggedIn): ?>

                        Welcome back,
                        <?= e($userName) ?>

                    <?php else: ?>

                        CSE Department TaskHub

                    <?php endif; ?>

                </h1>

                <p class="welcome-description mb-0">

                    <?php if (!$loggedIn): ?>

                        A unified platform to manage department
                        tasks, faculty responsibilities, submissions,
                        reviews and notifications.

                    <?php elseif ($isManager): ?>

                        Manage departmental responsibilities,
                        monitor task assignments and review
                        faculty submissions.

                    <?php else: ?>

                        Manage your assigned tasks, submit
                        deliverables and stay updated with
                        departmental activities.

                    <?php endif; ?>

                </p>

            </div>

            <div class="col-lg-3 text-lg-end">

                <?php if (!$loggedIn): ?>

                    <a href="<?= base_url('login.php') ?>"
                       class="hero-btn">
                        <i class="bi bi-box-arrow-in-right"></i>
                        Sign In
                    </a>

                <?php elseif ($isManager): ?>

                    <a href="<?= base_url('submissions/review.php') ?>"
                       class="hero-btn">
                        <i class="bi bi-clipboard-check"></i>
                        Review Work
                    </a>

                <?php else: ?>

                    <a href="<?= base_url('submissions/index.php') ?>"
                       class="hero-btn">
                        <i class="bi bi-list-check"></i>
                        My Tasks
                    </a>

                <?php endif; ?>

            </div>
        </div>
    </section>

    <!-- Dashboard Statistics -->
    <?php if ($loggedIn): ?>

    <section class="mb-5">

        <h2 class="section-heading">
            <?= $isManager
                ? 'Department Overview'
                : 'My Work Overview' ?>
        </h2>

        <?php if (!$statsError): ?>

            <div class="row g-3">

                <?php foreach ($stats as $stat): ?>

                    <div class="col-sm-6 col-xl-3">

                        <div class="stat-box">

                            <div class="stat-icon <?= e($stat['color']) ?>">
                                <i class="bi <?= e($stat['icon']) ?>"></i>
                            </div>

                            <div class="stat-number">
                                <?= number_format($stat['count']) ?>
                            </div>

                            <div class="stat-title">
                                <?= e($stat['title']) ?>
                            </div>

                        </div>
                    </div>

                <?php endforeach; ?>

            </div>

        <?php else: ?>

            <div class="dashboard-note">
                Dashboard statistics are temporarily
                unavailable. Please check the database
                connection and try again.
            </div>

        <?php endif; ?>

    </section>

    <?php endif; ?>

    <!-- Quick Actions -->
    <section class="mb-4">

        <h2 class="section-heading">
            Quick Actions
        </h2>

        <div class="row g-3">

            <?php if ($loggedIn): ?>

                <!-- Tasks -->
                <div class="col-md-6 col-xl-4">
                    <a href="<?= base_url('tasks/index.php') ?>"
                       class="quick-action">

                        <i class="bi bi-list-check"></i>
                        <span>Tasks</span>
                        <i class="bi bi-arrow-up-right"></i>

                    </a>
                </div>

                <!-- Faculty Directory -->
                <div class="col-md-6 col-xl-4">
                    <a href="<?= base_url('faculty.php') ?>"
                       class="quick-action">

                        <i class="bi bi-people"></i>
                        <span>Faculty Directory</span>
                        <i class="bi bi-arrow-up-right"></i>

                    </a>
                </div>

                <!-- Submissions / HOD Review -->
                <div class="col-md-6 col-xl-4">

                    <?php if ($isManager): ?>

                        <a href="<?= base_url('submissions/review.php') ?>"
                           class="quick-action">

                            <i class="bi bi-clipboard-check"></i>
                            <span>HOD Review Portal</span>
                            <i class="bi bi-arrow-up-right"></i>

                        </a>

                    <?php else: ?>

                        <a href="<?= base_url('submissions/index.php') ?>"
                           class="quick-action">

                            <i class="bi bi-file-earmark-arrow-up"></i>
                            <span>My Submissions</span>
                            <i class="bi bi-arrow-up-right"></i>

                        </a>

                    <?php endif; ?>

                </div>

                <!-- Notifications -->
                <div class="col-md-6 col-xl-4">
                    <a href="<?= base_url('notifications.php') ?>"
                       class="quick-action">

                        <i class="bi bi-bell"></i>
                        <span>Notifications</span>
                        <i class="bi bi-arrow-up-right"></i>

                    </a>
                </div>

                <!-- Reminders -->
                <div class="col-md-6 col-xl-4">
                    <a href="<?= base_url('reminders.php') ?>"
                       class="quick-action">

                        <i class="bi bi-calendar-check"></i>
                        <span>Personal Reminders</span>
                        <i class="bi bi-arrow-up-right"></i>

                    </a>
                </div>

                <!-- Reports -->
                <div class="col-md-6 col-xl-4">
                    <a href="<?= base_url('reports.php') ?>"
                       class="quick-action">

                        <i class="bi bi-bar-chart"></i>
                        <span>Reports &amp; Analytics</span>
                        <i class="bi bi-arrow-up-right"></i>

                    </a>
                </div>

            <?php else: ?>

                <div class="col-md-6">
                    <a href="<?= base_url('login.php') ?>"
                       class="quick-action">

                        <i class="bi bi-person-check"></i>
                        <span>Sign In to Continue</span>
                        <i class="bi bi-arrow-up-right"></i>

                    </a>
                </div>

            <?php endif; ?>

        </div>

    </section>

    <!-- Dashboard Note -->
    <?php if ($loggedIn): ?>

        <div class="dashboard-note">

            <i class="bi bi-info-circle me-2"></i>

            <?php if ($isManager): ?>

                Review faculty submissions through the HOD
                portal and monitor department tasks.

            <?php else: ?>

                Open My Submissions to upload completed work,
                check HOD feedback and submit revisions.

            <?php endif; ?>

        </div>

    <?php endif; ?>

</div>

<?php
require_once __DIR__ . '/includes/footer.php';
?>