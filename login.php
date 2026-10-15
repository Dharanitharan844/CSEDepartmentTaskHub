<?php
/**
 * CSE Department TaskHub - Authentication & Sign In Portal
 *
 * PHP version 8.2+
 * Secure authentication with CSRF protection, bcrypt validation,
 * role session hydration, and one-click quick switch for local testing.
 *
 * All successful logins redirect to the main Dashboard.
 */

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';

// Auto-initialize DB and seed test users if running locally
// and tables aren't present.
if (APP_ENV === 'development') {
    require_once __DIR__ . '/database/init_db.php';
    run_database_init();
}

// Already authenticated users go to the main Dashboard.
if (
    $_SERVER['REQUEST_METHOD'] === 'GET'
    && is_logged_in()
) {
    redirect('index.php');
}

$error = null;

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $submittedToken = $_POST['csrf_token'] ?? null;

    if (!validate_csrf_token($submittedToken)) {

        $error = 'Invalid security token (CSRF). Please refresh the page and try again.';

    } else {

        $demoUser = $_POST['demo_user'] ?? '';
        $username = trim($_POST['username'] ?? '');
        $password = (string)($_POST['password'] ?? '');

        // 1. One-click development quick login.
        if (!empty($demoUser) && APP_ENV === 'development') {

            if ($demoUser === 'hod') {

                $username = 'hod_raman';

            } elseif ($demoUser === 'faculty_vignesh') {

                $username = 'faculty_vignesh';

            } else {

                $username = 'faculty_anitha';
            }

            $userRow = db_fetch_one(
                "SELECT *
                 FROM users
                 WHERE username = :u
                 LIMIT 1",
                [':u' => $username]
            );

        } else {

            // 2. Standard username/email credentials check.
            $userRow = db_fetch_one(
                "SELECT *
                 FROM users
                 WHERE (username = :u OR email = :u)
                   AND status = 'active'
                 LIMIT 1",
                [':u' => $username]
            );

            if (
                $userRow &&
                !verify_password(
                    $password,
                    $userRow['password_hash']
                )
            ) {
                $userRow = null;
            }
        }

        if ($userRow) {

            // Fetch system roles.
            $roles = db_fetch_all(
                "SELECT r.name
                 FROM roles r
                 JOIN user_roles ur
                     ON ur.role_id = r.id
                 WHERE ur.user_id = :uid",
                [':uid' => $userRow['id']]
            );

            $roleNames = array_column($roles, 'name');

            // Fetch faculty profile.
            $facultyProfile = db_fetch_one(
                "SELECT *
                 FROM faculty_profiles
                 WHERE user_id = :uid
                 LIMIT 1",
                [':uid' => $userRow['id']]
            );

            // Fetch departmental responsibilities.
            $responsibilities = [];

            if ($facultyProfile) {

                $respRows = db_fetch_all(
                    "SELECT resp.code
                     FROM responsibilities resp
                     JOIN faculty_roles fr
                         ON fr.responsibility_id = resp.id
                     WHERE fr.faculty_id = :fid",
                    [':fid' => $facultyProfile['id']]
                );

                $responsibilities = array_column(
                    $respRows,
                    'code'
                );
            }

            // Reset previous session variables.
            $_SESSION = [];

            // Establish the authenticated session.
            login_user(
                $userRow,
                $roleNames,
                $facultyProfile,
                $responsibilities
            );

            // Welcome message.
            set_flash(
                'success',
                'Welcome back, ' .
                e($userRow['full_name']) .
                '!'
            );

            // IMPORTANT:
            // Faculty, HOD and Admin all open the Dashboard.
            redirect('index.php');

        } else {

            $error = 'Invalid credentials. Please verify your username and password.';
        }
    }
}

$pageTitle = 'Sign In | ' . APP_NAME;
?>

<!DOCTYPE html>
<html lang="en" data-bs-theme="light">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title><?= e($pageTitle) ?></title>

    <link
        rel="preconnect"
        href="https://fonts.googleapis.com"
    >

    <link
        rel="preconnect"
        href="https://fonts.gstatic.com"
        crossorigin
    >

    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap"
        rel="stylesheet"
    >

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
    >

    <link
        rel="stylesheet"
        href="<?= asset_url('css/style.css') ?>"
    >

</head>

<body class="bg-body-tertiary d-flex flex-column min-vh-100 justify-content-center py-5">

    <div class="container">

        <div class="row justify-content-center">

            <div class="col-md-8 col-lg-5 col-xl-4">

                <!-- Brand Header -->
                <div class="text-center mb-4">

                    <div
                        class="brand-icon d-inline-flex align-items-center justify-content-center rounded-3 bg-primary text-white mx-auto mb-3"
                        style="width: 52px; height: 52px;"
                    >
                        <i class="bi bi-kanban-fill fs-3"></i>
                    </div>

                    <h3 class="fw-bold text-dark mb-1">
                        <?= e(APP_NAME) ?>
                    </h3>

                    <p class="text-secondary small mb-0">
                        Dept. of Computer Science &amp; Engineering
                    </p>

                </div>

                <!-- Flash Messages -->
                <?= render_flash_messages() ?>

                <?php if ($error): ?>

                    <div
                        class="alert alert-danger alert-dismissible fade show shadow-sm"
                        role="alert"
                    >

                        <i class="bi bi-exclamation-triangle-fill me-2"></i>

                        <?= e($error) ?>

                        <button
                            type="button"
                            class="btn-close"
                            data-bs-dismiss="alert"
                            aria-label="Close"
                        ></button>

                    </div>

                <?php endif; ?>

                <!-- Sign In Card -->
                <div class="card shadow-sm border-0 rounded-4 overflow-hidden mb-4">

                    <div class="card-header bg-dark-navy text-white py-3 px-4 border-0">

                        <h5 class="mb-0 fw-semibold">

                            <i class="bi bi-box-arrow-in-right me-2 text-primary"></i>

                            Account Sign In

                        </h5>

                        <small class="text-light text-opacity-75">
                            Sign in to access your department dashboard
                        </small>

                    </div>

                    <div class="card-body p-4">

                        <form
                            method="POST"
                            action="login.php"
                            class="needs-validation"
                            novalidate
                        >

                            <?= csrf_field() ?>

                            <!-- Username / Email -->
                            <div class="mb-3">

                                <label
                                    for="username"
                                    class="form-label fw-semibold small text-secondary"
                                >
                                    Username or Institutional Email
                                </label>

                                <div class="input-group">

                                    <span class="input-group-text bg-light text-secondary">
                                        <i class="bi bi-person"></i>
                                    </span>

                                    <input
                                        type="text"
                                        class="form-control"
                                        id="username"
                                        name="username"
                                        placeholder="e.g. faculty_anitha"
                                        required
                                        autofocus
                                    >

                                </div>

                            </div>

                            <!-- Password -->
                            <div class="mb-4">

                                <div class="d-flex justify-content-between align-items-center">

                                    <label
                                        for="password"
                                        class="form-label fw-semibold small text-secondary"
                                    >
                                        Password
                                    </label>

                                </div>

                                <div class="input-group">

                                    <span class="input-group-text bg-light text-secondary">
                                        <i class="bi bi-lock"></i>
                                    </span>

                                    <input
                                        type="password"
                                        class="form-control"
                                        id="password"
                                        name="password"
                                        placeholder="••••••••"
                                        required
                                    >

                                </div>

                            </div>

                            <!-- Login Button -->
                            <button
                                type="submit"
                                class="btn btn-primary w-100 py-2 fw-semibold rounded-3 shadow-sm"
                            >

                                <i class="bi bi-box-arrow-in-right me-1"></i>

                                Sign In

                            </button>

                        </form>

                    </div>

                    <?php if (APP_ENV === 'development'): ?>

                    <!-- Development Quick Login -->
                    <div class="card-footer bg-light p-4 border-top border-secondary-subtle">

                        <div class="d-flex align-items-center justify-content-between mb-2">

                            <span
                                class="small fw-bold text-uppercase text-secondary"
                                style="font-size: 0.72rem; letter-spacing: 0.05em;"
                            >

                                <i class="bi bi-lightning-charge-fill text-warning me-1"></i>

                                Quick Test Sign-In

                            </span>

                            <span
                                class="badge bg-secondary-subtle text-secondary-emphasis"
                                style="font-size: 0.65rem;"
                            >
                                Dev Mode
                            </span>

                        </div>

                        <p
                            class="text-muted small mb-3"
                            style="font-size: 0.8rem;"
                        >
                            Click to instantly test the dashboard as a
                            Faculty member or Head of Department:
                        </p>

                        <div class="d-grid gap-2">

                            <!-- Faculty Anitha -->
                            <form method="POST" action="login.php">

                                <?= csrf_field() ?>

                                <input
                                    type="hidden"
                                    name="demo_user"
                                    value="faculty"
                                >

                                <button
                                    type="submit"
                                    class="btn btn-outline-primary btn-sm w-100 text-start d-flex align-items-center justify-content-between py-2 px-3 rounded-3"
                                >

                                    <span>

                                        <i class="bi bi-person-badge me-2"></i>

                                        <strong>Faculty</strong>
                                        (Dr. S. Anitha)

                                    </span>

                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
                                        Submitter
                                    </span>

                                </button>

                            </form>

                            <!-- Faculty Vignesh -->
                            <form method="POST" action="login.php">

                                <?= csrf_field() ?>

                                <input
                                    type="hidden"
                                    name="demo_user"
                                    value="faculty_vignesh"
                                >

                                <button
                                    type="submit"
                                    class="btn btn-outline-info btn-sm w-100 text-start d-flex align-items-center justify-content-between py-2 px-3 rounded-3"
                                >

                                    <span>

                                        <i class="bi bi-person-badge me-2"></i>

                                        <strong>Faculty</strong>
                                        (Prof. M. Vignesh)

                                    </span>

                                    <span class="badge bg-info-subtle text-info border border-info-subtle">
                                        Lab / Infra
                                    </span>

                                </button>

                            </form>

                            <!-- HOD Raman -->
                            <form method="POST" action="login.php">

                                <?= csrf_field() ?>

                                <input
                                    type="hidden"
                                    name="demo_user"
                                    value="hod"
                                >

                                <button
                                    type="submit"
                                    class="btn btn-outline-dark btn-sm w-100 text-start d-flex align-items-center justify-content-between py-2 px-3 rounded-3"
                                >

                                    <span>

                                        <i class="bi bi-award me-2"></i>

                                        <strong>HOD</strong>
                                        (Dr. K. Raman)

                                    </span>

                                    <span class="badge bg-dark-subtle text-dark border border-dark-subtle">
                                        Reviewer
                                    </span>

                                </button>

                            </form>

                        </div>

                    </div>

                    <?php endif; ?>

                </div>

                <!-- Dashboard Link -->
                <div class="text-center text-muted small">

                    <a
                        href="<?= base_url('index.php') ?>"
                        class="text-decoration-none text-secondary"
                    >

                        <i class="bi bi-arrow-left me-1"></i>

                        Return to Dashboard

                    </a>

                </div>

            </div>

        </div>

    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

    <script src="<?= asset_url('js/main.js') ?>"></script>

</body>
</html>
