<?php
/**
 * CSE Department TaskHub - Reusable Header Component
 * 
 * PHP version 8.2+
 * Uses Bootstrap 5.3, Bootstrap Icons, responsive navigation and flash renderer.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/config.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/auth.php';

$pageTitle = isset($pageTitle) ? e($pageTitle) . ' | ' . APP_NAME : APP_NAME;
$activeNav  = $activeNav ?? 'home';
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <meta name="description" content="CSE Department TaskHub - Unified Academic Task Management, Faculty Portals, and Accreditation Tracking">
    <title><?= $pageTitle ?></title>

    <!-- Google Fonts: Inter -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    <!-- Bootstrap 5.3.3 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">

    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <!-- Custom Department TaskHub Styles -->
    <link rel="stylesheet" href="<?= asset_url('css/style.css') ?>">
</head>
<body class="bg-body-tertiary d-flex flex-column min-vh-100">

    <!-- Top Navigation Bar -->
    <header>
        <nav class="navbar navbar-expand-lg navbar-dark bg-dark-navy shadow-sm sticky-top border-bottom border-secondary-subtle">
            <div class="container">
                <a class="navbar-brand d-flex align-items-center gap-2 fw-semibold" href="<?= base_url() ?>">
                    <span class="brand-icon d-inline-flex align-items-center justify-content-center rounded-3 bg-primary text-white">
                        <i class="bi bi-kanban-fill fs-5"></i>
                    </span>
                    <span>
                        <span class="text-white"><?= e(APP_SHORT_NAME) ?></span>
                        <small class="d-block text-secondary text-uppercase fw-semibold" style="font-size: 0.65rem; letter-spacing: 0.08em;">
                            Dept. of Computer Science & Engineering
                        </small>
                    </span>
                </a>

                <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#navbarMain" aria-controls="navbarMain" aria-expanded="false" aria-label="Toggle navigation">
                    <span class="navbar-toggler-icon"></span>
                </button>

                <div class="collapse navbar-collapse" id="navbarMain">
                    <ul class="navbar-nav me-auto mb-2 mb-lg-0 ms-lg-3">
                        <li class="nav-item">
                            <a class="nav-link <?= ($activeNav === 'home') ? 'active fw-semibold' : '' ?>" href="<?= base_url() ?>">
                                <i class="bi bi-speedometer2 me-1"></i> Dashboard
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= ($activeNav === 'tasks') ? 'active fw-semibold' : '' ?>" href="<?= base_url('tasks/index.php') ?>">
                                <i class="bi bi-list-check me-1"></i> Tasks
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= ($activeNav === 'faculty') ? 'active fw-semibold text-white' : '' ?>" href="<?= base_url('faculty.php') ?>" id="nav-faculty-link">
                                <i class="bi bi-people me-1"></i> Faculty
                            </a>
                        </li>
                        <?php if (!is_hod()): ?>
                        <li class="nav-item">
                            <a class="nav-link <?= ($activeNav === 'submissions') ? 'active fw-semibold text-white' : '' ?>" href="<?= base_url('submissions/index.php') ?>">
                                <i class="bi bi-file-earmark-arrow-up me-1"></i> Submissions
                            </a>
                        </li>
                        <?php endif; ?>
                        <?php if (is_hod() || is_admin()): ?>
                        <li class="nav-item">
                            <a class="nav-link <?= ($activeNav === 'review') ? 'active fw-semibold text-warning' : 'text-warning-emphasis' ?>" href="<?= base_url('submissions/review.php') ?>">
                                <i class="bi bi-clipboard2-check me-1"></i> Review Portal
                            </a>
                        </li>
                        <?php endif; ?>
                        <?php if (is_logged_in()): 
                            $navUnreadCount = get_unread_notification_count(current_user_id() ?? 0);
                        ?>
                        <li class="nav-item">
                            <a class="nav-link <?= ($activeNav === 'notifications') ? 'active fw-semibold text-white' : '' ?> position-relative d-inline-flex align-items-center" href="<?= base_url('notifications.php') ?>" id="nav-notifications-link">
                                <i class="bi bi-bell<?= $navUnreadCount > 0 ? '-fill text-warning' : '' ?> me-1"></i>
                                <span>Notifications</span>
                                <?php if ($navUnreadCount > 0): ?>
                                    <span class="badge rounded-pill bg-danger ms-1 px-2" id="nav-unread-badge" style="font-size: 0.7rem; font-weight: 700;">
                                        <?= $navUnreadCount > 99 ? '99+' : $navUnreadCount ?>
                                    </span>
                                <?php endif; ?>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= ($activeNav === 'reminders') ? 'active fw-semibold text-white' : '' ?>" href="<?= base_url('reminders.php') ?>" id="nav-reminders-link">
                                <i class="bi bi-alarm me-1"></i> Reminders
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= ($activeNav === 'reports') ? 'active fw-semibold text-white' : '' ?>" href="<?= base_url('reports.php') ?>" id="nav-reports-link">
                                <i class="bi bi-graph-up me-1"></i> Reports
                            </a>
                        </li>
                        <?php endif; ?>
                    </ul>

                    <!-- User and Status Header Area -->
                    <div class="d-flex align-items-center gap-2">
                        <?php if (is_logged_in()): 
                            $userUnreadCount = $navUnreadCount ?? get_unread_notification_count(current_user_id() ?? 0);
                        ?>
                            <div class="dropdown">
                                <button class="btn btn-dark btn-sm dropdown-toggle d-flex align-items-center gap-2 border border-secondary" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                                    <i class="bi bi-person-circle text-primary"></i>
                                    <span><?= e(current_user()['full_name'] ?? 'User') ?></span>
                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle" style="font-size: 0.68rem;">
                                        <?= e(current_user_system_role() ?? 'FACULTY') ?>
                                    </span>
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                                    <li><h6 class="dropdown-header">Signed in as <?= e(current_user()['username'] ?? '') ?></h6></li>
                                    <li><a class="dropdown-item" href="<?= base_url('faculty.php') ?>"><i class="bi bi-people me-2 text-primary"></i>Faculty Directory</a></li>
                                    <li><a class="dropdown-item d-flex justify-content-between align-items-center" href="<?= base_url('notifications.php') ?>"><span><i class="bi bi-bell me-2 text-warning"></i>Notifications</span><?php if ($userUnreadCount > 0): ?><span class="badge bg-danger rounded-pill"><?= $userUnreadCount ?></span><?php endif; ?></a></li>
                                    <li><a class="dropdown-item" href="<?= base_url('reminders.php') ?>"><i class="bi bi-alarm me-2 text-primary"></i>Personal Reminders</a></li>
                                    <li><a class="dropdown-item" href="<?= base_url('reports.php') ?>"><i class="bi bi-graph-up me-2 text-info"></i>Reports & Analytics</a></li>
                                    <?php if (!is_hod()): ?>
                                    <li><a class="dropdown-item" href="<?= base_url('submissions/index.php') ?>"><i class="bi bi-file-earmark-arrow-up me-2"></i>My Submissions</a></li>
                                    <?php endif; ?>
                                    <?php if (is_hod() || is_admin()): ?>
                                        <li><a class="dropdown-item" href="<?= base_url('submissions/review.php') ?>"><i class="bi bi-clipboard2-check me-2"></i>HOD Review Portal</a></li>
                                    <?php endif; ?>
                                    <li><hr class="dropdown-divider"></li>
                                    <li><a class="dropdown-item text-danger" href="<?= base_url('logout.php') ?>"><i class="bi bi-box-arrow-right me-2"></i>Sign Out</a></li>
                                </ul>
                            </div>
                        <?php else: ?>
                            <a href="<?= base_url('login.php') ?>" class="btn btn-primary btn-sm rounded-pill px-3 fw-semibold shadow-sm">
                                <i class="bi bi-box-arrow-in-right me-1"></i> Sign In
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </nav>
    </header>

    <!-- Main Content Container -->
    <main class="flex-grow-1 py-4">
        <div class="container">
            <!-- Flash Messages -->
            <?= render_flash_messages() ?>
