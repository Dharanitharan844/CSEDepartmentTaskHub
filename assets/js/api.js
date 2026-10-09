/**
 * CSE Department TaskHub - API Service Layer
 * Member 4: Notifications, Reminders & Reports
 * 
 * Architecture:
 * - Decoupled data adapter pattern.
 * - Toggle `USE_MOCK_DATA = false` to redirect calls to production PHP/MySQL endpoints.
 * - In mock mode, state is synced to localStorage for persistent standalone testing.
 */

const TaskHubConfig = {
  // Toggle between local mock store and PHP backend
  USE_MOCK_DATA: true,
  
  // Base path for real PHP endpoints when backend is integrated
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
      taskId: 'TASK-842',
      sender: 'Dr. K. Raman (HOD / CSE)',
      timestamp: new Date(Date.now() - 15 * 60 * 1000).toISOString(), // 15 mins ago
      isRead: false,
      priority: 'high',
      actionUrl: '../reports/index.php'
    },
    {
      id: 'notif-102',
      type: 'deadline_approaching',
      title: 'Deadline Approaching: Internal Assessment 2 Marks Entry',
      message: 'Marks submission for CS8491 Computer Architecture closes in 18 hours.',
      taskId: 'TASK-819',
      sender: 'Academic Exam Cell',
      timestamp: new Date(Date.now() - 2 * 60 * 60 * 1000).toISOString(), // 2 hrs ago
      isRead: false,
      priority: 'high',
      actionUrl: '../reminders/index.php'
    },
    {
      id: 'notif-103',
      type: 'task_overdue',
      title: 'Task Overdue: Cloud Computing Lab Inventory Audit',
      message: 'System audit report for Lab 3 was due on Oct 7. Please upload the verified equipment checklist immediately.',
      taskId: 'TASK-795',
      sender: 'Lab Infrastructure Committee',
      timestamp: new Date(Date.now() - 24 * 60 * 60 * 1000).toISOString(), // 1 day ago
      isRead: false,
      priority: 'high',
      actionUrl: '../notifications/index.php'
    },
    {
      id: 'notif-104',
      type: 'submission_reviewed',
      title: 'Submission Approved: Anna University Affiliation Annexure IV',
      message: 'Your submitted faculty research publication summary has been reviewed and approved by Academic Council.',
      taskId: 'TASK-760',
      sender: 'Dean Academic Affairs',
      timestamp: new Date(Date.now() - 36 * 60 * 60 * 1000).toISOString(), // 1.5 days ago
      isRead: true,
      priority: 'medium',
      actionUrl: '../reports/index.php'
    },
    {
      id: 'notif-105',
      type: 'task_assigned',
      title: 'Task Assigned: Final Year Capstone Project Review 1',
      message: 'You have been designated as Panel Reviewer for Batch 12 (AI/ML projects).',
      taskId: 'TASK-847',
      sender: 'Project Coordinator',
      timestamp: new Date(Date.now() - 3 * 24 * 60 * 60 * 1000).toISOString(), // 3 days ago
      isRead: true,
      priority: 'medium',
      actionUrl: '../notifications/index.php'
    }
  ],

  reminders: [
    {
      id: 'rem-201',
      title: 'Submit Model Exam Question Papers (Set A & B)',
      description: 'Prepare bloom-taxonomy mapped question papers with answer schemes for CS8501.',
      dueDateTime: new Date(Date.now() + 4 * 60 * 60 * 1000).toISOString(), // 4 hrs from now
      priority: 'high',
      category: 'Exam Cell',
      associatedTask: 'TASK-881',
      status: 'active', // active, completed, dismissed
      repeat: 'none',
      createdAt: new Date().toISOString()
    },
    {
      id: 'rem-202',
      title: 'Weekly CSE Department Faculty Meeting',
      description: 'Discuss NIRF submission metrics and NBA peer review readiness in Department Seminar Hall.',
      dueDateTime: new Date(Date.now() + 26 * 60 * 60 * 1000).toISOString(), // tomorrow
      priority: 'medium',
      category: 'Department Meeting',
      associatedTask: null,
      status: 'active',
      repeat: 'weekly',
      createdAt: new Date().toISOString()
    },
    {
      id: 'rem-203',
      title: 'Verify Student Attendance Shortage List',
      description: 'Compile detention warning list for students having attendance under 75% before Friday.',
      dueDateTime: new Date(Date.now() - 5 * 60 * 60 * 1000).toISOString(), // Overdue by 5 hrs
      priority: 'high',
      category: 'Mentorship',
      associatedTask: 'TASK-790',
      status: 'active',
      repeat: 'none',
      createdAt: new Date(Date.now() - 2 * 24 * 60 * 60 * 1000).toISOString()
    },
    {
      id: 'rem-204',
      title: 'Submit Lab Consumables Quotations for Semester Even',
      description: 'Hardware requirements and networking components requisition to Purchase Cell.',
      dueDateTime: new Date(Date.now() + 5 * 24 * 60 * 60 * 1000).toISOString(),
      priority: 'low',
      category: 'Lab Purchase',
      associatedTask: 'TASK-802',
      status: 'active',
      repeat: 'none',
      createdAt: new Date().toISOString()
    },
    {
      id: 'rem-205',
      title: 'Upload Course Outcome (CO-PO) Attainment Excel',
      description: 'Previous semester indirect and direct attainment calculations for Data Structures.',
      dueDateTime: new Date(Date.now() - 48 * 60 * 60 * 1000).toISOString(),
      priority: 'medium',
      category: 'NBA / Accreditation',
      associatedTask: 'TASK-711',
      status: 'completed',
      repeat: 'none',
      createdAt: new Date().toISOString()
    }
  ],

  reports: {
    summary: {
      totalTasks: 128,
      completedTasks: 104,
      inProgressTasks: 18,
      overdueTasks: 6,
      completionRate: 81.3,
      avgTurnaroundDays: 3.4
    },
    monthlyTrends: {
      labels: ['May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct'],
      assigned: [18, 22, 28, 25, 31, 24],
      completed: [16, 20, 24, 23, 27, 21]
    },
    categoryBreakdown: {
      labels: ['Accreditation & NBA', 'Curriculum & Exam', 'Lab & Infra', 'Student Mentoring', 'Research & Events'],
      counts: [38, 34, 22, 20, 14]
    },
    facultyPerformance: [
      {
        id: 'FAC-01',
        name: 'Dr. K. Raman',
        designation: 'Professor & HOD',
        specialization: 'Artificial Intelligence',
        assigned: 26,
        completed: 24,
        inProgress: 2,
        overdue: 0,
        completionRate: 92.3,
        status: 'Excellent'
      },
      {
        id: 'FAC-02',
        name: 'Dr. S. Anitha',
        designation: 'Associate Professor',
        specialization: 'Cloud Computing & Cyber',
        assigned: 20,
        completed: 18,
        inProgress: 1,
        overdue: 1,
        completionRate: 90.0,
        status: 'Excellent'
      },
      {
        id: 'FAC-03',
        name: 'Prof. M. Vignesh',
        designation: 'Assistant Professor',
        specialization: 'Data Science & Big Data',
        assigned: 18,
        completed: 13,
        inProgress: 3,
        overdue: 2,
        completionRate: 72.2,
        status: 'Average'
      },
      {
        id: 'FAC-04',
        name: 'Dr. P. Shalini',
        designation: 'Associate Professor',
        specialization: 'Software Engineering',
        assigned: 24,
        completed: 23,
        inProgress: 1,
        overdue: 0,
        completionRate: 95.8,
        status: 'Outstanding'
      },
      {
        id: 'FAC-05',
        name: 'Prof. R. Dinesh',
        designation: 'Assistant Professor',
        specialization: 'Computer Networks',
        assigned: 16,
        completed: 11,
        inProgress: 3,
        overdue: 2,
        completionRate: 68.8,
        status: 'Needs Attention'
      },
      {
        id: 'FAC-06',
        name: 'Dr. V. Meenakshi',
        designation: 'Professor',
        specialization: 'Machine Learning',
        assigned: 24,
        completed: 23,
        inProgress: 1,
        overdue: 0,
        completionRate: 95.8,
        status: 'Outstanding'
      }
    ]
  }
};

/* ==========================================================================
   LOCAL STORAGE STORAGE HELPERS (FOR STANDALONE MODE)
   ========================================================================== */
class MockStorageService {
  static get(key, fallback) {
    try {
      const data = localStorage.getItem(key);
      return data ? JSON.parse(data) : fallback;
    } catch (e) {
      console.warn(`LocalStorage read failed for ${key}:`, e);
      return fallback;
    }
  }

  static set(key, value) {
    try {
      localStorage.setItem(key, JSON.stringify(value));
    } catch (e) {
      console.warn(`LocalStorage write failed for ${key}:`, e);
    }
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

// Auto-initialize mock store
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
     1. NOTIFICATIONS API
     ------------------------------------------------------------------------ */
  notifications: {
    async getAll(filter = 'all') {
      if (!TaskHubConfig.USE_MOCK_DATA) {
        const res = await fetch(`${TaskHubConfig.API_BASE_URL}/notifications.php?filter=${encodeURIComponent(filter)}`);
        return await res.json();
      }

      // Mock Handler
      let list = MockStorageService.get(TaskHubConfig.STORAGE_KEYS.NOTIFICATIONS, SEED_DATA.notifications);
      if (filter === 'unread') {
        list = list.filter(n => !n.isRead);
      } else if (filter !== 'all') {
        list = list.filter(n => n.type === filter);
      }
      // Sort newest first
      return list.sort((a, b) => new Date(b.timestamp) - new Date(a.timestamp));
    },

    async getUnreadCount() {
      if (!TaskHubConfig.USE_MOCK_DATA) {
        const res = await fetch(`${TaskHubConfig.API_BASE_URL}/notifications.php?action=unread_count`);
        const json = await res.json();
        return json.count;
      }

      const list = MockStorageService.get(TaskHubConfig.STORAGE_KEYS.NOTIFICATIONS, SEED_DATA.notifications);
      return list.filter(n => !n.isRead).length;
    },

    async markAsRead(id) {
      if (!TaskHubConfig.USE_MOCK_DATA) {
        const res = await fetch(`${TaskHubConfig.API_BASE_URL}/notifications.php`, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ action: 'mark_read', id })
        });
        return await res.json();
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
        const res = await fetch(`${TaskHubConfig.API_BASE_URL}/notifications.php`, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ action: 'mark_all_read' })
        });
        return await res.json();
      }

      const list = MockStorageService.get(TaskHubConfig.STORAGE_KEYS.NOTIFICATIONS, SEED_DATA.notifications);
      list.forEach(n => { n.isRead = true; });
      MockStorageService.set(TaskHubConfig.STORAGE_KEYS.NOTIFICATIONS, list);
      return { success: true, updatedCount: list.length };
    },

    async create(notification) {
      if (!TaskHubConfig.USE_MOCK_DATA) {
        const res = await fetch(`${TaskHubConfig.API_BASE_URL}/notifications.php`, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ action: 'create', data: notification })
        });
        return await res.json();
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
     2. REMINDERS API
     ------------------------------------------------------------------------ */
  reminders: {
    async getAll(filter = 'all') {
      if (!TaskHubConfig.USE_MOCK_DATA) {
        const res = await fetch(`${TaskHubConfig.API_BASE_URL}/reminders.php?filter=${encodeURIComponent(filter)}`);
        return await res.json();
      }

      const list = MockStorageService.get(TaskHubConfig.STORAGE_KEYS.REMINDERS, SEED_DATA.reminders);
      const now = new Date();

      return list.filter(rem => {
        if (filter === 'all') return true;
        if (filter === 'completed') return rem.status === 'completed';
        if (filter === 'active') return rem.status === 'active';
        if (filter === 'high_priority') return rem.priority === 'high' && rem.status === 'active';
        
        const dueDate = new Date(rem.dueDateTime);
        if (filter === 'due_today') {
          return rem.status === 'active' && dueDate.toDateString() === now.toDateString();
        }
        if (filter === 'overdue') {
          return rem.status === 'active' && dueDate < now;
        }
        if (filter === 'upcoming') {
          return rem.status === 'active' && dueDate >= now;
        }
        return true;
      }).sort((a, b) => new Date(a.dueDateTime) - new Date(b.dueDateTime));
    },

    async create(reminder) {
      if (!TaskHubConfig.USE_MOCK_DATA) {
        const res = await fetch(`${TaskHubConfig.API_BASE_URL}/reminders.php`, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ action: 'create', data: reminder })
        });
        return await res.json();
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
        const res = await fetch(`${TaskHubConfig.API_BASE_URL}/reminders.php`, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ action: 'update', id, data: updatedFields })
        });
        return await res.json();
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
        const res = await fetch(`${TaskHubConfig.API_BASE_URL}/reminders.php`, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ action: 'delete', id })
        });
        return await res.json();
      }

      let list = MockStorageService.get(TaskHubConfig.STORAGE_KEYS.REMINDERS, SEED_DATA.reminders);
      list = list.filter(r => r.id !== id);
      MockStorageService.set(TaskHubConfig.STORAGE_KEYS.REMINDERS, list);
      return { success: true };
    }
  },

  /* ------------------------------------------------------------------------
     3. REPORTS & ANALYTICS API
     ------------------------------------------------------------------------ */
  reports: {
    async getSummary(filters = {}) {
      if (!TaskHubConfig.USE_MOCK_DATA) {
        const params = new URLSearchParams(filters).toString();
        const res = await fetch(`${TaskHubConfig.API_BASE_URL}/reports.php?action=summary&${params}`);
        return await res.json();
      }

      return SEED_DATA.reports.summary;
    },

    async getChartData() {
      if (!TaskHubConfig.USE_MOCK_DATA) {
        const res = await fetch(`${TaskHubConfig.API_BASE_URL}/reports.php?action=charts`);
        return await res.json();
      }

      return {
        trends: SEED_DATA.reports.monthlyTrends,
        categories: SEED_DATA.reports.categoryBreakdown
      };
    },

    async getFacultyPerformance(filters = {}) {
      if (!TaskHubConfig.USE_MOCK_DATA) {
        const params = new URLSearchParams(filters).toString();
        const res = await fetch(`${TaskHubConfig.API_BASE_URL}/reports.php?action=faculty&${params}`);
        return await res.json();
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

// Export to window for vanilla JS access across views
window.TaskHubAPI = TaskHubAPI;
