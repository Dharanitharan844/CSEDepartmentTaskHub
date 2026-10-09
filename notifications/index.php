<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Notifications Center | CSE Department TaskHub</title>
  
  <!-- Bootstrap 5 CSS -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <!-- Bootstrap Icons -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  
  <!-- Global Design System -->
  <link href="../assets/css/global.css" rel="stylesheet">
</head>
<body>

  <!-- Navigation Bar -->
  <?php include_once '../includes/navbar.php'; ?>

  <main class="container-fluid px-lg-5 py-4">
    <!-- Breadcrumb & Title Area -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3 mb-4">
      <div>
        <nav aria-label="breadcrumb">
          <ol class="breadcrumb mb-1" style="font-size: 0.8rem;">
            <li class="breadcrumb-item"><a href="../index.php" class="text-muted text-decoration-none">Home</a></li>
            <li class="breadcrumb-item active text-primary" aria-current="page">Notifications Center</li>
          </ol>
        </nav>
        <h2 class="h3 mb-1 text-white">Notifications Center</h2>
        <p class="text-muted mb-0" style="font-size: 0.9rem;">
          Real-time alerts for task assignments, approaching deadlines, overdue milestones, and reviews.
        </p>
      </div>

      <div class="d-flex align-items-center gap-2">
        <button id="btn-page-mark-all" class="btn btn-hub-secondary">
          <i class="bi bi-check2-all"></i> Mark All as Read
        </button>
        <button class="btn btn-hub-primary" data-bs-toggle="modal" data-bs-target="#simulateNotifModal">
          <i class="bi bi-lightning-charge-fill"></i> Simulate Alert
        </button>
      </div>
    </div>

    <!-- Notification Filters Toolbar -->
    <div class="glass-panel p-3 mb-4">
      <div class="row g-3 align-items-center">
        <!-- Filter Tabs -->
        <div class="col-12 col-xl-8">
          <div class="d-flex flex-wrap gap-2">
            <button class="btn btn-sm btn-hub-secondary active" data-notif-filter="all">
              <i class="bi bi-list-ul"></i> All Alerts
            </button>
            <button class="btn btn-sm btn-hub-secondary" data-notif-filter="unread">
              <i class="bi bi-envelope-fill text-primary"></i> Unread Only
            </button>
            <button class="btn btn-sm btn-hub-secondary" data-notif-filter="task_assigned">
              <i class="bi bi-file-earmark-plus-fill text-indigo" style="color: #818cf8;"></i> Task Assigned
            </button>
            <button class="btn btn-sm btn-hub-secondary" data-notif-filter="deadline_approaching">
              <i class="bi bi-alarm-fill text-warning"></i> Approaching Deadlines
            </button>
            <button class="btn btn-sm btn-hub-secondary" data-notif-filter="task_overdue">
              <i class="bi bi-exclamation-triangle-fill text-danger"></i> Overdue Tasks
            </button>
            <button class="btn btn-sm btn-hub-secondary" data-notif-filter="submission_reviewed">
              <i class="bi bi-check-circle-fill text-success"></i> Reviewed Submissions
            </button>
          </div>
        </div>

        <!-- Search Bar -->
        <div class="col-12 col-xl-4">
          <div class="input-group">
            <span class="input-group-text bg-transparent border-end-0 text-muted" style="border-color: var(--glass-border);">
              <i class="bi bi-search"></i>
            </span>
            <input 
              type="text" 
              id="notif-search-input" 
              class="form-control form-control-hub border-start-0" 
              placeholder="Search notifications, tasks, senders..."
            >
          </div>
        </div>
      </div>
    </div>

    <!-- Status Subhead -->
    <div class="d-flex justify-content-between align-items-center mb-3">
      <div id="notif-filtered-count" class="text-muted fw-semibold" style="font-size: 0.85rem;">
        Showing all notifications
      </div>
      <div class="text-subtle" style="font-size: 0.8rem;">
        <i class="bi bi-shield-check text-success me-1"></i> Sync state: Persistent Local Mock (Ready for API integration)
      </div>
    </div>

    <!-- Main Notification List Container -->
    <div id="notifications-full-container">
      <!-- Populated dynamically by notifications.js -->
    </div>

  </main>

  <!-- ========================================================================
       SIMULATE NOTIFICATION MODAL
       ======================================================================== -->
  <div class="modal fade" id="simulateNotifModal" tabindex="-1" aria-labelledby="simulateNotifModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content modal-content-hub">
        <div class="modal-header modal-header-hub">
          <div class="d-flex align-items-center gap-2">
            <div class="brand-icon-box" style="width: 32px; height: 32px; font-size: 0.9rem;">
              <i class="bi bi-lightning-charge"></i>
            </div>
            <h5 class="modal-title mb-0 text-white" id="simulateNotifModalLabel">Simulate Department Alert</h5>
          </div>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        
        <form id="simulate-notif-form">
          <div class="modal-body p-4">
            <p class="text-muted mb-3" style="font-size: 0.85rem;">
              Trigger an instantaneous notification event to test bell counter badges, dropdown feeds, and UI responses.
            </p>

            <!-- Quick Presets -->
            <div class="mb-3">
              <label class="form-label-hub">Quick Preset Template</label>
              <select id="sim-preset-select" class="form-select-hub">
                <option value="">-- Choose a preset scenario --</option>
                <option value="task_assigned">1. Assigned Task (Hackathon Coordinator)</option>
                <option value="deadline_approaching">2. Approaching Deadline (Question Bank)</option>
                <option value="task_overdue">3. Overdue Task (Faculty Appraisal Dossier)</option>
                <option value="submission_reviewed">4. Reviewed Submission (IoT Lab Purchase)</option>
              </select>
            </div>

            <!-- Type -->
            <div class="mb-3">
              <label class="form-label-hub">Alert Category / Event Type *</label>
              <select id="sim-notif-type" class="form-select-hub" required>
                <option value="task_assigned">Task Assigned</option>
                <option value="deadline_approaching">Approaching Deadline</option>
                <option value="task_overdue">Overdue Task</option>
                <option value="submission_reviewed">Reviewed Submission</option>
              </select>
            </div>

            <!-- Title -->
            <div class="mb-3">
              <label class="form-label-hub">Notification Title *</label>
              <input type="text" id="sim-notif-title" class="form-control-hub" placeholder="e.g. NAAC Audit Committee Task Assigned" required>
            </div>

            <!-- Message -->
            <div class="mb-3">
              <label class="form-label-hub">Message Details</label>
              <textarea id="sim-notif-message" class="form-control-hub" rows="2" placeholder="Brief explanation or instruction for faculty member"></textarea>
            </div>

            <!-- Sender & Priority -->
            <div class="row g-2">
              <div class="col-6">
                <label class="form-label-hub">Sender / Authority</label>
                <input type="text" id="sim-notif-sender" class="form-control-hub" value="HOD Office" required>
              </div>
              <div class="col-6">
                <label class="form-label-hub">Priority</label>
                <select id="sim-notif-priority" class="form-select-hub">
                  <option value="high">High</option>
                  <option value="medium" selected>Medium</option>
                  <option value="low">Low</option>
                </select>
              </div>
            </div>

          </div>
          <div class="modal-footer modal-footer-hub">
            <button type="button" class="btn btn-hub-secondary" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" class="btn btn-hub-primary">
              <i class="bi bi-send-fill"></i> Trigger Notification
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- Scripts -->
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
  <script src="../assets/js/api.js"></script>
  <script src="../assets/js/notifications.js"></script>
</body>
</html>
