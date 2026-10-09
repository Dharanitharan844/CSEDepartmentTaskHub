/**
 * CSE Department TaskHub - API Service Layer
 * Member 4: Notifications, Reminders & Reports
 * 
 * Architecture:
 * - Decoupled data adapter pattern.
 * - Set `USE_MOCK_DATA = false` to communicate directly with PHP/MySQL backend endpoints.
 * - Automatic graceful fallback to local mock store if offline or file:// protocol.
 */

const TaskHubConfig = {
  // Use real backend PHP/MySQL endpoints
  USE_MOCK_DATA: false,
  
  // Base path for real PHP endpoints
  API_BASE_URL: '/CSEDepartmentTaskHub/api',
  
  // Storage keys for standalone persistence
  STORAGE_KEYS: {
    NOTIFICATIONS: 'csetaskhub_mock_notifications_v1',
    REMINDERS: 'csetaskhub_mock_reminders_v1',
    REPORTS: 'csetaskhub_mock_reports_v1'
  }
};

/* ==========================================================================
   DEFAULT SEED DATA (Used when localStorage is empty)
   ========================================================================== */
const SEED_DATA = {
  notifications: [
    {
      id: 'notif-101',
      type: 'task_assigned',
      title: 'New Task Assigned: NAAC Criteria 3 File Verification',
      message: 'HOD assigned you to audit Criteria 3 (Research & Innovations) documentation by Friday 5:00 PM.',
      taskId: 'TASK-101',
      sender: 'Dr. K. Raman (HOD / CSE)',
      timestamp: new Date(Date.now() - 15 * 60 * 1000).toISOString(),
      isRead: false,
      priority: 'high',
      actionUrl: '../reports/index.php'
    },
    {
      id: 'notif-102',
      type: 'deadline_approaching',
      title: 'Deadline Approaching: Internal Assessment 2 Marks Entry',
      message: 'Marks submission for CS8491 Computer Architecture closes in 18 hours.',
      taskId: 'TASK-102',
      sender: 'Academic Exam Cell',
      timestamp: new Date(Date.now() - 2 * 60 * 60 * 1000).toISOString(),
      isRead: false,
      priority: 'high',
      actionUrl: '../reminders/index.php'
    },
    {
      id: 'notif-103',
      type: 'task_overdue',
      title: 'Task Overdue: Cloud Computing Lab Inventory Audit',
      message: 'System audit report for Lab 3 was due on Oct 7. Please upload verified checklist immediately.',
      taskId: 'TASK-103',
      sender: 'Lab Infrastructure Committee',
      timestamp: new Date(Date.now() - 24 * 60 * 60 * 1000).toISOString(),
      isRead: false,
      priority: 'high',
      actionUrl: '../notifications/index.php'
    },
    {
      id: 'notif-104',
      type: 'task_completed',
      title: 'Task Completed: Capstone Project Review Batch 10',
      message: 'Faculty submitted all documentation on time.',
      taskId: 'TASK-104',
      sender: 'Dr. P. Shalini',
      timestamp: new Date(Date.now() - 36 * 60 * 60 * 1000).toISOString(),
      isRead: true,
      priority: 'medium',
      actionUrl: '../reports/index.php'
    }
  ],

  reminders: [
    {
      id: 'rem-201',
      title: 'Submit Model Exam Question Papers (Set A & B)',
      description: 'Prepare bloom-taxonomy mapped question papers with answer schemes for CS8501.',
      dueDateTime: new Date(Date.now() + 4 * 60 * 60 * 1000).toISOString(),
      priority: 'high',
      category: 'Exam Cell',
      associatedTask: 'TASK-102',
      status: 'active',
      repeat: 'none',
      createdAt: new Date().toISOString()
    },
    {
      id: 'rem-202',
      title: 'Weekly CSE Department Faculty Meeting',
      description: 'Discuss NIRF submission metrics and NBA peer review readiness.',
      dueDateTime: new Date(Date.now() + 26 * 60 * 60 * 1000).toISOString(),
      priority: 'medium',
      category: 'Department Meeting',
      associatedTask: null,
      status: 'active',
      repeat: 'weekly',
      createdAt: new Date().toISOString()
    }
  ],

  reports: {
    summary: {
      total_assigned: 5,
      completed_on_time: 1,
      completed_late: 1,
      all_completed: 2,
      in_progress: 1,
      overdue: 1,
      pending: 1,
      completion_rate: 40.0,
      avg_turnaround: 3.2
    },
    monthlyTrends: {
      labels: ['May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct'],
      assigned: [18, 22, 28, 25, 31, 24],
      completed: [16, 20, 24, 23, 27, 21]
    },
    categoryBreakdown: {
      labels: ['Accreditation & NBA', 'Curriculum & Exam', 'Lab & Infra', 'Student Mentoring'],
      counts: [38, 34, 22, 20]
    },
    facultyPerformance: [
      {
        id: 'FAC-01',
        name: 'Dr. K. Raman',
        designation: 'Professor & HOD',
        specialization: 'Artificial Intelligence',
        assigned: 1,
        completed: 1,
        completed_late: 0,
        in_progress: 0,
        overdue: 0,
        pending: 0,
        completion_rate: 100.0,
        status: 'Outstanding'
      },
      {
        id: 'FAC-02',
        name: 'Dr. S. Anitha',
        designation: 'Associate Professor',
        specialization: 'Cloud Computing & Cyber',
        assigned: 2,
        completed: 0,
        completed_late: 1,
        in_progress: 1,
        overdue: 0,
        pending: 0,
        completion_rate: 50.0,
        status: 'Average'
      }
    ]
  }
};

/* ==========================================================================
   LOCAL STORAGE STORAGE HELPERS
   ========================================================================== */
class MockStorageService {
  static get(key, fallback) {
    try {
      const data = localStorage.getItem(key);
      return data ? JSON.parse(data) : fallback;
    } catch (e) {
      return fallback;
    }
  }

  static set(key, value) {
    try {
      localStorage.setItem(key, JSON.stringify(value));
    } catch (e) {}
  }

  static initialize() {
    if (!localStorage.getItem(TaskHubConfig.STORAGE_KEYS.NOTIFICATIONS)) {
      this.set(TaskHubConfig.STORAGE_KEYS.NOTIFICATIONS, SEED_DATA.notifications);
    }
    if (!localStorage.getItem(TaskHubConfig.STORAGE_KEYS.REMINDERS)) {
      this.set(TaskHubConfig.STORAGE_KEYS.REMINDERS, SEED_DATA.reminders);
    }
    if (!localStorage.getItem(TaskHubConfig.STORAGE_KEYS.REPORTS)) {
      this.set(TaskHubConfig.STORAGE_KEYS.REPORTS, SEED_DATA.reports);
    }
  }

  static reset() {
    this.set(TaskHubConfig.STORAGE_KEYS.NOTIFICATIONS, SEED_DATA.notifications);
    this.set(TaskHubConfig.STORAGE_KEYS.REMINDERS, SEED_DATA.reminders);
    this.set(TaskHubConfig.STORAGE_KEYS.REPORTS, SEED_DATA.reports);
  }
}

MockStorageService.initialize();

/* ==========================================================================
   PUBLIC TASKHUB API SERVICE
   ========================================================================== */
const TaskHubAPI = {
  config: TaskHubConfig,

  resetMockData() {
    MockStorageService.reset();
  },

  /* ------------------------------------------------------------------------
     0. AUTHENTICATION & ROLE PROFILE API (Member 1 Integration)
     ------------------------------------------------------------------------ */
  auth: {
    async getCurrentUser() {
      if (!TaskHubConfig.USE_MOCK_DATA) {
        try {
          const res = await fetch(`${TaskHubConfig.API_BASE_URL}/auth.php`);
          const json = await res.json();
          return json.currentUser;
        } catch (e) {
          console.warn('Auth fetch fallback:', e);
        }
      }
      return { id: 'FAC-02', role: 'faculty', name: 'Dr. S. Anitha', designation: 'Associate Professor' };
    },

    async getAvailableProfiles() {
      if (!TaskHubConfig.USE_MOCK_DATA) {
        try {
          const res = await fetch(`${TaskHubConfig.API_BASE_URL}/auth.php`);
          const json = await res.json();
          return json.availableProfiles || [];
        } catch (e) {}
      }
      return [
        { id: 'FAC-01', name: 'Dr. K. Raman', role: 'hod', designation: 'Professor & HOD' },
        { id: 'FAC-02', name: 'Dr. S. Anitha', role: 'faculty', designation: 'Associate Professor' },
        { id: 'FAC-03', name: 'Prof. M. Vignesh', role: 'faculty', designation: 'Assistant Professor' }
      ];
    },

    async switchProfile(userId) {
      if (!TaskHubConfig.USE_MOCK_DATA) {
        const res = await fetch(`${TaskHubConfig.API_BASE_URL}/auth.php`, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ action: 'switch_profile', user_id: userId })
        });
        return await res.json();
      }
      return { success: true };
    },

    async updateContact(email, phone) {
      const res = await fetch(`${TaskHubConfig.API_BASE_URL}/auth.php`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'update_contact', email, phone })
      });
      return await res.json();
    },

    async sendPhoneOTP() {
      const res = await fetch(`${TaskHubConfig.API_BASE_URL}/auth.php`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'send_phone_otp' })
      });
      return await res.json();
    },

    async verifyPhoneOTP(otp) {
      const res = await fetch(`${TaskHubConfig.API_BASE_URL}/auth.php`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'verify_phone_otp', otp })
      });
      return await res.json();
    },

    async verifyEmail() {
      const res = await fetch(`${TaskHubConfig.API_BASE_URL}/auth.php`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'verify_email' })
      });
      return await res.json();
    }
  },

  /* ------------------------------------------------------------------------
     1. NOTIFICATIONS API
     ------------------------------------------------------------------------ */
  notifications: {
    async getDeliveries() {
      if (!TaskHubConfig.USE_MOCK_DATA) {
        try {
          const res = await fetch(`${TaskHubConfig.API_BASE_URL}/auth.php?action=deliveries`);
          const json = await res.json();
          return json.deliveries || [];
        } catch (e) {}
      }
      return [];
    },
    async getAll(filter = 'all') {
      if (!TaskHubConfig.USE_MOCK_DATA) {
        try {
          const res = await fetch(`${TaskHubConfig.API_BASE_URL}/notifications.php?filter=${encodeURIComponent(filter)}`);
          const data = await res.json();
          if (Array.isArray(data)) return data;
        } catch (e) {
          console.warn('Real notifications fetch failed, falling back to mock:', e);
        }
      }

      let list = MockStorageService.get(TaskHubConfig.STORAGE_KEYS.NOTIFICATIONS, SEED_DATA.notifications);
      if (filter === 'unread') {
        list = list.filter(n => !n.isRead);
      } else if (filter !== 'all') {
        list = list.filter(n => n.type === filter);
      }
      return list.sort((a, b) => new Date(b.timestamp) - new Date(a.timestamp));
    },

    async getUnreadCount() {
      if (!TaskHubConfig.USE_MOCK_DATA) {
        try {
          const res = await fetch(`${TaskHubConfig.API_BASE_URL}/notifications.php?action=unread_count`);
          const json = await res.json();
          if (typeof json.count === 'number') return json.count;
        } catch (e) {}
      }

      const list = MockStorageService.get(TaskHubConfig.STORAGE_KEYS.NOTIFICATIONS, SEED_DATA.notifications);
      return list.filter(n => !n.isRead).length;
    },

    async markAsRead(id) {
      if (!TaskHubConfig.USE_MOCK_DATA) {
        try {
          const res = await fetch(`${TaskHubConfig.API_BASE_URL}/notifications.php`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'mark_read', id })
          });
          return await res.json();
        } catch (e) {}
      }

      const list = MockStorageService.get(TaskHubConfig.STORAGE_KEYS.NOTIFICATIONS, SEED_DATA.notifications);
      const target = list.find(n => n.id === id);
      if (target) {
        target.isRead = true;
        MockStorageService.set(TaskHubConfig.STORAGE_KEYS.NOTIFICATIONS, list);
        return { success: true, item: target };
      }
      return { success: false, error: 'Notification not found' };
    },

    async markAllAsRead() {
      if (!TaskHubConfig.USE_MOCK_DATA) {
        try {
          const res = await fetch(`${TaskHubConfig.API_BASE_URL}/notifications.php`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'mark_all_read' })
          });
          return await res.json();
        } catch (e) {}
      }

      const list = MockStorageService.get(TaskHubConfig.STORAGE_KEYS.NOTIFICATIONS, SEED_DATA.notifications);
      list.forEach(n => { n.isRead = true; });
      MockStorageService.set(TaskHubConfig.STORAGE_KEYS.NOTIFICATIONS, list);
      return { success: true, updatedCount: list.length };
    },

    async create(notification) {
      if (!TaskHubConfig.USE_MOCK_DATA) {
        try {
          const res = await fetch(`${TaskHubConfig.API_BASE_URL}/notifications.php`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'create', data: notification })
          });
          return await res.json();
        } catch (e) {}
      }

      const list = MockStorageService.get(TaskHubConfig.STORAGE_KEYS.NOTIFICATIONS, SEED_DATA.notifications);
      const newNotif = {
        id: 'notif-' + Date.now(),
        type: notification.type || 'task_assigned',
        title: notification.title,
        message: notification.message || '',
        taskId: notification.taskId || 'TASK-' + Math.floor(100 + Math.random() * 900),
        sender: notification.sender || 'Department Admin',
        timestamp: new Date().toISOString(),
        isRead: false,
        priority: notification.priority || 'medium',
        actionUrl: notification.actionUrl || '../notifications/index.php'
      };
      list.unshift(newNotif);
      MockStorageService.set(TaskHubConfig.STORAGE_KEYS.NOTIFICATIONS, list);
      return { success: true, item: newNotif };
    }
  },

  /* ------------------------------------------------------------------------
     2. TASKS & WORKFLOW API (Member 2 & 3 Integration)
     ------------------------------------------------------------------------ */
  tasks: {
    async getAll(filters = {}) {
      if (!TaskHubConfig.USE_MOCK_DATA) {
        const params = new URLSearchParams(filters).toString();
        const res = await fetch(`${TaskHubConfig.API_BASE_URL}/tasks.php?action=list&${params}`);
        const data = await res.json();
        if (data.tasks) return data.tasks;
      }
      return [];
    },

    async getById(taskId) {
      const res = await fetch(`${TaskHubConfig.API_BASE_URL}/tasks.php?action=get&id=${encodeURIComponent(taskId)}`);
      return await res.json();
    },

    async assign(data) {
      const res = await fetch(`${TaskHubConfig.API_BASE_URL}/tasks.php`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'assign', data })
      });
      return await res.json();
    },

    async start(taskId) {
      const res = await fetch(`${TaskHubConfig.API_BASE_URL}/tasks.php`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'start', task_id: taskId })
      });
      return await res.json();
    },

    async submit(taskId, submissionData = {}) {
      const res = await fetch(`${TaskHubConfig.API_BASE_URL}/tasks.php`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'submit', task_id: taskId, ...submissionData })
      });
      return await res.json();
    },

    async updateDeadline(taskId, deadline) {
      const res = await fetch(`${TaskHubConfig.API_BASE_URL}/tasks.php`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'update_deadline', task_id: taskId, deadline })
      });
      return await res.json();
    }
  },

  /* ------------------------------------------------------------------------
     3. REMINDERS API
     ------------------------------------------------------------------------ */
  reminders: {
    async getAll(filter = 'all') {
      if (!TaskHubConfig.USE_MOCK_DATA) {
        try {
          const res = await fetch(`${TaskHubConfig.API_BASE_URL}/reminders.php?filter=${encodeURIComponent(filter)}`);
          const data = await res.json();
          if (Array.isArray(data)) {
            return data.map(r => ({
              id: r.id,
              title: r.title,
              description: r.description,
              dueDateTime: r.due_datetime || r.dueDateTime,
              priority: r.priority,
              category: r.category,
              associatedTask: r.associated_task || r.associatedTask,
              status: r.status,
              repeat: r.repeat_cycle || r.repeat
            }));
          }
        } catch (e) {}
      }

      const list = MockStorageService.get(TaskHubConfig.STORAGE_KEYS.REMINDERS, SEED_DATA.reminders);
      const now = new Date();

      return list.filter(rem => {
        if (filter === 'all') return true;
        if (filter === 'completed') return rem.status === 'completed';
        if (filter === 'active') return rem.status === 'active';
        if (filter === 'high_priority') return rem.priority === 'high' && rem.status === 'active';
        const dueDate = new Date(rem.dueDateTime);
        if (filter === 'due_today') return rem.status === 'active' && dueDate.toDateString() === now.toDateString();
        if (filter === 'overdue') return rem.status === 'active' && dueDate < now;
        if (filter === 'upcoming') return rem.status === 'active' && dueDate >= now;
        return true;
      }).sort((a, b) => new Date(a.dueDateTime) - new Date(b.dueDateTime));
    },

    async create(reminder) {
      if (!TaskHubConfig.USE_MOCK_DATA) {
        try {
          const res = await fetch(`${TaskHubConfig.API_BASE_URL}/reminders.php`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'create', data: reminder })
          });
          return await res.json();
        } catch (e) {}
      }

      const list = MockStorageService.get(TaskHubConfig.STORAGE_KEYS.REMINDERS, SEED_DATA.reminders);
      const newRem = {
        id: 'rem-' + Date.now(),
        title: reminder.title,
        description: reminder.description || '',
        dueDateTime: reminder.dueDateTime,
        priority: reminder.priority || 'medium',
        category: reminder.category || 'General',
        associatedTask: reminder.associatedTask || null,
        status: 'active',
        repeat: reminder.repeat || 'none',
        createdAt: new Date().toISOString()
      };
      list.push(newRem);
      MockStorageService.set(TaskHubConfig.STORAGE_KEYS.REMINDERS, list);
      return { success: true, item: newRem };
    },

    async update(id, updatedFields) {
      if (!TaskHubConfig.USE_MOCK_DATA) {
        try {
          const res = await fetch(`${TaskHubConfig.API_BASE_URL}/reminders.php`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'update', id, data: updatedFields })
          });
          return await res.json();
        } catch (e) {}
      }

      const list = MockStorageService.get(TaskHubConfig.STORAGE_KEYS.REMINDERS, SEED_DATA.reminders);
      const index = list.findIndex(r => r.id === id);
      if (index !== -1) {
        list[index] = { ...list[index], ...updatedFields };
        MockStorageService.set(TaskHubConfig.STORAGE_KEYS.REMINDERS, list);
        return { success: true, item: list[index] };
      }
      return { success: false, error: 'Reminder not found' };
    },

    async toggleStatus(id) {
      if (!TaskHubConfig.USE_MOCK_DATA) {
        try {
          const res = await fetch(`${TaskHubConfig.API_BASE_URL}/reminders.php`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'toggle', id })
          });
          return await res.json();
        } catch (e) {}
      }

      const list = MockStorageService.get(TaskHubConfig.STORAGE_KEYS.REMINDERS, SEED_DATA.reminders);
      const item = list.find(r => r.id === id);
      if (item) {
        item.status = item.status === 'completed' ? 'active' : 'completed';
        MockStorageService.set(TaskHubConfig.STORAGE_KEYS.REMINDERS, list);
        return { success: true, item };
      }
      return { success: false, error: 'Reminder not found' };
    },

    async delete(id) {
      if (!TaskHubConfig.USE_MOCK_DATA) {
        try {
          const res = await fetch(`${TaskHubConfig.API_BASE_URL}/reminders.php`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'delete', id })
          });
          return await res.json();
        } catch (e) {}
      }

      let list = MockStorageService.get(TaskHubConfig.STORAGE_KEYS.REMINDERS, SEED_DATA.reminders);
      list = list.filter(r => r.id !== id);
      MockStorageService.set(TaskHubConfig.STORAGE_KEYS.REMINDERS, list);
      return { success: true };
    }
  },

  /* ------------------------------------------------------------------------
     4. REPORTS & ANALYTICS API
     ------------------------------------------------------------------------ */
  reports: {
    async getSummary(filters = {}) {
      if (!TaskHubConfig.USE_MOCK_DATA) {
        try {
          const params = new URLSearchParams(filters).toString();
          const res = await fetch(`${TaskHubConfig.API_BASE_URL}/reports.php?action=summary&${params}`);
          const json = await res.json();
          if (json.summary) {
            return {
              totalTasks: json.summary.total_assigned,
              completedTasks: json.summary.completed_on_time,
              completedLateTasks: json.summary.completed_late,
              allCompletedTasks: json.summary.all_completed,
              inProgressTasks: json.summary.in_progress,
              overdueTasks: json.summary.overdue,
              pendingTasks: json.summary.pending,
              completionRate: json.summary.completion_rate,
              avgTurnaroundDays: json.summary.avg_turnaround
            };
          }
        } catch (e) {}
      }

      const s = SEED_DATA.reports.summary;
      return {
        totalTasks: s.total_assigned,
        completedTasks: s.completed_on_time,
        completedLateTasks: s.completed_late,
        allCompletedTasks: s.all_completed,
        inProgressTasks: s.in_progress,
        overdueTasks: s.overdue,
        pendingTasks: s.pending,
        completionRate: s.completion_rate,
        avgTurnaroundDays: s.avg_turnaround
      };
    },

    async getChartData() {
      if (!TaskHubConfig.USE_MOCK_DATA) {
        try {
          const res = await fetch(`${TaskHubConfig.API_BASE_URL}/reports.php?action=charts`);
          const json = await res.json();
          if (json.trends && json.categories) {
            return {
              trends: json.trends,
              categories: json.categories
            };
          }
        } catch (e) {}
      }

      return {
        trends: SEED_DATA.reports.monthlyTrends,
        categories: SEED_DATA.reports.categoryBreakdown
      };
    },

    async getFacultyPerformance(filters = {}) {
      if (!TaskHubConfig.USE_MOCK_DATA) {
        try {
          const params = new URLSearchParams(filters).toString();
          const res = await fetch(`${TaskHubConfig.API_BASE_URL}/reports.php?action=faculty&${params}`);
          const json = await res.json();
          if (Array.isArray(json.faculty)) {
            return json.faculty.map(f => ({
              id: f.id,
              name: f.name,
              designation: f.designation,
              specialization: f.specialization,
              assigned: f.assigned,
              completed: f.completed,
              completedLate: f.completed_late,
              inProgress: f.in_progress,
              overdue: f.overdue,
              pending: f.pending,
              completionRate: f.completion_rate,
              status: f.status
            }));
          }
        } catch (e) {}
      }

      let data = [...SEED_DATA.reports.facultyPerformance];
      if (filters.search) {
        const q = filters.search.toLowerCase();
        data = data.filter(f => f.name.toLowerCase().includes(q) || f.specialization.toLowerCase().includes(q));
      }
      if (filters.status && filters.status !== 'all') {
        data = data.filter(f => f.status === filters.status);
      }
      return data;
    }
  }
};

window.TaskHubAPI = TaskHubAPI;
