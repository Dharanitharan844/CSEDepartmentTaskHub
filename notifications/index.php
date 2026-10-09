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

      <div class="d-flex flex-wrap align-items-center gap-2">
        <button class="btn btn-sm btn-hub-secondary" onclick="openDeliveryAuditModal()">
          <i class="bi bi-broadcast-pin text-info"></i> Channel Delivery Audit
        </button>
        <button class="btn btn-sm btn-hub-secondary" onclick="openContactVerificationModal()">
          <i class="bi bi-shield-check text-success"></i> Phone &amp; OTP Verification
        </button>
        <button id="btn-page-mark-all" class="btn btn-sm btn-hub-secondary">
          <i class="bi bi-check2-all"></i> Mark All as Read
        </button>
        <button class="btn btn-sm btn-hub-primary" data-bs-toggle="modal" data-bs-target="#simulateNotifModal">
          <i class="bi bi-lightning-charge-fill"></i> Simulate Alert
        </button>
      </div>
    </div>

    <!-- Multi-Channel Delivery Status Banner -->
    <div class="row g-3 mb-4">
      <div class="col-12 col-md-4">
        <div class="glass-panel p-3 d-flex align-items-center gap-3">
          <div class="rounded-circle p-2" style="background: rgba(99, 102, 241, 0.15); color: #818cf8;">
            <i class="bi bi-app-indicator fs-4"></i>
          </div>
          <div>
            <div class="fw-semibold text-white" style="font-size: 0.9rem;">Channel 1: In-App</div>
            <div class="text-muted" style="font-size: 0.78rem;">Real-time bell counter &amp; database feed</div>
            <span class="badge bg-success bg-opacity-25 text-success mt-1" style="font-size: 0.68rem;">Always Active</span>
          </div>
        </div>
      </div>
      <div class="col-12 col-md-4">
        <div class="glass-panel p-3 d-flex align-items-center gap-3">
          <div class="rounded-circle p-2" style="background: rgba(16, 185, 129, 0.15); color: #34d399;">
            <i class="bi bi-envelope-at-fill fs-4"></i>
          </div>
          <div>
            <div class="fw-semibold text-white" style="font-size: 0.9rem;">Channel 2: Email (SMTP)</div>
            <div class="text-muted" style="font-size: 0.78rem;">HTML task dossiers &amp; secure links</div>
            <span class="badge bg-info bg-opacity-25 text-info mt-1" style="font-size: 0.68rem;">SMTP Configurable</span>
          </div>
        </div>
      </div>
      <div class="col-12 col-md-4">
        <div class="glass-panel p-3 d-flex align-items-center gap-3">
          <div class="rounded-circle p-2" style="background: rgba(245, 158, 11, 0.15); color: #fbbf24;">
            <i class="bi bi-chat-dots-fill fs-4"></i>
          </div>
          <div>
            <div class="fw-semibold text-white" style="font-size: 0.9rem;">Channel 3: SMS (E.164)</div>
            <div class="text-muted" style="font-size: 0.78rem;">Twilio &amp; MSG91 (DLT Approved)</div>
            <span class="badge bg-warning bg-opacity-25 text-warning mt-1" style="font-size: 0.68rem;">TRAI / DLT Protected</span>
          </div>
        </div>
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
            <button class="btn btn-sm btn-hub-secondary" data-notif-filter="task_completed">
              <i class="bi bi-check2-all text-success"></i> Completed
            </button>
            <button class="btn btn-sm btn-hub-secondary" data-notif-filter="task_completed_late">
              <i class="bi bi-clock-history text-warning"></i> Completed Late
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
  <!-- ========================================================================
       MULTI-CHANNEL DELIVERY AUDIT MODAL (In-App, Email, SMS)
       ======================================================================== -->
  <div class="modal fade" id="deliveryAuditModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
      <div class="modal-content modal-content-hub">
        <div class="modal-header modal-header-hub">
          <h5 class="modal-title text-white"><i class="bi bi-broadcast text-info me-2"></i>Multi-Channel Delivery Audit Trail</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body p-4">
          <p class="text-muted mb-3" style="font-size: 0.85rem;">
            Real-time delivery verification across In-App, Email (SMTP), and SMS (Twilio/MSG91). Shows timestamps, destination addresses, and safe error logs.
          </p>
          <div class="table-responsive" style="max-height: 380px;">
            <table class="table-hub">
              <thead>
                <tr>
                  <th>Event Type</th>
                  <th>Channel</th>
                  <th>Recipient Contact</th>
                  <th>Status</th>
                  <th>Sent Timestamp</th>
                </tr>
              </thead>
              <tbody id="deliveries-tbody">
                <tr><td colspan="5" class="text-center text-muted p-3">Loading delivery audit records...</td></tr>
              </tbody>
            </table>
          </div>
        </div>
        <div class="modal-footer modal-footer-hub">
          <button type="button" class="btn btn-sm btn-hub-secondary" onclick="loadDeliveryRecords()"><i class="bi bi-arrow-clockwise"></i> Refresh</button>
          <button type="button" class="btn btn-sm btn-hub-primary" data-bs-dismiss="modal">Close</button>
        </div>
      </div>
    </div>
  </div>

  <!-- ========================================================================
       FACULTY CONTACT & PHONE OTP VERIFICATION MODAL
       ======================================================================== -->
  <div class="modal fade" id="verifyContactModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content modal-content-hub">
        <div class="modal-header modal-header-hub">
          <h5 class="modal-title text-white"><i class="bi bi-shield-check text-success me-2"></i>Faculty Contact &amp; OTP Verification</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body p-4">
          <div class="p-3 mb-3 rounded-3" style="background: rgba(255,255,255,0.03); border: 1px solid var(--glass-border);">
            <div class="d-flex justify-content-between align-items-center mb-1">
              <span class="text-muted" style="font-size: 0.8rem;">Current Account:</span>
              <span class="badge bg-primary" id="contact-modal-user">--</span>
            </div>
            <div class="d-flex justify-content-between align-items-center">
              <span class="text-muted" style="font-size: 0.8rem;">Phone Status:</span>
              <span id="contact-phone-status-badge" class="badge-status badge-approaching">Unverified</span>
            </div>
          </div>

          <form id="contact-update-form">
            <div class="mb-3">
              <label class="form-label-hub">Verified Email Address *</label>
              <input type="email" id="contact-email" class="form-control-hub" required>
            </div>
            <div class="mb-3">
              <label class="form-label-hub">E.164 Phone Number *</label>
              <div class="input-group">
                <input type="text" id="contact-phone" class="form-control-hub" placeholder="+919876543210" required>
                <button type="button" class="btn btn-hub-secondary" onclick="handleSendOTP()"><i class="bi bi-send me-1"></i> Send OTP</button>
              </div>
              <span class="text-muted" style="font-size: 0.75rem;">Must follow E.164 standard (e.g. +91 followed by 10 digits).</span>
            </div>
          </form>

          <hr style="border-color: var(--glass-border);">

          <div class="mb-2">
            <label class="form-label-hub">Enter 6-Digit Phone OTP Code</label>
            <div class="input-group">
              <input type="text" id="otp-input" class="form-control-hub font-monospace text-center fs-5" maxlength="6" placeholder="______">
              <button type="button" class="btn btn-hub-primary" onclick="handleVerifyOTP()"><i class="bi bi-check2-circle me-1"></i> Verify Code</button>
            </div>
            <div class="text-info mt-1" id="otp-hint-msg" style="font-size: 0.78rem;"></div>
          </div>
        </div>
        <div class="modal-footer modal-footer-hub">
          <button type="button" class="btn btn-hub-secondary" data-bs-dismiss="modal">Close</button>
        </div>
      </div>
    </div>
  </div>

  <!-- Scripts -->
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
  <script src="../assets/js/api.js"></script>
  <script src="../assets/js/notifications.js"></script>
</body>
</html>
