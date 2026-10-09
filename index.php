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

    <!-- Interactive Live Task Workflow Console (End-to-End Demonstration) -->
    <div class="glass-panel p-4 mb-4" id="task-workflow-console">
      <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3 mb-3">
        <div>
          <div class="d-flex align-items-center gap-2">
            <h4 class="text-white mb-0" style="font-size: 1.15rem;">Live Task Workflow Console</h4>
            <span class="badge bg-primary" id="workflow-active-role">Loading...</span>
          </div>
          <p class="text-muted mb-0" style="font-size: 0.85rem;">
            Test the agreed end-to-end task status rules: Assigned → In Progress → Completed / Completed Late / Overdue.
          </p>
        </div>

        <div class="d-flex align-items-center gap-2">
          <button class="btn btn-sm btn-hub-primary" id="btn-open-assign-modal" data-bs-toggle="modal" data-bs-target="#assignTaskModal">
            <i class="bi bi-plus-circle-fill"></i> Assign New Task (HOD)
          </button>
          <button class="btn btn-sm btn-hub-secondary" onclick="loadWorkflowTasks()">
            <i class="bi bi-arrow-clockwise"></i> Refresh Tasks
          </button>
        </div>
      </div>

      <!-- Live Tasks Table -->
      <div class="table-responsive">
        <table class="table-hub">
          <thead>
            <tr>
              <th>Task Reference</th>
              <th>Assigned To</th>
              <th>Deadline</th>
              <th class="text-center">Priority</th>
              <th class="text-center">Workflow Status</th>
              <th class="text-end">Actions</th>
            </tr>
          </thead>
          <tbody id="workflow-tasks-tbody">
            <tr><td colspan="6" class="text-center text-muted p-4">Loading active workflow tasks...</td></tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Assign Task Modal (HOD Action) -->
    <div class="modal fade" id="assignTaskModal" tabindex="-1" aria-hidden="true">
      <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content modal-content-hub">
          <div class="modal-header modal-header-hub">
            <h5 class="modal-title text-white"><i class="bi bi-file-earmark-plus text-primary me-2"></i>Assign Department Task</h5>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
          </div>
          <form id="assign-task-form">
            <div class="modal-body p-4">
              <div class="mb-3">
                <label class="form-label-hub">Task Title *</label>
                <input type="text" id="assign-title" class="form-control-hub" placeholder="e.g. NBA Tier-1 Faculty Appraisal Dossier" required>
              </div>
              <div class="mb-3">
                <label class="form-label-hub">Assigned Faculty Member *</label>
                <select id="assign-faculty" class="form-select-hub" required>
                  <option value="FAC-02">Dr. S. Anitha (Associate Professor)</option>
                  <option value="FAC-03">Prof. M. Vignesh (Assistant Professor)</option>
                  <option value="FAC-04">Dr. P. Shalini (Associate Professor)</option>
                  <option value="FAC-05">Prof. R. Dinesh (Assistant Professor)</option>
                </select>
              </div>
              <div class="mb-3">
                <label class="form-label-hub">Target Deadline *</label>
                <input type="datetime-local" id="assign-deadline" class="form-control-hub" required>
                <span class="text-muted" style="font-size: 0.75rem;">Set past deadline to test 'Overdue' status, or future for 'On-Time' testing.</span>
              </div>
              <div class="row g-2 mb-3">
                <div class="col-6">
                  <label class="form-label-hub">Priority</label>
                  <select id="assign-priority" class="form-select-hub">
                    <option value="high">High</option>
                    <option value="medium" selected>Medium</option>
                    <option value="low">Low</option>
                  </select>
                </div>
                <div class="col-6">
                  <label class="form-label-hub">Category</label>
                  <select id="assign-category" class="form-select-hub">
                    <option value="Accreditation">Accreditation</option>
                    <option value="Exam Cell">Exam Cell</option>
                    <option value="Curriculum">Curriculum</option>
                    <option value="General">General</option>
                  </select>
                </div>
              </div>
              <div class="mb-2">
                <label class="form-label-hub">Instructions / Description</label>
                <textarea id="assign-desc" class="form-control-hub" rows="2" placeholder="Specific requirements or submission guidelines..."></textarea>
              </div>
            </div>
            <div class="modal-footer modal-footer-hub">
              <button type="button" class="btn btn-hub-secondary" data-bs-dismiss="modal">Cancel</button>
              <button type="submit" class="btn btn-hub-primary"><i class="bi bi-send-fill"></i> Assign &amp; Notify</button>
            </div>
          </form>
        </div>
      </div>
    </div>

    <!-- Submit Task Completion Modal -->
    <div class="modal fade" id="submitTaskModal" tabindex="-1" aria-hidden="true">
      <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content modal-content-hub">
          <div class="modal-header modal-header-hub">
            <h5 class="modal-title text-white"><i class="bi bi-check-circle text-success me-2"></i>Submit Task Completion</h5>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
          </div>
          <form id="submit-task-form">
            <input type="hidden" id="submit-task-id">
            <div class="modal-body p-4">
              <div class="p-3 mb-3 rounded-3" style="background: rgba(255,255,255,0.03); border: 1px solid var(--glass-border);">
                <div class="text-muted" style="font-size: 0.78rem;">TASK BEING SUBMITTED</div>
                <div class="fw-bold text-white fs-6" id="submit-task-title">--</div>
                <div class="text-danger mt-1" style="font-size: 0.8rem;" id="submit-task-deadline-info">--</div>
              </div>
              <div class="mb-3">
                <label class="form-label-hub">Completion Notes / Deliverable Summary *</label>
                <textarea id="submit-notes" class="form-control-hub" rows="3" placeholder="Explain completion details or verification evidence..." required>Completed as requested. Verification report attached.</textarea>
              </div>
              <div class="mb-2">
                <label class="form-label-hub">Attachment File / Safe Document Reference</label>
                <input type="text" id="submit-attachment" class="form-control-hub" placeholder="e.g. doc_verification_oct2026.pdf">
              </div>
            </div>
            <div class="modal-footer modal-footer-hub">
              <button type="button" class="btn btn-hub-secondary" data-bs-dismiss="modal">Cancel</button>
              <button type="submit" class="btn btn-hub-primary"><i class="bi bi-check2-circle"></i> Confirm Completion</button>
            </div>
          </form>
        </div>
      </div>
    </div>

    <script>
    async function loadWorkflowTasks() {
      const tbody = document.getElementById('workflow-tasks-tbody');
      const roleBadge = document.getElementById('workflow-active-role');
      const assignBtn = document.getElementById('btn-open-assign-modal');

      const user = await TaskHubAPI.auth.getCurrentUser();
      if (roleBadge) {
        roleBadge.textContent = `${user.name} (${user.role.toUpperCase()})`;
        roleBadge.className = user.role === 'hod' ? 'badge bg-danger' : 'badge bg-primary';
      }
      if (assignBtn) {
        assignBtn.style.display = (user.role === 'hod' || user.role === 'admin') ? 'inline-flex' : 'none';
      }

      const tasks = await TaskHubAPI.tasks.getAll();
      if (!tasks || tasks.length === 0) {
        tbody.innerHTML = `<tr><td colspan="6" class="text-center text-muted p-4">No tasks found for ${user.name}.</td></tr>`;
        return;
      }

      tbody.innerHTML = tasks.map(t => {
        const st = t.effective_status;
        const statusBadge = st === 'completed' ? '<span class="badge-status badge-reviewed"><i class="bi bi-check-circle-fill"></i> Completed</span>' :
                            st === 'completed_late' ? '<span class="badge-status badge-approaching"><i class="bi bi-clock-history"></i> Completed Late</span>' :
                            st === 'overdue' ? '<span class="badge-status badge-overdue"><i class="bi bi-exclamation-triangle-fill"></i> Overdue</span>' :
                            st === 'in_progress' ? '<span class="badge-status badge-info"><i class="bi bi-hourglass-split"></i> In Progress</span>' :
                            '<span class="badge-status badge-assigned"><i class="bi bi-file-earmark-text"></i> Assigned</span>';

        const isOwner = t.assigned_to === user.id;
        const canStart = isOwner && (st === 'assigned' || st === 'overdue');
        const canSubmit = isOwner && st !== 'completed' && st !== 'completed_late';

        return `
          <tr>
            <td>
              <div class="fw-semibold text-white">${t.title}</div>
              <div class="text-muted" style="font-size: 0.75rem;">ID: <span class="mono">${t.id}</span> • Cat: ${t.category || 'General'}</div>
            </td>
            <td>
              <div class="text-white">${t.assignee_name || t.assigned_to}</div>
              <div class="text-muted" style="font-size: 0.75rem;">${t.assignee_designation || ''}</div>
            </td>
            <td>
              <div style="font-size: 0.85rem;" class="${st === 'overdue' ? 'text-danger fw-bold' : 'text-white'}">
                ${new Date(t.applicable_deadline).toLocaleString()}
              </div>
              ${t.submitted_at ? `<div class="text-muted" style="font-size: 0.72rem;">Submitted: ${new Date(t.submitted_at).toLocaleTimeString()}</div>` : ''}
            </td>
            <td class="text-center">
              <span class="badge" style="background: rgba(255,255,255,0.06); text-transform: uppercase; font-size: 0.7rem;">
                ${t.priority}
              </span>
            </td>
            <td class="text-center">${statusBadge}</td>
            <td class="text-end">
              <div class="d-inline-flex gap-1">
                ${canStart ? `
                  <button class="btn btn-sm btn-hub-secondary" onclick="startWorkflowTask('${t.id}')" title="Mark In Progress">
                    Start
                  </button>
                ` : ''}
                ${canSubmit ? `
                  <button class="btn btn-sm btn-hub-primary" onclick="openSubmitModal('${t.id}', '${encodeURIComponent(t.title)}', '${t.applicable_deadline}')">
                    Submit
                  </button>
                ` : ''}
                ${st === 'completed' || st === 'completed_late' ? `
                  <span class="text-success" style="font-size: 0.8rem;"><i class="bi bi-check2-all"></i> Finished</span>
                ` : ''}
              </div>
            </td>
          </tr>
        `;
      }).join('');
    }

    async function startWorkflowTask(taskId) {
      await TaskHubAPI.tasks.start(taskId);
      showToast('Task marked as In Progress', 'info');
      loadWorkflowTasks();
    }

    function openSubmitModal(id, titleEsc, deadline) {
      document.getElementById('submit-task-id').value = id;
      document.getElementById('submit-task-title').textContent = decodeURIComponent(titleEsc);
      document.getElementById('submit-task-deadline-info').textContent = `Target Deadline: ${new Date(deadline).toLocaleString()}`;
      new bootstrap.Modal(document.getElementById('submitTaskModal')).show();
    }

    document.addEventListener('DOMContentLoaded', () => {
      loadWorkflowTasks();

      // Assign form submit
      const assignForm = document.getElementById('assign-task-form');
      if (assignForm) {
        assignForm.addEventListener('submit', async (e) => {
          e.preventDefault();
          const title = document.getElementById('assign-title').value.trim();
          const assigned_to = document.getElementById('assign-faculty').value;
          const deadline = new Date(document.getElementById('assign-deadline').value).toISOString();
          const priority = document.getElementById('assign-priority').value;
          const category = document.getElementById('assign-category').value;
          const description = document.getElementById('assign-desc').value.trim();

          const res = await TaskHubAPI.tasks.assign({ title, assigned_to, deadline, priority, category, description });
          bootstrap.Modal.getInstance(document.getElementById('assignTaskModal')).hide();
          assignForm.reset();
          showToast(res.message || 'Task assigned successfully', 'success');
          loadWorkflowTasks();
          updateNotificationBadge();
        });
      }

      // Submit form submit
      const submitForm = document.getElementById('submit-task-form');
      if (submitForm) {
        submitForm.addEventListener('submit', async (e) => {
          e.preventDefault();
          const taskId = document.getElementById('submit-task-id').value;
          const notes = document.getElementById('submit-notes').value.trim();
          const file_attachment = document.getElementById('submit-attachment').value.trim();

          const res = await TaskHubAPI.tasks.submit(taskId, { notes, file_attachment });
          bootstrap.Modal.getInstance(document.getElementById('submitTaskModal')).hide();
          showToast(res.message, res.is_late ? 'warning' : 'success');
          loadWorkflowTasks();
          updateNotificationBadge();
        });
      }

      // Default datetime to tomorrow
      const dInput = document.getElementById('assign-deadline');
      if (dInput) {
        const d = new Date(Date.now() + 24 * 3600 * 1000);
        d.setHours(17, 0, 0, 0);
        dInput.value = (new Date(d.getTime() - d.getTimezoneOffset() * 60000)).toISOString().slice(0, 16);
      }
    });
    </script>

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
