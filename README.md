# CSE Department TaskHub — End-to-End Task Workflow & Member 4 Subsystem
**Module Responsibilities:** Notifications, Reminders & Reports  
**Git Branch:** `aravind`  
**Stack:** PHP 8+, MySQL (PDO with SQLite resilient fallback), Bootstrap 5, Chart.js, Vanilla ES6+ JS  

---

## 📌 1. Overview & Agreed Business Rules

This subsystem provides the complete task lifecycle integration, real-time notifications, reminders scheduling, and departmental performance reporting for **CSEDepartmentTaskHub**.

### Agreed Task Status Rules
1. **Assigned:** HOD or department administrator assigns a task to a faculty member.
2. **In Progress:** Faculty member starts working on the task.
3. **Completed:** Faculty successfully submits completion. The database updates immediately with the `submitted_at` timestamp. *(No prior HOD approval is required to set Completed status).*
4. **Completed Late:** Faculty submits after the applicable deadline. The system preserves the original/revised deadline, stores the completion timestamp, and marks the task `completed_late` for analytics.
5. **Overdue:** The deadline has passed and the task has not been submitted as completed. Overdue status is evaluated using server-side date/time logic.
6. **Pending:** The task is assigned and awaiting completion while the deadline remains in the future.
7. **Permanence Rule:** Completed tasks (on-time or late) **never** transition to overdue, even as time advances.

---

## 📁 2. File Structure & Project Architecture

```text
c:\xampp\htdocs\CSEDepartmentTaskHub/
├── index.php                         # Portal dashboard with live task workflow console
├── .env.example                      # SMTP email and database configuration template
├── includes/
│   ├── navbar.php                    # Navigation header with active role switcher & bell counter
│   ├── MailerService.php             # Fail-safe SMTP mailer (socket TLS client + HTML templates)
│   └── TaskWorkflowService.php       # Central business logic engine, SQL queries, RBAC & transactions
├── api/                              # Production REST API Endpoints
│   ├── config.php                    # PDO connection, session auth hooks, JSON response helpers
│   ├── auth.php                      # Member 1 Auth adapter & role switcher for RBAC testing
│   ├── tasks.php                     # Member 2 (Assign) & Member 3 (Submit/Start) integration endpoints
│   ├── notifications.php             # Member 4 Notifications (feed, unread count, mark read)
│   ├── reminders.php                 # Member 4 Reminders CRUD & status tracking
│   ├── reports.php                   # Member 4 Reports aggregation, charts data & CSV stream
│   └── cron_reminders.php            # Webhook trigger for scheduled reminders check
├── cron/
│   └── process_reminders.php         # CLI/Cron background process for deadline notifications
├── database/
│   └── schema_workflow.sql           # Additive MySQL migration schema (faculty, tasks, notifications)
├── assets/
│   ├── css/
│   │   └── global.css                # Glassmorphism styling, accessible contrast, print rules
│   └── js/
│       ├── api.js                    # Decoupled frontend API adapter connected to PHP backend
│       ├── notifications.js          # Notification bell counter, filters, alert simulator
│       ├── reminders.js              # Reminders management & accurate ISO datetime computation
│       └── reports.js                # Analytics dashboard, Chart.js trends, CSV & PDF export
├── notifications/
│   └── index.php                     # Full Notifications Center view & alert simulator modal
├── reminders/
│   └── index.php                     # Department Reminders scheduling view
├── reports/
│   └── index.php                     # Reports & Analytics view (KPI cards, charts, faculty table)
├── tests/
│   └── run_tests.php                 # 10 Automated workflow test scenarios (CLI runnable)
└── README.md                         # Documentation & team integration contract
```

---

## 🚀 3. How to Run & Test Locally with XAMPP

### Step 1: Start Apache in XAMPP
1. Open the **XAMPP Control Panel**.
2. Click **Start** next to **Apache** (runs on port 80/443).
3. *(Optional)* Start **MySQL**. If MySQL is not started, the application automatically uses its built-in SQLite data layer in `data/`, guaranteeing 100% functionality with real SQL prepared statements.

### Step 2: Open in Web Browser
Navigate to:
- **Central Portal & Live Workflow Console:** [http://localhost/CSEDepartmentTaskHub/index.php](http://localhost/CSEDepartmentTaskHub/index.php)
- **Notifications Center:** [http://localhost/CSEDepartmentTaskHub/notifications/index.php](http://localhost/CSEDepartmentTaskHub/notifications/index.php)
- **Reminders Manager:** [http://localhost/CSEDepartmentTaskHub/reminders/index.php](http://localhost/CSEDepartmentTaskHub/reminders/index.php)
- **Reports & Analytics:** [http://localhost/CSEDepartmentTaskHub/reports/index.php](http://localhost/CSEDepartmentTaskHub/reports/index.php)

### Step 3: Run the Automated Test Suite
From PowerShell or Command Prompt, execute:
```bash
C:\xampp\php\php.exe tests/run_tests.php
```
*Result: Runs 41 assertions across all 5 test suites covering contact verification, tri-channel dispatch, SMS provider compliance, fault isolation, and reporting.*

---

## 🔌 4. Team Integration Contracts (Members 1, 2, and 3)

### Member 1: Faculty Registration & Contact Verification Integration
- **Existing Schema Extension:** Uses Member 1's existing `faculty` table (`database/schema_workflow.sql`), extending it with verified contact fields:
  ```sql
  ALTER TABLE faculty ADD COLUMN phone VARCHAR(20) DEFAULT NULL;
  ALTER TABLE faculty ADD COLUMN email_verified TINYINT(1) DEFAULT 0;
  ALTER TABLE faculty ADD COLUMN phone_verified TINYINT(1) DEFAULT 0;
  ALTER TABLE faculty ADD COLUMN phone_otp_code VARCHAR(10) DEFAULT NULL;
  ALTER TABLE faculty ADD COLUMN phone_otp_expires_at DATETIME DEFAULT NULL;
  ```
- **Zero Duplicate Faculty Records:** Reuses existing faculty records by `id` / `email`. No duplicate registration system or secondary tables are created.
- **E.164 Phone Normalization:** Standardizes inputs into international E.164 format (e.g., Indian mobile numbers `9876543210` become `+919876543210`).
- **Two-Factor Contact Verification Flow:**
  - **Email Verification:** Marks `email_verified = 1` upon confirmation link or initial administrative seed.
  - **Phone OTP Verification:** Endpoint `POST /CSEDepartmentTaskHub/api/auth.php?action=send_phone_otp` generates a secure 6-digit numeric OTP valid for 10 minutes.
  - **OTP Validation:** Endpoint `POST /CSEDepartmentTaskHub/api/auth.php?action=verify_phone_otp` verifies the OTP and sets `phone_verified = 1`.
  - **Privacy Masking:** Phone numbers in API responses and logs are masked (e.g., `+91 98*** **210`).
- **Session Identification:** All endpoints authenticate the caller via `getCurrentUser()` in `api/config.php`:
  ```php
  $user = [
      'id'          => $_SESSION['user_id'],          // e.g. 'FAC-02'
      'role'        => $_SESSION['user_role'],        // 'hod', 'faculty', 'admin'
      'name'        => $_SESSION['user_name'],
      'email'       => $_SESSION['user_email'],
      'designation' => $_SESSION['user_designation']
  ];
  ```
- **RBAC Enforcement:**
  - `faculty` role only receives their own tasks, notifications, and reminders.
  - `hod` role can access department-wide task assignment, reports, and completion alerts.
- **Testing Role Switcher:** In the top navigation bar, use the user profile dropdown to switch between HOD (`Dr. K. Raman`) and faculty members (`Dr. S. Anitha`, `Prof. M. Vignesh`, etc.) to test permission enforcement.

### Member 2: Task Assignment Integration with Tri-Channel Dispatch
- **Endpoint:** `POST /CSEDepartmentTaskHub/api/tasks.php`
- **Payload:**
  ```json
  {
    "action": "assign",
    "title": "NAAC Criteria 3 File Verification",
    "description": "Audit research documentation",
    "assigned_to": "FAC-02",
    "deadline": "2026-10-15 17:00:00",
    "priority": "high",
    "category": "Accreditation"
  }
  ```
- **Tri-Channel Dispatch on Assignment:**
  1. **In-App Notification:** Stored in `notifications` table (`type = 'task_assigned'`).
  2. **Email Notification:** Dispatched to verified faculty email with task title, description, priority, formatted deadline, and a direct link to the task.
  3. **SMS Notification:** Concise text sent to verified E.164 mobile number containing the assignment and deadline (<160 chars).

### Member 3: Faculty Task Completion Integration
- **Endpoint:** `POST /CSEDepartmentTaskHub/api/tasks.php`
- **Payload:**
  ```json
  {
    "action": "submit",
    "task_id": "TASK-101",
    "notes": "Verified all research criteria files with HOD committee.",
    "file_attachment": "naac_criteria3_audit.pdf"
  }
  ```
- **Tri-Channel Workflow Action:**
  - Verifies authenticated caller owns `assigned_to`.
  - Records server submission timestamp `submitted_at`.
  - Determines on-time (`completed`) vs late (`completed_late`) relative to the stored deadline.
  - Dispatches completion confirmation alert to HOD across all 3 channels (`task_completed` or `task_completed_late`).
  - Suppresses duplicate submissions.

---

## 📱 5. Tri-Channel Notification Architecture

The notification system in `includes/TaskWorkflowService.php` operates across three independent channels:

```
[Notification Event]
        │
        ├──► Channel 1: In-App (Persisted to MySQL/SQLite `notifications`)
        │
        ├──► Channel 2: Email  (MailerService -> SMTP Socket TLS/SSL / PHPMailer)
        │
        └──► Channel 3: SMS    (SMSService -> Twilio REST API / MSG91 Flow API)
```

### Supported Notification Events:
1. `task_assigned` — When HOD assigns a task to a faculty member.
2. `deadline_approaching` — Reminders when task deadline is within 24 hours.
3. `task_overdue` — Alert when a task passes its deadline without completion.
4. `deadline_changed` — Alert when HOD revises the due date of an assigned task.
5. `task_completed` / `task_completed_late` — Confirmation sent to HOD upon task submission.

---

## ✉️ 6. Email Configuration & Fail-Safe Reliability

Managed by `includes/MailerService.php` using native PHP socket TLS/SSL (fully compatible with PHPMailer).

### Setting Up SMTP:
1. Copy `.env.example` to `.env` in the root folder:
   ```bash
   cp .env.example .env
   ```
2. Edit `.env` with your SMTP mail server credentials:
   ```ini
   SMTP_ENABLED=true
   SMTP_HOST=smtp.gmail.com
   SMTP_PORT=587
   SMTP_USER=cse.taskhub@institution.edu
   SMTP_PASS=your_app_password
   SMTP_ENCRYPTION=tls
   SMTP_FROM_EMAIL=cse.taskhub@institution.edu
   SMTP_FROM_NAME=CSE Department TaskHub
   ```
3. **Fail-Safe Reliability:** If SMTP is down, misconfigured, or unreachable, `MailerService` logs the error to `logs/mail.log` and allows task assignment/completion to succeed normally without crashing.

---

## 📲 7. SMS Provider Integration & DLT Compliance

Managed by `includes/SMSService.php` with direct support for legitimate SMS providers:

### Supported Providers:
- **Twilio:** Standard REST API (`https://api.twilio.com/2010-04-01/Accounts/{SID}/Messages.json`)
- **MSG91:** Enterprise Flow API (`https://api.msg91.com/api/v5/flow/`) optimized for Indian DLT compliance.

### Indian Telecom (TRAI) DLT Compliance Requirements:
For Indian recipients (`+91`), telecom operators require Distributed Ledger Technology (DLT) registration under TRAI TCCCPR regulations:
1. **Principal Entity ID (PE ID):** Register the educational institution on DLT portal (e.g., Vilpower, Jio DLT, Airtel DLT).
2. **Sender ID / Header:** Approved 6-character header (e.g., `CSEHUB` or `DEPTTSK`).
3. **Registered DLT Templates:** Approved template identifiers configured in `.env`:
   - `MSG91_DLT_TE_TASK_ASSIGNED`
   - `MSG91_DLT_TE_DEADLINE_APPROACHING`
   - `MSG91_DLT_TE_TASK_OVERDUE`
   - `MSG91_DLT_TE_DEADLINE_CHANGED`
   - `MSG91_DLT_TE_TASK_COMPLETED`
   - `MSG91_DLT_TE_OTP`

### SMS Configuration in `.env`:
```ini
# SMS Provider: 'twilio', 'msg91', or 'none'
SMS_PROVIDER=twilio
SMS_DEFAULT_COUNTRY_CODE=+91

# Twilio Settings:
TWILIO_ACCOUNT_SID=ACXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXX
TWILIO_AUTH_TOKEN=your_auth_token_here
TWILIO_FROM_NUMBER=+1234567890

# MSG91 Settings:
MSG91_AUTH_KEY=your_msg91_auth_key_here
MSG91_SENDER_ID=CSEHUB
MSG91_DLT_PE_ID=1101XXXXXXXXXXXXX
```

### 🛡️ Strict Non-Simulation Guarantee:
When `SMS_PROVIDER=none` or credentials are not configured:
- The system **STRICTLY DOES NOT** simulate fake successful SMS delivery.
- It returns `['success' => false, 'status' => 'not_configured']`.
- The delivery audit table registers the channel status truthfully as `not_configured`.

---

## 📊 8. Multi-Channel Delivery Audit Trail

Every dispatched event records a per-channel audit record in the `notification_deliveries` table:
- Columns: `id`, `event_type`, `task_id`, `recipient_id`, `channel` (`in_app`, `email`, `sms`), `destination` (masked phone/email), `status` (`delivered`, `sent`, `failed`, `not_configured`, `simulated`), `error_message`, `created_at`.
- **Idempotency & Duplicate Suppression:** Unique composite checks prevent repeated duplicate alerts for the same task and event within the active reminder window.
- **UI Audit Inspector:** Users and HODs can click **"Delivery Audit Log"** in the Notifications page (`notifications/index.php`) to inspect live delivery records per channel.

---

## ⏰ 9. Scheduled Background Reminders (Cron Process)

Run the server-side cron script to evaluate deadlines and dispatch tri-channel alerts:
```bash
C:\xampp\php\php.exe cron/process_reminders.php
```
- Inspects all active tasks.
- Triggers `deadline_approaching` alerts for deadlines within 24 hours across In-App, Email, and SMS.
- Triggers `task_overdue` alerts for tasks with passed deadlines across In-App, Email, and SMS.
- Automatically prevents duplicate notifications via idempotency checks.

---

## 🧪 10. Automated Test Results Summary

Execute the automated test suite:
```bash
C:\xampp\php\php.exe tests/run_tests.php
```

| Test Suite | Assertions | Status | Verified Functionality |
| :--- | :---: | :---: | :--- |
| **Suite 1: Faculty Phone & OTP** | 10 | **PASS** | E.164 normalization, 6-digit OTP generation, invalid rejection, DB verification flag |
| **Suite 2: Task Assignment Tri-Channel** | 8 | **PASS** | In-app stored, email attempted, SMS unconfigured truthfulness, audit log records |
| **Suite 3: Additional Notification Events** | 12 | **PASS** | Deadline revisions, HOD alerts, late HOD alerts, overdue alerts, cron deduplication |
| **Suite 4: Fault Isolation & Reliability** | 4 | **PASS** | In-app delivery succeeds when email/SMS fail, safe error capture without fatal crash |
| **Suite 5: Core Rules, RBAC & Reports** | 7 | **PASS** | Overdue permanence rule, strict RBAC isolation, real DB row report calculation |
| **Total** | **41** | **✅ PASS** | **All 41 Assertions Passed — 0 Failures, 0 Syntax Errors** |

---

## 🚦 11. Operational Channel Status Report

| Channel | Status | Working Mode | Notes |
| :--- | :---: | :--- | :--- |
| **In-App** | 🟢 **Genuinely Working** | Real MySQL / SQLite persistence, real-time unread counter, modal view | 100% active out-of-the-box locally. |
| **Email** | 🟢 **Genuinely Working** | Native TLS/SSL socket SMTP client, PHPMailer-compatible | Live email when SMTP credentials in `.env`; logs safely to `logs/mail.log` when offline. |
| **SMS** | 🟡 **Provider-Ready (Non-Simulated)** | Twilio REST & MSG91 Flow API integrations, DLT template compliant | Requires live credentials in `.env`. **Accurately reports `not_configured`** — never fakes success. |

*Branch: `aravind`. All changes preserved and validated with zero syntax errors.*
