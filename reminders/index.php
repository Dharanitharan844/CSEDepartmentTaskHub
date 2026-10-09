<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Department Reminders | CSE Department TaskHub</title>
  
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
    <!-- Breadcrumb & Header -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3 mb-4">
      <div>
        <nav aria-label="breadcrumb">
          <ol class="breadcrumb mb-1" style="font-size: 0.8rem;">
            <li class="breadcrumb-item"><a href="../index.php" class="text-muted text-decoration-none">Home</a></li>
            <li class="breadcrumb-item active text-primary" aria-current="page">Reminders</li>
          </ol>
        </nav>
        <h2 class="h3 mb-1 text-white">Department Task Reminders</h2>
        <p class="text-muted mb-0" style="font-size: 0.9rem;">
          Schedule personal and departmental milestone alerts, track deadlines, and maintain workflow continuity.
        </p>
      </div>

      <div class="d-flex align-items-center gap-2">
        <button class="btn btn-hub-primary" onclick="openCreateReminderModal()">
          <i class="bi bi-plus-circle-fill"></i> New Reminder
        </button>
      </div>
    </div>

    <!-- Architecture Callout: Reliable Reminder Handling -->
    <div class="integration-badge-box mb-4">
      <div class="d-flex align-items-center gap-3">
        <div class="text-warning fs-4">
          <i class="bi bi-shield-lock-fill"></i>
        </div>
        <div>
          <strong class="text-white">Reliable Background Reminders Architecture:</strong>
          <span class="text-muted ms-1">
            To prevent missed alerts due to tab dormancy or browser suspensions, timestamps are validated against the server/system clock on each render, and ready for server-side CRON/mail integration in production.
          </span>
        </div>
      </div>
      <span class="badge bg-dark border border-secondary text-muted d-none d-lg-inline-block">Member 4 Architecture Spec</span>
    </div>

    <!-- Filters & Search Toolbar -->
    <div class="glass-panel p-3 mb-4">
      <div class="row g-3 align-items-center">
        <!-- Filter Tabs -->
        <div class="col-12 col-xl-8">
          <div class="d-flex flex-wrap gap-2">
            <button class="btn btn-sm btn-hub-secondary active" data-rem-filter="all">
              <i class="bi bi-grid-fill"></i> All Reminders
            </button>
            <button class="btn btn-sm btn-hub-secondary" data-rem-filter="due_today">
              <i class="bi bi-alarm-fill text-warning"></i> Due Today
            </button>
            <button class="btn btn-sm btn-hub-secondary" data-rem-filter="upcoming">
              <i class="bi bi-calendar-event text-info"></i> Upcoming
            </button>
            <button class="btn btn-sm btn-hub-secondary" data-rem-filter="high_priority">
              <i class="bi bi-flag-fill text-danger"></i> High Priority
            </button>
            <button class="btn btn-sm btn-hub-secondary" data-rem-filter="overdue">
              <i class="bi bi-exclamation-octagon-fill text-danger"></i> Overdue
            </button>
            <button class="btn btn-sm btn-hub-secondary" data-rem-filter="completed">
              <i class="bi bi-check-circle-fill text-success"></i> Completed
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
              id="reminder-search-input" 
              class="form-control form-control-hub border-start-0" 
              placeholder="Search reminders, categories, task IDs..."
            >
          </div>
        </div>
      </div>
    </div>

    <!-- Counter line -->
    <div class="d-flex justify-content-between align-items-center mb-3">
      <div id="reminders-filtered-count" class="text-muted fw-semibold" style="font-size: 0.85rem;">
        Loading reminders...
      </div>
      <div class="text-subtle" style="font-size: 0.8rem;">
        <i class="bi bi-arrow-repeat me-1"></i> Auto-evaluating status intervals
      </div>
    </div>

    <!-- Main List Container -->
    <div id="reminders-container">
      <!-- Populated via reminders.js -->
    </div>

  </main>

  <!-- ========================================================================
       CREATE / EDIT REMINDER MODAL
       ======================================================================== -->
  <div class="modal fade" id="reminderModal" tabindex="-1" aria-labelledby="reminderModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content modal-content-hub">
        <div class="modal-header modal-header-hub">
          <div class="d-flex align-items-center gap-2">
            <div class="brand-icon-box" style="width: 32px; height: 32px; font-size: 0.9rem;">
              <i class="bi bi-calendar-check"></i>
            </div>
            <h5 class="modal-title mb-0 text-white" id="reminder-modal-title">Create New Reminder</h5>
          </div>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>

        <form id="reminder-form">
          <div class="modal-body p-4">
            
            <!-- Title -->
            <div class="mb-3">
              <label class="form-label-hub" for="rem-title">Reminder Title / Milestone *</label>
              <input type="text" id="rem-title" class="form-control-hub" placeholder="e.g. Upload Lab Viva Examination Marks" required>
            </div>

            <!-- Description / Notes -->
            <div class="mb-3">
              <label class="form-label-hub" for="rem-desc">Description / Instructions</label>
              <textarea id="rem-desc" class="form-control-hub" rows="2" placeholder="Details, documents to attach, or submission links..."></textarea>
            </div>

            <!-- Date and Time Picker -->
            <div class="mb-3">
              <label class="form-label-hub" for="rem-due-datetime">Target Date & Time *</label>
              <input type="datetime-local" id="rem-due-datetime" class="form-control-hub" required>
              <div class="text-muted mt-1" style="font-size: 0.75rem;">
                Time is parsed against the standard ISO/RFC timeline with local timezone compensation.
              </div>
            </div>

            <!-- Priority & Category -->
            <div class="row g-2 mb-3">
              <div class="col-6">
                <label class="form-label-hub" for="rem-priority">Priority</label>
                <select id="rem-priority" class="form-select-hub">
                  <option value="high">High (Urgent)</option>
                  <option value="medium" selected>Medium</option>
                  <option value="low">Low</option>
                </select>
              </div>

              <div class="col-6">
                <label class="form-label-hub" for="rem-category">Category</label>
                <select id="rem-category" class="form-select-hub">
                  <option value="General">General</option>
                  <option value="Exam Cell">Exam Cell</option>
                  <option value="NBA / Accreditation">NBA / Accreditation</option>
                  <option value="Lab & Infra">Lab & Infrastructure</option>
                  <option value="Mentorship">Student Mentorship</option>
                  <option value="Department Meeting">Department Meeting</option>
                </select>
              </div>
            </div>

            <!-- Associated Task & Recurrence -->
            <div class="row g-2">
              <div class="col-6">
                <label class="form-label-hub" for="rem-task-id">Associated Task ID (Optional)</label>
                <input type="text" id="rem-task-id" class="form-control-hub" placeholder="e.g. TASK-842">
              </div>

              <div class="col-6">
                <label class="form-label-hub" for="rem-repeat">Repeat Cycle</label>
                <select id="rem-repeat" class="form-select-hub">
                  <option value="none" selected>No Repeat (One-time)</option>
                  <option value="daily">Daily</option>
                  <option value="weekly">Weekly</option>
                  <option value="monthly">Monthly</option>
                </select>
              </div>
            </div>

          </div>

          <div class="modal-footer modal-footer-hub">
            <button type="button" class="btn btn-hub-secondary" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" class="btn btn-hub-primary">
              <i class="bi bi-check-lg"></i> Save Reminder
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
  <script src="../assets/js/reminders.js"></script>
</body>
</html>
