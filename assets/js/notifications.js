/**
 * CSE Department TaskHub - Notifications Logic
 * Member 4: Notifications, Reminders & Reports
 * 
 * Features:
 * - Bell unread counter & animated badge
 * - Header quick-view dropdown with mark-as-read
 * - Full notification center list with filters (assigned, deadline, overdue, reviewed)
 * - Notification simulator to test all 4 notification events dynamically
 * - Toast banner notifications
 */

document.addEventListener('DOMContentLoaded', () => {
  initNotificationBell();
  
  // If we are on the full notifications page, initialize the full view
  if (document.getElementById('notifications-full-container')) {
    initNotificationsPage();
  }
});

/* ==========================================================================
   GLOBAL NOTIFICATION BELL & DROPDOWN (Works on all pages)
   ========================================================================== */
function initNotificationBell() {
  const bellBtn = document.getElementById('notif-bell-btn');
  const dropdown = document.getElementById('notif-dropdown');
  const badge = document.getElementById('notif-unread-badge');
  const markAllBtn = document.getElementById('btn-dropdown-mark-all');

  if (!bellBtn || !dropdown) return;

  // Toggle dropdown
  bellBtn.addEventListener('click', (e) => {
    e.stopPropagation();
    const isShowing = dropdown.classList.contains('show');
    if (!isShowing) {
      loadDropdownNotifications();
      dropdown.classList.add('show');
    } else {
      dropdown.classList.remove('show');
    }
  });

  // Close dropdown when clicking outside
  document.addEventListener('click', (e) => {
    if (!dropdown.contains(e.target) && !bellBtn.contains(e.target)) {
      dropdown.classList.remove('show');
    }
  });

  // Mark all as read from dropdown
  if (markAllBtn) {
    markAllBtn.addEventListener('click', async (e) => {
      e.stopPropagation();
      await TaskHubAPI.notifications.markAllAsRead();
      await updateNotificationBadge();
      loadDropdownNotifications();
      showToast('All notifications marked as read', 'info');
      // If full page is present, refresh it as well
      if (document.getElementById('notifications-full-container')) {
        renderFullNotificationsList();
      }
    });
  }

  // Initial badge refresh
  updateNotificationBadge();
}

async function updateNotificationBadge() {
  const badge = document.getElementById('notif-unread-badge');
  if (!badge) return;
  const count = await TaskHubAPI.notifications.getUnreadCount();
  if (count > 0) {
    badge.textContent = count > 99 ? '99+' : count;
    badge.classList.remove('hidden');
  } else {
    badge.classList.add('hidden');
  }
}

async function loadDropdownNotifications() {
  const container = document.getElementById('notif-dropdown-list');
  if (!container) return;

  container.innerHTML = `<div class="p-4 text-center text-muted" style="font-size: 0.85rem;">Loading notifications...</div>`;
  const items = await TaskHubAPI.notifications.getAll('all');

  if (!items || items.length === 0) {
    container.innerHTML = `
      <div class="p-4 text-center text-muted" style="font-size: 0.85rem;">
        <i class="bi bi-bell-slash mb-2" style="font-size: 1.5rem; display: block;"></i>
        No notifications right now
      </div>`;
    return;
  }

  // Render top 5
  const topItems = items.slice(0, 5);
  container.innerHTML = topItems.map(item => createNotificationItemHtml(item, true)).join('');

  // Add click listeners to mark as read
  container.querySelectorAll('.notif-item').forEach(el => {
    el.addEventListener('click', async () => {
      const id = el.dataset.id;
      await TaskHubAPI.notifications.markAsRead(id);
      await updateNotificationBadge();
      el.classList.remove('unread');
      const actionUrl = el.dataset.url;
      if (actionUrl) {
        window.location.href = actionUrl;
      }
    });
  });
}

function getNotificationTypeConfig(type) {
  switch (type) {
    case 'task_assigned':
      return {
        badgeClass: 'badge-assigned',
        icon: 'bi-file-earmark-plus-fill',
        iconBg: 'rgba(99, 102, 241, 0.15)',
        iconColor: '#818cf8',
        label: 'Task Assigned'
      };
    case 'deadline_approaching':
      return {
        badgeClass: 'badge-approaching',
        icon: 'bi-alarm-fill',
        iconBg: 'rgba(245, 158, 11, 0.15)',
        iconColor: '#fbbf24',
        label: 'Deadline Alert'
      };
    case 'task_overdue':
      return {
        badgeClass: 'badge-overdue',
        icon: 'bi-exclamation-triangle-fill',
        iconBg: 'rgba(239, 68, 68, 0.15)',
        iconColor: '#f87171',
        label: 'Overdue'
      };
    case 'submission_reviewed':
      return {
        badgeClass: 'badge-reviewed',
        icon: 'bi-check-circle-fill',
        iconBg: 'rgba(16, 185, 129, 0.15)',
        iconColor: '#34d399',
        label: 'Reviewed'
      };
    default:
      return {
        badgeClass: 'badge-info',
        icon: 'bi-info-circle-fill',
        iconBg: 'rgba(14, 165, 233, 0.15)',
        iconColor: '#38bdf8',
        label: 'Notice'
      };
  }
}

function formatRelativeTime(isoString) {
  const date = new Date(isoString);
  const diffSec = Math.floor((Date.now() - date.getTime()) / 1000);
  
  if (diffSec < 60) return 'Just now';
  if (diffSec < 3600) return `${Math.floor(diffSec / 60)}m ago`;
  if (diffSec < 86400) return `${Math.floor(diffSec / 3600)}h ago`;
  if (diffSec < 604800) return `${Math.floor(diffSec / 86400)}d ago`;
  return date.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
}

function createNotificationItemHtml(item, isDropdown = false) {
  const cfg = getNotificationTypeConfig(item.type);
  const timeStr = formatRelativeTime(item.timestamp);
  const unreadClass = !item.isRead ? 'unread' : '';

  return `
    <div class="notif-item ${unreadClass}" data-id="${item.id}" data-url="${item.actionUrl || ''}">
      <div class="notif-icon-circle" style="background: ${cfg.iconBg}; color: ${cfg.iconColor}">
        <i class="bi ${cfg.icon}"></i>
      </div>
      <div class="notif-content">
        <div class="notif-title">
          <span>${item.title}</span>
          <span class="badge-status ${cfg.badgeClass}">${cfg.label}</span>
        </div>
        <div class="notif-desc">${item.message}</div>
        <div class="notif-meta">
          <span><i class="bi bi-clock me-1"></i>${timeStr}</span>
          <span>•</span>
          <span><i class="bi bi-person me-1"></i>${item.sender}</span>
          ${item.taskId ? `<span>•</span><span class="mono">${item.taskId}</span>` : ''}
          ${!item.isRead ? '<span class="ms-auto text-primary" style="font-weight: 600;">• Unread</span>' : ''}
        </div>
      </div>
    </div>
  `;
}

/* ==========================================================================
   FULL NOTIFICATIONS CENTER PAGE
   ========================================================================== */
let currentNotificationFilter = 'all';
let currentSearchQuery = '';

function initNotificationsPage() {
  // Filter tabs
  const filterBtns = document.querySelectorAll('[data-notif-filter]');
  filterBtns.forEach(btn => {
    btn.addEventListener('click', () => {
      filterBtns.forEach(b => b.classList.remove('active'));
      btn.classList.add('active');
      currentNotificationFilter = btn.dataset.notifFilter;
      renderFullNotificationsList();
    });
  });

  // Search input
  const searchInput = document.getElementById('notif-search-input');
  if (searchInput) {
    searchInput.addEventListener('input', (e) => {
      currentSearchQuery = e.target.value.toLowerCase().trim();
      renderFullNotificationsList();
    });
  }

  // Mark all as read button on page
  const pageMarkAllBtn = document.getElementById('btn-page-mark-all');
  if (pageMarkAllBtn) {
    pageMarkAllBtn.addEventListener('click', async () => {
      await TaskHubAPI.notifications.markAllAsRead();
      await updateNotificationBadge();
      renderFullNotificationsList();
      showToast('All notifications marked as read', 'success');
    });
  }

  // Simulation Form Modal
  const simForm = document.getElementById('simulate-notif-form');
  if (simForm) {
    simForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      const type = document.getElementById('sim-notif-type').value;
      const title = document.getElementById('sim-notif-title').value;
      const message = document.getElementById('sim-notif-message').value;
      const sender = document.getElementById('sim-notif-sender').value;
      const priority = document.getElementById('sim-notif-priority').value;

      await TaskHubAPI.notifications.create({
        type,
        title,
        message,
        sender,
        priority
      });

      // Close modal (bootstrap modal instance)
      const modalEl = document.getElementById('simulateNotifModal');
      if (modalEl && window.bootstrap) {
        const modalInstance = bootstrap.Modal.getInstance(modalEl);
        if (modalInstance) modalInstance.hide();
      }

      await updateNotificationBadge();
      renderFullNotificationsList();
      showToast(`New alert triggered: ${title}`, 'success');
      simForm.reset();
    });
  }

  // Preset triggers in modal
  setupSimulatorPresets();

  // Initial render
  renderFullNotificationsList();
}

function setupSimulatorPresets() {
  const presets = {
    task_assigned: {
      type: 'task_assigned',
      title: 'Faculty Coordinator Assigned: Smart India Hackathon 2026',
      message: 'You have been assigned to mentor student internal selections.',
      sender: 'Dean (Student Affairs)'
    },
    deadline_approaching: {
      type: 'deadline_approaching',
      title: 'Approaching Deadline: End-Semester Question Bank Submission',
      message: 'Only 12 hours remaining to submit 2 sets of moderated question banks.',
      sender: 'Office of the Controller of Examinations'
    },
    task_overdue: {
      type: 'task_overdue',
      title: 'Overdue Alert: NBA Tier-1 Faculty Appraisal Form',
      message: 'Appraisal dossier submission is overdue by 3 days. Please complete submission.',
      sender: 'HOD CSE'
    },
    submission_reviewed: {
      type: 'submission_reviewed',
      title: 'Submission Approved: CSE Dept IoT Lab Purchase Requisition',
      message: 'The purchase order for 20 Raspberry Pi kits has been signed and approved.',
      sender: 'Principal / Management Finance Cell'
    }
  };

  const presetSelect = document.getElementById('sim-preset-select');
  if (!presetSelect) return;

  presetSelect.addEventListener('change', (e) => {
    const selected = presets[e.target.value];
    if (selected) {
      document.getElementById('sim-notif-type').value = selected.type;
      document.getElementById('sim-notif-title').value = selected.title;
      document.getElementById('sim-notif-message').value = selected.message;
      document.getElementById('sim-notif-sender').value = selected.sender;
    }
  });
}

async function renderFullNotificationsList() {
  const container = document.getElementById('notifications-full-container');
  const countEl = document.getElementById('notif-filtered-count');
  if (!container) return;

  container.innerHTML = `<div class="p-5 text-center text-muted">Loading notifications...</div>`;

  let items = await TaskHubAPI.notifications.getAll(currentNotificationFilter);

  // Apply search query
  if (currentSearchQuery) {
    items = items.filter(n => 
      n.title.toLowerCase().includes(currentSearchQuery) || 
      n.message.toLowerCase().includes(currentSearchQuery) ||
      n.sender.toLowerCase().includes(currentSearchQuery) ||
      (n.taskId && n.taskId.toLowerCase().includes(currentSearchQuery))
    );
  }

  if (countEl) {
    countEl.textContent = `${items.length} notification${items.length === 1 ? '' : 's'}`;
  }

  if (items.length === 0) {
    container.innerHTML = `
      <div class="glass-panel p-5 text-center">
        <i class="bi bi-inbox text-muted" style="font-size: 2.5rem; display: block; margin-bottom: 0.75rem;"></i>
        <h5 class="text-white">No notifications found</h5>
        <p class="text-muted mb-0" style="font-size: 0.9rem;">
          There are no notifications matching your current filter criteria.
        </p>
      </div>`;
    return;
  }

  container.innerHTML = items.map(item => `
    <div class="glass-panel mb-3 p-3 d-flex flex-column flex-md-row align-items-start align-items-md-center justify-content-between gap-3 ${!item.isRead ? 'border-primary' : ''}" style="${!item.isRead ? 'background: rgba(99, 102, 241, 0.05);' : ''}">
      <div class="d-flex align-items-start gap-3 flex-grow-1">
        <div class="notif-icon-circle" style="background: ${getNotificationTypeConfig(item.type).iconBg}; color: ${getNotificationTypeConfig(item.type).iconColor}; width: 44px; height: 44px; font-size: 1.1rem;">
          <i class="bi ${getNotificationTypeConfig(item.type).icon}"></i>
        </div>
        <div>
          <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
            <h6 class="mb-0 text-white" style="font-size: 1rem;">${item.title}</h6>
            <span class="badge-status ${getNotificationTypeConfig(item.type).badgeClass}">${getNotificationTypeConfig(item.type).label}</span>
            ${!item.isRead ? '<span class="badge bg-primary" style="font-size: 0.68rem;">NEW</span>' : ''}
          </div>
          <p class="text-muted mb-2" style="font-size: 0.88rem;">${item.message}</p>
          <div class="d-flex flex-wrap align-items-center gap-3 text-subtle" style="font-size: 0.78rem;">
            <span><i class="bi bi-clock me-1"></i>${new Date(item.timestamp).toLocaleString()} (${formatRelativeTime(item.timestamp)})</span>
            <span><i class="bi bi-person me-1"></i>From: ${item.sender}</span>
            ${item.taskId ? `<span><i class="bi bi-tag me-1"></i>${item.taskId}</span>` : ''}
          </div>
        </div>
      </div>
      <div class="d-flex align-items-center gap-2 align-self-end align-self-md-center">
        ${!item.isRead ? `
          <button class="btn btn-sm btn-hub-secondary" onclick="markSingleAsRead('${item.id}')" title="Mark as Read">
            <i class="bi bi-check2"></i> Mark Read
          </button>
        ` : `
          <span class="text-muted me-2" style="font-size: 0.8rem;"><i class="bi bi-check2-all text-success me-1"></i>Read</span>
        `}
        <a href="${item.actionUrl || '#'}" class="btn btn-sm btn-hub-primary">
          View Details <i class="bi bi-arrow-right ms-1"></i>
        </a>
      </div>
    </div>
  `).join('');
}

window.markSingleAsRead = async function(id) {
  await TaskHubAPI.notifications.markAsRead(id);
  await updateNotificationBadge();
  renderFullNotificationsList();
  showToast('Notification marked as read', 'info');
};

/* ==========================================================================
   GLOBAL TOAST UTILITY
   ========================================================================== */
function showToast(message, type = 'info') {
  let toastContainer = document.getElementById('toast-container');
  if (!toastContainer) {
    toastContainer = document.createElement('div');
    toastContainer.id = 'toast-container';
    document.body.appendChild(toastContainer);
  }

  const toast = document.createElement('div');
  toast.className = 'hub-toast';

  const iconClass = type === 'success' ? 'bi-check-circle text-success' :
                    type === 'danger' ? 'bi-exclamation-octagon text-danger' :
                    type === 'warning' ? 'bi-exclamation-triangle text-warning' : 'bi-info-circle text-info';

  toast.innerHTML = `
    <i class="bi ${iconClass} fs-5"></i>
    <div style="flex-grow: 1;">
      <div style="font-size: 0.85rem; font-weight: 500;">${message}</div>
    </div>
  `;

  toastContainer.appendChild(toast);

  setTimeout(() => {
    toast.style.opacity = '0';
    toast.style.transform = 'translateX(40px)';
    toast.style.transition = 'all 0.3s ease';
    setTimeout(() => toast.remove(), 300);
  }, 4000);
}

window.showToast = showToast;
