<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>CSE Department TaskHub | Member 4 Modules</title>
  
  <!-- Bootstrap 5 CSS -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <!-- Bootstrap Icons -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  
  <!-- Global Design System -->
  <link href="assets/css/global.css" rel="stylesheet">
</head>
<body>

  <!-- Navigation Bar -->
  <?php include_once 'includes/navbar.php'; ?>

  <main class="container-fluid px-lg-5 py-4">

    <!-- Welcome Hero Section -->
    <div class="glass-panel p-4 p-md-5 mb-4 position-relative overflow-hidden" style="background: linear-gradient(135deg, rgba(17, 24, 39, 0.95), rgba(30, 41, 59, 0.8));">
      <div class="row align-items-center">
        <div class="col-12 col-lg-8">
          <div class="d-inline-flex align-items-center gap-2 px-3 py-1 rounded-pill mb-3" style="background: rgba(99, 102, 241, 0.15); border: 1px solid rgba(99, 102, 241, 0.3);">
            <span class="badge bg-primary" style="font-size: 0.72rem;">Git Branch: aravind</span>
            <span class="text-white" style="font-size: 0.8rem; font-weight: 500;">Member 4 Delivery Subsystem</span>
          </div>

          <h1 class="display-6 fw-bold text-white mb-2">
            Notifications, Reminders &amp; Department Reports
          </h1>
          <p class="text-muted fs-6 mb-4" style="max-width: 680px; line-height: 1.6;">
            Welcome to the specialized subsystem for the CSE Department TaskHub. Built with an accessible glassmorphic UI, modular adapter architecture, and persistent standalone testing capabilities for smooth integration with the team's authentication and core task management modules.
          </p>

          <div class="d-flex flex-wrap align-items-center gap-3">
            <a href="notifications/index.php" class="btn btn-hub-primary">
              <i class="bi bi-bell-fill"></i> Open Notifications
            </a>
            <a href="reminders/index.php" class="btn btn-hub-secondary">
              <i class="bi bi-calendar-check-fill"></i> Manage Reminders
            </a>
            <a href="reports/index.php" class="btn btn-hub-secondary">
              <i class="bi bi-bar-chart-fill"></i> View Analytics
            </a>
          </div>
        </div>

        <div class="col-12 col-lg-4 mt-4 mt-lg-0 text-center">
          <div class="p-3 rounded-4" style="background: rgba(0, 0, 0, 0.25); border: 1px solid var(--glass-border);">
            <div class="d-flex align-items-center justify-content-between mb-2">
              <span class="text-muted fw-semibold" style="font-size: 0.82rem;">System Status</span>
              <span class="badge-status badge-reviewed"><i class="bi bi-check-circle-fill"></i> Standalone Active</span>
            </div>
            <div class="text-start" style="font-size: 0.82rem; line-height: 1.7;">
              <div class="text-white">• Notifications: <span class="text-success fw-semibold">Ready (4 Alert Types)</span></div>
              <div class="text-white">• Reminders: <span class="text-success fw-semibold">Full CRUD + Datetime</span></div>
              <div class="text-white">• Analytics: <span class="text-success fw-semibold">Charts + CSV &amp; PDF</span></div>
              <div class="text-white">• Storage: <span class="text-info fw-semibold">Persistent Mock Store</span></div>
            </div>
            <hr style="border-color: var(--glass-border);">
            <button class="btn btn-sm w-100 btn-hub-secondary" onclick="TaskHubAPI.resetMockData(); location.reload();">
              <i class="bi bi-arrow-counterclockwise me-1"></i> Reset Sample Data
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- Quick Access Feature Cards -->
    <div class="row g-4 mb-4">
      
      <!-- 1. Notifications Feature Card -->
      <div class="col-12 col-md-4">
        <div class="glass-panel glass-panel-interactive p-4 h-100 d-flex flex-column justify-content-between">
          <div>
            <div class="d-flex align-items-center justify-content-between mb-3">
              <div class="brand-icon-box" style="background: linear-gradient(135deg, #6366f1, #4f46e5);">
                <i class="bi bi-bell-fill"></i>
              </div>
              <span class="badge-status badge-assigned">Real-time Feed</span>
            </div>
            <h4 class="text-white mb-2" style="font-size: 1.2rem;">Notifications Center</h4>
            <p class="text-muted mb-3" style="font-size: 0.88rem;">
              Complete notification feed with animated bell badge, quick dropdown, and filtration for assigned tasks, approaching deadlines, overdue milestones, and reviews.
            </p>
            <ul class="list-unstyled text-muted" style="font-size: 0.82rem; line-height: 1.8;">
              <li><i class="bi bi-check2 text-primary me-2"></i>Header bell with unread badge counter</li>
              <li><i class="bi bi-check2 text-primary me-2"></i>Filter by type or mark single/all as read</li>
              <li><i class="bi bi-check2 text-primary me-2"></i>Built-in simulation modal for testing</li>
            </ul>
          </div>
          <div class="mt-3 pt-3 border-top border-secondary border-opacity-25">
            <a href="notifications/index.php" class="text-primary text-decoration-none fw-semibold" style="font-size: 0.88rem;">
              Launch Notifications Module <i class="bi bi-arrow-right ms-1"></i>
            </a>
          </div>
        </div>
      </div>

      <!-- 2. Reminders Feature Card -->
      <div class="col-12 col-md-4">
        <div class="glass-panel glass-panel-interactive p-4 h-100 d-flex flex-column justify-content-between">
          <div>
            <div class="d-flex align-items-center justify-content-between mb-3">
              <div class="brand-icon-box" style="background: linear-gradient(135deg, #f59e0b, #d97706);">
                <i class="bi bi-calendar-check-fill"></i>
              </div>
              <span class="badge-status badge-approaching">Date &amp; Time</span>
            </div>
            <h4 class="text-white mb-2" style="font-size: 1.2rem;">Department Reminders</h4>
            <p class="text-muted mb-3" style="font-size: 0.88rem;">
              Full CRUD system for personal faculty reminders and task milestone tracking with accurate datetime parsing, priority flags, and status categories.
            </p>
            <ul class="list-unstyled text-muted" style="font-size: 0.82rem; line-height: 1.8;">
              <li><i class="bi bi-check2 text-warning me-2"></i>Create, edit, toggle, and delete reminders</li>
              <li><i class="bi bi-check2 text-warning me-2"></i>Accurate date/time computation (Overdue, Due Today)</li>
              <li><i class="bi bi-check2 text-warning me-2"></i>Architected for background daemon compatibility</li>
            </ul>
          </div>
          <div class="mt-3 pt-3 border-top border-secondary border-opacity-25">
            <a href="reminders/index.php" class="text-warning text-decoration-none fw-semibold" style="font-size: 0.88rem;">
              Launch Reminders Module <i class="bi bi-arrow-right ms-1"></i>
            </a>
          </div>
        </div>
      </div>

      <!-- 3. Reports & Analytics Feature Card -->
      <div class="col-12 col-md-4">
        <div class="glass-panel glass-panel-interactive p-4 h-100 d-flex flex-column justify-content-between">
          <div>
            <div class="d-flex align-items-center justify-content-between mb-3">
              <div class="brand-icon-box" style="background: linear-gradient(135deg, #10b981, #059669);">
                <i class="bi bi-bar-chart-fill"></i>
              </div>
              <span class="badge-status badge-reviewed">Export Ready</span>
            </div>
            <h4 class="text-white mb-2" style="font-size: 1.2rem;">Reports &amp; Analytics</h4>
            <p class="text-muted mb-3" style="font-size: 0.88rem;">
              Executive department dashboard with summary KPI cards, Chart.js visualizations, faculty performance audit tables, CSV file generator, and PDF print formatting.
            </p>
            <ul class="list-unstyled text-muted" style="font-size: 0.82rem; line-height: 1.8;">
              <li><i class="bi bi-check2 text-success me-2"></i>Interactive Chart.js trends &amp; doughnut breakdowns</li>
              <li><i class="bi bi-check2 text-success me-2"></i>Searchable faculty allocation matrix</li>
              <li><i class="bi bi-check2 text-success me-2"></i>100% Working CSV &amp; Print-to-PDF export</li>
            </ul>
          </div>
          <div class="mt-3 pt-3 border-top border-secondary border-opacity-25">
            <a href="reports/index.php" class="text-success text-decoration-none fw-semibold" style="font-size: 0.88rem;">
              Launch Reports Module <i class="bi bi-arrow-right ms-1"></i>
            </a>
          </div>
        </div>
      </div>

    </div>

    <!-- Team Integration & Architecture Documentation Box -->
    <div class="glass-panel p-4">
      <div class="d-flex align-items-center gap-3 mb-3">
        <i class="bi bi-diagram-3-fill text-primary fs-4"></i>
        <div>
          <h5 class="mb-0 text-white" style="font-size: 1.1rem;">Team Integration Points &amp; Backend Contract</h5>
          <span class="text-muted" style="font-size: 0.82rem;">Guidelines for connecting Member 4 modules with the team repository</span>
        </div>
      </div>

      <div class="row g-4" style="font-size: 0.85rem;">
        <div class="col-12 col-md-4">
          <div class="p-3 rounded-3" style="background: rgba(255, 255, 255, 0.02); border: 1px solid var(--glass-border);">
            <strong class="text-primary d-block mb-1"><i class="bi bi-person-badge me-1"></i> Member 1: Authentication</strong>
            <p class="text-muted mb-0">
              When authentication is ready, user session details (e.g. <code>$_SESSION['user_id']</code>, <code>role</code>) will automatically scope the notification feed and reminder lists.
            </p>
          </div>
        </div>

        <div class="col-12 col-md-4">
          <div class="p-3 rounded-3" style="background: rgba(255, 255, 255, 0.02); border: 1px solid var(--glass-border);">
            <strong class="text-info d-block mb-1"><i class="bi bi-list-task me-1"></i> Member 2: Task Management</strong>
            <p class="text-muted mb-0">
              Tasks created or modified by Member 2 can call <code>TaskHubAPI.notifications.create()</code> or trigger database INSERTs into the notifications table to notify assignees.
            </p>
          </div>
        </div>

        <div class="col-12 col-md-4">
          <div class="p-3 rounded-3" style="background: rgba(255, 255, 255, 0.02); border: 1px solid var(--glass-border);">
            <strong class="text-success d-block mb-1"><i class="bi bi-check2-circle me-1"></i> Member 3: Submissions &amp; Reviews</strong>
            <p class="text-muted mb-0">
              Submissions reviewed by Member 3 trigger the <code>submission_reviewed</code> notification type and update the faculty completion rate in Reports &amp; Analytics.
            </p>
          </div>
        </div>
      </div>
    </div>

  </main>

  <!-- External CDNs -->
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

  <!-- Application Logic -->
  <script src="assets/js/api.js"></script>
  <script src="assets/js/notifications.js"></script>
</body>
</html>
