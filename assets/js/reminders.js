/**
 * CSE Department TaskHub - Reminders Logic
 * Member 4: Notifications, Reminders & Reports
 * 
 * Features:
 * - Complete CRUD for Reminders (Create, Read, Update, Delete)
 * - Accurate Date & Time computation (Upcoming, Due Today, Overdue, Completed)
 * - Priority & Category tagging
 * - Status toggle (Complete / Active)
 * - Architecture safety: Does not rely on flaky browser timers alone for alerts;
 *   calculates real-time state against target timestamps on each tick/refresh.
 */

document.addEventListener('DOMContentLoaded', () => {
  if (document.getElementById('reminders-container')) {
    initRemindersPage();
  }
});

let currentReminderFilter = 'all';
let currentReminderSearch = '';
let editingReminderId = null;

function initRemindersPage() {
  // Filter tabs
  const filterBtns = document.querySelectorAll('[data-rem-filter]');
  filterBtns.forEach(btn => {
    btn.addEventListener('click', () => {
      filterBtns.forEach(b => b.classList.remove('active'));
      btn.classList.add('active');
      currentReminderFilter = btn.dataset.remFilter;
      renderRemindersList();
    });
  });

  // Search input
  const searchInput = document.getElementById('reminder-search-input');
  if (searchInput) {
    searchInput.addEventListener('input', (e) => {
      currentReminderSearch = e.target.value.toLowerCase().trim();
      renderRemindersList();
    });
  }

  // Create / Save Reminder Form
  const form = document.getElementById('reminder-form');
  if (form) {
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      await handleSaveReminder();
    });
  }

  // Set default min datetime-local to current time for creation
  const dueDateTimeInput = document.getElementById('rem-due-datetime');
  if (dueDateTimeInput) {
    const now = new Date();
    // Offset for local ISO format YYYY-MM-DDTHH:mm
    const tzOffset = now.getTimezoneOffset() * 60000;
    const localISOTime = (new Date(now.getTime() - tzOffset)).toISOString().slice(0, 16);
    dueDateTimeInput.min = localISOTime;
  }

  // Initial render
  renderRemindersList();

  // Periodic status update check (every 30 seconds to update 'Due Today' / 'Overdue' badges without page reload)
  setInterval(() => {
    renderRemindersList(false); // background silent update
  }, 30000);
}

async function renderRemindersList(showLoading = true) {
  const container = document.getElementById('reminders-container');
  const countEl = document.getElementById('reminders-filtered-count');
  if (!container) return;

  if (showLoading) {
    container.innerHTML = `<div class="p-5 text-center text-muted">Loading reminders...</div>`;
  }

  let items = await TaskHubAPI.reminders.getAll(currentReminderFilter);

  // Apply search
  if (currentReminderSearch) {
    items = items.filter(r => 
      r.title.toLowerCase().includes(currentReminderSearch) ||
      (r.description && r.description.toLowerCase().includes(currentReminderSearch)) ||
      (r.category && r.category.toLowerCase().includes(currentReminderSearch)) ||
      (r.associatedTask && r.associatedTask.toLowerCase().includes(currentReminderSearch))
    );
  }

  if (countEl) {
    countEl.textContent = `${items.length} reminder${items.length === 1 ? '' : 's'}`;
  }

  if (items.length === 0) {
    container.innerHTML = `
      <div class="glass-panel p-5 text-center">
        <i class="bi bi-calendar-check text-muted" style="font-size: 2.5rem; display: block; margin-bottom: 0.75rem;"></i>
        <h5 class="text-white">No reminders found</h5>
        <p class="text-muted mb-3" style="font-size: 0.9rem;">
          You don't have any reminders matching this view.
        </p>
        <button class="btn btn-sm btn-hub-primary" onclick="openCreateReminderModal()">
          <i class="bi bi-plus-lg"></i> Create New Reminder
        </button>
      </div>`;
    return;
  }

  container.innerHTML = items.map(rem => createReminderCardHtml(rem)).join('');
}

function calculateReminderStatus(rem) {
  if (rem.status === 'completed') {
    return {
      label: 'Completed',
      badgeClass: 'badge-reviewed',
      icon: 'bi-check-circle-fill',
      isOverdue: false
    };
  }

  const now = new Date();
  const dueDate = new Date(rem.dueDateTime);
  const diffMs = dueDate.getTime() - now.getTime();

  if (diffMs < 0) {
    // Overdue
    const hoursPast = Math.abs(Math.floor(diffMs / (1000 * 60 * 60)));
    const daysPast = Math.floor(hoursPast / 24);
    const timeText = daysPast > 0 ? `${daysPast}d overdue` : `${hoursPast}h overdue`;
    return {
      label: `Overdue (${timeText})`,
      badgeClass: 'badge-overdue',
      icon: 'bi-exclamation-octagon-fill',
      isOverdue: true
    };
  }

  const diffHours = Math.floor(diffMs / (1000 * 60 * 60));
  if (dueDate.toDateString() === now.toDateString()) {
    return {
      label: `Due Today (${diffHours}h left)`,
      badgeClass: 'badge-approaching',
      icon: 'bi-alarm-fill',
      isOverdue: false
    };
  }

  const daysLeft = Math.ceil(diffMs / (1000 * 60 * 60 * 24));
  return {
    label: `Upcoming (${daysLeft}d left)`,
    badgeClass: 'badge-info',
    icon: 'bi-calendar-event',
    isOverdue: false
  };
}

function createReminderCardHtml(rem) {
  const statusInfo = calculateReminderStatus(rem);
  const dueDate = new Date(rem.dueDateTime);
  const formattedDate = dueDate.toLocaleDateString('en-US', {
    weekday: 'short',
    month: 'short',
    day: 'numeric',
    year: 'numeric'
  });
  const formattedTime = dueDate.toLocaleTimeString('en-US', {
    hour: '2-digit',
    minute: '2-digit'
  });

  const priorityColor = rem.priority === 'high' ? '#f87171' : (rem.priority === 'medium' ? '#fbbf24' : '#38bdf8');
  const isCompleted = rem.status === 'completed';

  return `
    <div class="glass-panel glass-panel-interactive mb-3 p-3 p-md-4 position-relative" style="${isCompleted ? 'opacity: 0.65;' : ''}">
      <div class="d-flex flex-column flex-md-row justify-content-between align-items-start gap-3">
        <div class="d-flex align-items-start gap-3 flex-grow-1">
          <!-- Checkbox toggle -->
          <div class="form-check mt-1">
            <input 
              class="form-check-input" 
              type="checkbox" 
              ${isCompleted ? 'checked' : ''} 
              onchange="toggleReminderStatus('${rem.id}')"
              id="chk-${rem.id}"
              style="width: 20px; height: 20px; cursor: pointer;"
              title="Mark as completed/active"
            >
          </div>

          <div class="flex-grow-1">
            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
              <h5 class="mb-0 text-white ${isCompleted ? 'text-decoration-line-through text-muted' : ''}" style="font-size: 1.05rem;">
                ${rem.title}
              </h5>
              <span class="badge-status ${statusInfo.badgeClass}">
                <i class="bi ${statusInfo.icon}"></i> ${statusInfo.label}
              </span>
              <span class="badge" style="background: rgba(255,255,255,0.06); color: ${priorityColor}; border: 1px solid ${priorityColor}44; font-size: 0.72rem;">
                <i class="bi bi-flag-fill me-1"></i>${rem.priority.toUpperCase()}
              </span>
            </div>

            ${rem.description ? `
              <p class="text-muted mb-2" style="font-size: 0.88rem; line-height: 1.45;">
                ${rem.description}
              </p>
            ` : ''}

            <div class="d-flex flex-wrap align-items-center gap-3 text-subtle" style="font-size: 0.8rem;">
              <span><i class="bi bi-calendar3 me-1 text-primary"></i>${formattedDate} at ${formattedTime}</span>
              ${rem.category ? `<span>•</span><span><i class="bi bi-folder2 me-1"></i>${rem.category}</span>` : ''}
              ${rem.associatedTask ? `<span>•</span><span class="mono"><i class="bi bi-link-45deg me-1"></i>Task: ${rem.associatedTask}</span>` : ''}
              ${rem.repeat && rem.repeat !== 'none' ? `<span>•</span><span><i class="bi bi-arrow-repeat me-1"></i>Repeats ${rem.repeat}</span>` : ''}
            </div>
          </div>
        </div>

        <!-- Action Buttons -->
        <div class="d-flex align-items-center gap-2 align-self-end align-self-md-start">
          <button class="btn btn-sm btn-hub-secondary" onclick="openEditReminderModal('${rem.id}')" title="Edit reminder">
            <i class="bi bi-pencil-square"></i> Edit
          </button>
          <button class="btn btn-sm btn-hub-danger" onclick="deleteReminder('${rem.id}')" title="Delete reminder">
            <i class="bi bi-trash3"></i>
          </button>
        </div>
      </div>
    </div>
  `;
}

/* ==========================================================================
   CRUD HANDLERS
   ========================================================================== */
window.openCreateReminderModal = function() {
  editingReminderId = null;
  document.getElementById('reminder-modal-title').textContent = 'Create New Department Reminder';
  document.getElementById('reminder-form').reset();
  
  // Set default datetime to tomorrow 10:00 AM
  const defaultDate = new Date(Date.now() + 24 * 60 * 60 * 1000);
  defaultDate.setHours(10, 0, 0, 0);
  const tzOffset = defaultDate.getTimezoneOffset() * 60000;
  const localISOTime = (new Date(defaultDate.getTime() - tzOffset)).toISOString().slice(0, 16);
  document.getElementById('rem-due-datetime').value = localISOTime;

  const modalEl = document.getElementById('reminderModal');
  const modal = new bootstrap.Modal(modalEl);
  modal.show();
};

window.openEditReminderModal = async function(id) {
  const items = await TaskHubAPI.reminders.getAll('all');
  const rem = items.find(r => r.id === id);
  if (!rem) return;

  editingReminderId = id;
  document.getElementById('reminder-modal-title').textContent = 'Edit Reminder';
  document.getElementById('rem-title').value = rem.title;
  document.getElementById('rem-desc').value = rem.description || '';
  
  const dueDate = new Date(rem.dueDateTime);
  const tzOffset = dueDate.getTimezoneOffset() * 60000;
  document.getElementById('rem-due-datetime').value = (new Date(dueDate.getTime() - tzOffset)).toISOString().slice(0, 16);
  
  document.getElementById('rem-priority').value = rem.priority;
  document.getElementById('rem-category').value = rem.category || 'General';
  document.getElementById('rem-task-id').value = rem.associatedTask || '';
  document.getElementById('rem-repeat').value = rem.repeat || 'none';

  const modalEl = document.getElementById('reminderModal');
  const modal = new bootstrap.Modal(modalEl);
  modal.show();
};

async function handleSaveReminder() {
  const title = document.getElementById('rem-title').value.trim();
  const description = document.getElementById('rem-desc').value.trim();
  const rawDateTime = document.getElementById('rem-due-datetime').value;
  const priority = document.getElementById('rem-priority').value;
  const category = document.getElementById('rem-category').value;
  const associatedTask = document.getElementById('rem-task-id').value.trim() || null;
  const repeat = document.getElementById('rem-repeat').value;

  if (!title || !rawDateTime) {
    showToast('Please fill in both title and due date/time', 'warning');
    return;
  }

  // Convert to standard ISO string
  const dueDateTime = new Date(rawDateTime).toISOString();

  if (editingReminderId) {
    // Update
    await TaskHubAPI.reminders.update(editingReminderId, {
      title,
      description,
      dueDateTime,
      priority,
      category,
      associatedTask,
      repeat
    });
    showToast('Reminder updated successfully', 'success');
  } else {
    // Create
    await TaskHubAPI.reminders.create({
      title,
      description,
      dueDateTime,
      priority,
      category,
      associatedTask,
      repeat
    });
    showToast('New reminder created successfully', 'success');
  }

  // Hide modal
  const modalEl = document.getElementById('reminderModal');
  const modalInstance = bootstrap.Modal.getInstance(modalEl);
  if (modalInstance) modalInstance.hide();

  renderRemindersList();
}

window.toggleReminderStatus = async function(id) {
  const res = await TaskHubAPI.reminders.toggleStatus(id);
  if (res.success) {
    const isNowCompleted = res.item.status === 'completed';
    showToast(isNowCompleted ? 'Reminder marked as completed' : 'Reminder restored to active', 'info');
    renderRemindersList();
  }
};

window.deleteReminder = async function(id) {
  if (confirm('Are you sure you want to delete this reminder?')) {
    await TaskHubAPI.reminders.delete(id);
    showToast('Reminder deleted', 'danger');
    renderRemindersList();
  }
};
