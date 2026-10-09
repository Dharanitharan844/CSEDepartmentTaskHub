<?php
/**
 * CSE Department TaskHub - Universal Navigation Bar
 * Member 4: Notifications, Reminders & Reports
 */
$currentPage = basename($_SERVER['PHP_SELF']);
$activePath = $_SERVER['REQUEST_URI'] ?? '';

// Determine active state
$isDashboard = strpos($activePath, 'notifications') === false && 
               strpos($activePath, 'reminders') === false && 
               strpos($activePath, 'reports') === false;
$isNotifications = strpos($activePath, 'notifications') !== false;
$isReminders = strpos($activePath, 'reminders') !== false;
$isReports = strpos($activePath, 'reports') !== false;

// Compute base path relative to current script
$depth = substr_count(trim(parse_url($activePath, PHP_URL_PATH), '/'), '/');
$rootRel = ($isDashboard) ? './' : '../';
?>

<header class="hub-header">
  <div class="container-fluid px-lg-5">
    <div class="d-flex align-items-center justify-content-between">
      
      <!-- Brand Logo / Department Title -->
      <a href="<?php echo $rootRel; ?>index.php" class="hub-brand">
        <div class="brand-icon-box">
          <i class="bi bi-mortarboard-fill"></i>
        </div>
        <div>
          <h1 class="brand-title">CSE Department TaskHub</h1>
          <span class="brand-subtitle">Department Task & Workflow System</span>
        </div>
      </a>

      <!-- Central Module Nav -->
      <nav class="d-none d-md-flex align-items-center gap-2">
        <a href="<?php echo $rootRel; ?>index.php" class="nav-link-custom <?php echo $isDashboard ? 'active' : ''; ?>">
          <i class="bi bi-grid-1x2-fill"></i> Overview
        </a>
        <a href="<?php echo $rootRel; ?>notifications/index.php" class="nav-link-custom <?php echo $isNotifications ? 'active' : ''; ?>">
          <i class="bi bi-bell-fill"></i> Notifications
        </a>
        <a href="<?php echo $rootRel; ?>reminders/index.php" class="nav-link-custom <?php echo $isReminders ? 'active' : ''; ?>">
          <i class="bi bi-calendar-check-fill"></i> Reminders
        </a>
        <a href="<?php echo $rootRel; ?>reports/index.php" class="nav-link-custom <?php echo $isReports ? 'active' : ''; ?>">
          <i class="bi bi-bar-chart-fill"></i> Reports & Analytics
        </a>
      </nav>

      <!-- Right Action Items: Bell & Role Badge -->
      <div class="d-flex align-items-center gap-3">
        <!-- Module Role Badge -->
        <div class="d-none d-lg-flex align-items-center gap-2 px-3 py-1 rounded-pill" style="background: rgba(99, 102, 241, 0.1); border: 1px solid rgba(99, 102, 241, 0.25); font-size: 0.78rem;">
          <span class="badge bg-primary" style="font-size: 0.7rem;">Member 4</span>
          <span class="text-muted">Notifications • Reminders • Reports</span>
        </div>

        <!-- Notification Bell with Dropdown -->
        <div class="notif-bell-container">
          <button id="notif-bell-btn" class="notif-bell-btn" type="button" aria-label="Notifications" title="View Notifications">
            <i class="bi bi-bell-fill" style="font-size: 1.15rem;"></i>
            <span id="notif-unread-badge" class="notif-badge hidden">0</span>
          </button>

          <!-- Dropdown Panel -->
          <div id="notif-dropdown" class="notif-dropdown">
            <div class="notif-dropdown-header">
              <div class="d-flex align-items-center gap-2">
                <h6 class="mb-0 text-white" style="font-size: 0.95rem;">Notifications</h6>
                <span class="badge bg-secondary" style="font-size: 0.7rem;">Recent</span>
              </div>
              <button id="btn-dropdown-mark-all" class="btn btn-link p-0 text-decoration-none text-primary" style="font-size: 0.78rem;">
                Mark all read
              </button>
            </div>

            <!-- Scrollable list -->
            <div id="notif-dropdown-list" class="notif-dropdown-body">
              <!-- Populated via notifications.js -->
            </div>

            <div class="notif-dropdown-footer">
              <a href="<?php echo $rootRel; ?>notifications/index.php" class="text-primary text-decoration-none fw-semibold" style="font-size: 0.82rem;">
                Open Full Notification Center <i class="bi bi-arrow-right ms-1"></i>
              </a>
            </div>
          </div>
        </div>

      </div>

    </div>
  </div>
</header>
