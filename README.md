# CSE Department TaskHub — Member 4 Subsystem
**Module Responsibilities:** Notifications, Reminders & Reports  
**Git Branch:** `aravind`  
**Stack:** PHP 8+, Vanilla JavaScript (ES6+), Bootstrap 5, Chart.js, Custom Glassmorphic CSS  

---

## 📌 Overview
This subsystem provides the dedicated notifications, reminders, and departmental analytics foundation for the **CSEDepartmentTaskHub**. It was engineered cleanly and modularly on branch `aravind` so that it runs standalone out-of-the-box (using persistent mock storage) while remaining 100% ready for team authentication and core task management database integration.

---

## 📁 File Structure & Deliverables

```text
c:\xampp\htdocs\CSEDepartmentTaskHub/
├── index.php                         # Main Member 4 portal landing page & overview
├── includes/
│   └── navbar.php                    # Universal navigation header with notification bell & dropdown
├── assets/
│   ├── css/
│   │   └── global.css                # Premium glassmorphic design system, responsive styles, colors
│   └── js/
│       ├── api.js                    # Modular API adapter (localStorage mock store & PHP contract)
│       ├── notifications.js          # Bell badge counter, dropdown feed, filtering & alert simulator
│       ├── reminders.js              # Full CRUD, ISO datetime validation, background reminder status
│       └── reports.js                # KPI metrics, Chart.js charts, faculty table, CSV & PDF export
├── notifications/
│   └── index.php                     # Full Notifications Center view & alert simulator modal
├── reminders/
│   └── index.php                     # Department Reminders management & scheduling view
├── reports/
│   └── index.php                     # Reports & Analytics dashboard (Charts, CSV & Print/PDF)
├── api/                              # Backend Integration Endpoints (Prepared SQL Stubs)
│   ├── config.php                    # PDO DB connection, security & session authentication hooks
│   ├── notifications.php             # REST endpoint for notifications
│   ├── reminders.php                 # REST endpoint for reminders CRUD
│   └── reports.php                   # Aggregation query endpoints for dashboard KPIs
└── README.md                         # Documentation, setup & integration guidelines
```

---

## 🚀 How to Run & Test Locally with XAMPP

### 1. Prerequisites
- **XAMPP** installed on Windows with **Apache** and **PHP** enabled.
- Workspace is situated at: `C:\xampp\htdocs\CSEDepartmentTaskHub`

### 2. Launch Apache Server
1. Open the **XAMPP Control Panel**.
2. Start the **Apache** service (Port 80/443).
3. *(Optional)* Start MySQL if testing custom database tables.

### 3. Open in Browser
Navigate to any of the following URLs in Chrome, Edge, or Firefox:
- **Central Dashboard:** [http://localhost/CSEDepartmentTaskHub/](http://localhost/CSEDepartmentTaskHub/)
- **Notifications Center:** [http://localhost/CSEDepartmentTaskHub/notifications/index.php](http://localhost/CSEDepartmentTaskHub/notifications/index.php)
- **Reminders Manager:** [http://localhost/CSEDepartmentTaskHub/reminders/index.php](http://localhost/CSEDepartmentTaskHub/reminders/index.php)
- **Reports & Analytics:** [http://localhost/CSEDepartmentTaskHub/reports/index.php](http://localhost/CSEDepartmentTaskHub/reports/index.php)

---

## 🧪 Interactive Feature Testing Checklist

### 1. Notifications Module
- **Bell & Unread Counter:** Look at the top right of the navigation bar. The bell shows an animated badge counting unread alerts.
- **Dropdown Preview:** Click the bell icon to open the top-5 quick action dropdown. Clicking an item marks it as read and redirects to details.
- **Filtering:** In `notifications/index.php`, click filter pills (`All`, `Unread Only`, `Task Assigned`, `Approaching Deadlines`, `Overdue Tasks`, `Reviewed Submissions`).
- **Simulate Alert:** Click **"Simulate Alert"** on the Notifications page. Select a preset or customize title/type/sender and click **"Trigger Notification"**. Notice the bell badge and feed update instantly.
- **Mark As Read:** Use both individual "Mark Read" buttons and the "Mark All as Read" header button.

### 2. Reminders Module
- **Create Reminder:** Click **"New Reminder"**. Enter a title, date/time, priority (High/Medium/Low), category, and recurrence.
- **Time Parsing & Auto-Status:** Reminders automatically calculate whether they are **Upcoming**, **Due Today**, or **Overdue** relative to the real system clock.
- **Edit & Delete:** Click **"Edit"** to modify existing reminder fields, or the trash icon to delete with confirmation.
- **Toggle Completion:** Click the checkbox next to any reminder to instantly toggle between completed and active status.
- **Reliable Background Reminders:** Rather than relying solely on browser `setTimeout()` loops (which sleep or freeze when tabs close), the module checks target ISO timestamps against server/local clock on every render cycle.

### 3. Reports & Analytics Module
- **KPI Metrics:** Displays total tasks (128), completion rate (81.3%), in progress (18), overdue (6), and turnaround time.
- **Interactive Charts:** Powered by Chart.js:
  - *Monthly Progress Trends* (Bar comparison: Assigned vs Completed).
  - *Department Domain Distribution* (Doughnut breakdown by committee).
- **Faculty Allocation Table:** Searchable by faculty name/domain with live status filter (`Outstanding`, `Excellent`, `Average`, `Needs Attention`).
- **100% Working CSV Export:** Click **"Export CSV"**. A verified CSV file (`CSE_Faculty_Task_Performance_Report_[date].csv`) downloads immediately with full headers and sanitized strings.
- **100% Working PDF / Print:** Click **"Print / Save as PDF"**. A dedicated print layout formats the report with college headers, faculty matrices, and HOD signature blocks ready for print or saving as PDF.

---

## 🔌 Team Integration Contract & Guidelines

When the remaining team members push their modules:

| Team Role | Integration Point | How to Wire with Member 4 |
| :--- | :--- | :--- |
| **Member 1 (Auth & Users)** | User IDs & Sessions | Set `$_SESSION['user_id']` and `$_SESSION['user_role']`. `api/config.php` will automatically scope notifications and reminders to the logged-in user. |
| **Member 2 (Task Management)** | Task Creation & Deadlines | When a task is assigned or nearing deadline, call `TaskHubAPI.notifications.create()` from JS or insert into the `notifications` table via PHP. |
| **Member 3 (Submissions & Review)** | Submission Status Changes | When a faculty submission is reviewed or approved, fire a `submission_reviewed` notification and update task progress. |

### Switching from Mock Mode to MySQL Backend
In `assets/js/api.js`:
```javascript
const TaskHubConfig = {
  USE_MOCK_DATA: false, // Set to false to route requests to api/*.php
  API_BASE_URL: '/CSEDepartmentTaskHub/api',
  ...
};
```

---

## 🛡️ Security & Quality Standards
- **Prepared Statements:** All SQL endpoint stubs (`api/*.php`) use PDO prepared statements with bound parameters (`:uid`, `:id`, etc.) to prevent SQL injection.
- **Preserved Existing Workspace:** No existing repository configuration or Git settings were overwritten or reinitialized.
- **Branch Integrity:** Work remains exclusively on branch `aravind`. No automatic commits or pushes have been executed.
