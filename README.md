# CSEDepartmentTaskHub

A modular, web-based task management and academic governance platform designed for the **Department of Computer Science & Engineering**. The system streamlines task delegation, faculty portfolio assignments, accreditation artifact collection (NBA, NAAC), deliverables review workflows, personal reminders, notifications, and audit logging.

---

## Technical Stack & Architecture

- **Backend Runtime:** PHP 8.2+ (strict types, modern object/procedural patterns)
- **Database:** MySQL / MariaDB (InnoDB engine, `utf8mb4_unicode_ci`)
- **Database Abstraction:** PHP Data Objects (PDO) with prepared statements and exception handling
- **Frontend Framework:** Bootstrap 5.3 + Bootstrap Icons
- **Web Server:** Apache (XAMPP environment under `c:\xampp\htdocs\CSEDepartmentTaskHub`)
- **Git Branch:** `alex`

---

## Directory Structure

```text
CSEDepartmentTaskHub/
├── .gitignore                   # Excludes credentials, user uploads, logs, and IDE caches
├── README.md                    # Project documentation, setup guide, and schema reference
├── index.php                    # Foundation entry point and environment health dashboard
├── config/
│   ├── config.php               # Core safe configuration (PHP 8.2 settings, session, paths)
│   └── config.example.php       # Environment configuration template (copy to config.local.php)
├── database/
│   └── schema.sql               # Complete MySQL/MariaDB DDL schema with 14 tables and seed roles
├── includes/
│   ├── db.php                   # Singleton PDO connection provider with health checks and query helpers
│   ├── functions.php            # Reusable helper library (escaping, CSRF, flash, badges, logs)
│   ├── auth.php                 # Strict RBAC role guards, session auth, and password hashing
│   ├── header.php               # Reusable Bootstrap 5 layout header with responsive navigation
│   └── footer.php               # Reusable Bootstrap 5 layout footer with scripts and credits
├── assets/
│   ├── css/
│   │   └── style.css            # Custom styling extending Bootstrap 5 (cards, badges, theme)
│   └── js/
│       └── main.js              # Client-side helpers (tooltips, auto-dismissing alerts, confirm prompts)
└── uploads/
    ├── .htaccess                # Script execution protection (denies .php, .phtml, etc.)
    └── .gitkeep                 # Git tracking preservation marker
```

---

## Database Architecture (14 Corrected Entities)

The schema in `database/schema.sql` establishes 14 interconnected tables using InnoDB, consistent foreign keys, and academic history preservation rules.

### 1. System Access Roles vs. Faculty Responsibilities
- **System Access Roles (`roles` & `user_roles`):** Define user authentication capabilities:
  - `ADMIN`: System accounts, configurations, and security audits (does **not** require a faculty profile).
  - `FACULTY`: Personal workspace, task deliverable submissions, reflections, and reminders.
  - `HOD`: Elevated departmental authority: task delegation, submission evaluation, department analytics, and responsibility assignment.
- **Academic Responsibilities (`responsibilities` & `faculty_roles`):** Master dictionary and assignment mapping for departmental portfolios:
  - `ADVISOR`: Student counselor / mentor-mentee monitoring.
  - `EXAM_COORDINATOR`: Internal assessment and university examination logistics.
  - `LAB_INCHARGE`: Laboratory hardware, stock registers, and software compliance.
  - `CLASS_INCHARGE`: Student attendance and parent-teacher communication.
  - `PLACEMENT_COORDINATOR`: Student training, internships, and placement drives.
  - `TIMETABLE_COORDINATOR`: Master department timetable and room allocations.
  - `EVENT_COORDINATOR`: Workshops, seminars, symposiums, and hackathons.
  - *Note:* A faculty member can hold multiple responsibilities simultaneously.

### 2. Task Submission & Workflow Model
- `task_submissions` explicitly references `task_assignments.id` (`assignment_id`), linking directly to the faculty assignment record.
- **Multiple Attempts:** `attempt_number` tracks revisions when evaluation requires changes.
- **Submission Types:** `COMPLETED`, `PARTIAL`, or `NOT_COMPLETED`.
- **Review Statuses:** `PENDING_REVIEW`, `APPROVED`, or `REVISION_REQUIRED`.
- **Reason & Reflection Fields:**
  - `completion_description`: Detailed deliverable summary.
  - `partial_work_explanation`: Progress, remaining work, and blockers.
  - `non_completion_reason`: Justification if the task could not be fulfilled.
  - `review_feedback`: Evaluator revision remarks and comments.

### 3. Entity Catalog

| # | Table Name | Purpose | Foreign Key Rules |
|---|------------|---------|-------------------|
| 1 | `roles` | System access roles (`ADMIN`, `FACULTY`, `HOD`) | Referenced by `user_roles` |
| 2 | `users` | User credentials, emails, password hashes, status | Referenced across all tables |
| 3 | `user_roles` | Dedicated user-to-system-role mapping | `user_id` (CASCADE), `role_id` (RESTRICT) |
| 4 | `faculty_profiles` | Academic metadata (employee ID, designation, dept) | `user_id` (CASCADE) |
| 5 | `responsibilities` | Master dictionary of departmental responsibilities | Referenced by `faculty_roles` |
| 6 | `faculty_roles` | Maps faculty profiles to academic responsibilities | `faculty_id` (CASCADE), `responsibility_id` (RESTRICT), `assigned_by` (SET NULL) |
| 7 | `tasks` | Department tasks, deadlines, priorities, categories | `created_by` (RESTRICT) |
| 8 | `task_assignments` | Allocation of tasks to faculty members | `task_id` (CASCADE), `assigned_to` (RESTRICT), `assigned_by` (RESTRICT) |
| 9 | `task_submissions` | Task deliverables, submission type & review status | `assignment_id` (CASCADE), `task_id` (CASCADE), `submitted_by` (RESTRICT), `reviewed_by` (SET NULL) |
| 10 | `task_attachments` | Supporting documents, templates, deliverables | `task_id` (CASCADE), `submission_id` (CASCADE), `uploaded_by` (RESTRICT) |
| 11 | `task_comments` | Threaded discussion notes per task | `task_id` (CASCADE), `user_id` (RESTRICT), `parent_comment_id` (CASCADE) |
| 12 | `notifications` | In-app alerts for assignments, due dates, reviews | `user_id` (CASCADE) |
| 13 | `personal_reminders` | Personal deadlines and calendar alerts for faculty | `user_id` (CASCADE), `task_id` (SET NULL) |
| 14 | `activity_logs` | System audit trail with action, entity, JSON, IP | `user_id` (SET NULL) |

---

## Foreign Key & Deletion Rules (Academic History Preservation)

Academic and accreditation audits (NBA/NAAC) require permanent deliverable histories.
- **Account Deactivation:** Inactive faculty accounts must have `status = 'inactive'` in `users`.
- **RESTRICT on Historical Academic Records:** The foreign keys `assigned_to`, `submitted_by`, `uploaded_by`, and `user_id` (in comments) use `ON DELETE RESTRICT`. This prevents accidental deletion of faculty accounts from silently cascading and destroying assignments, deliverables, and submissions.
- **CASCADE Rules:** Cascades are limited to direct parent-child dependencies:
  - Dropping a draft task cascades to its assignments, comments, and attachments.
  - Deleting a user cascades to their `user_roles`, `faculty_profiles`, `notifications`, and `personal_reminders`.

---

## Configuration & Environment Setup

### 1. Default Configuration (`config/config.php`)
- Standard XAMPP settings (`127.0.0.1:3306`, user: `root`, password: `""`, database: `cse_department_task_hub`).
- Dynamically autodetects base URL in web browser or CLI.
- Configures secure session cookies (`HttpOnly`, `SameSite=Lax`).
- Loads `config/config.local.php` overrides when the file exists.

### 2. Local Custom Configuration (`config/config.local.php`)
To override database credentials without committing them to Git:

**Windows PowerShell:**
```powershell
Copy-Item config\config.example.php config\config.local.php
```

**Windows Command Prompt:**
```cmd
copy config\config.example.php config\config.local.php
```

**Linux / Git Bash:**
```bash
cp config/config.example.php config/config.local.php
```

Edit `config/config.local.php` with your local credentials. `config/config.local.php` is strictly excluded in `.gitignore`.

---

## Authentication & Authorization Model (`includes/auth.php`)

1. **Session Safety:** `ensure_session_started()` guarantees sessions are securely initialized before session reads or writes.
2. **Explicit Route Policies:** `has_role()` does **not** grant blanket access to `ADMIN` accounts for non-admin routes.
   - If a route requires `FACULTY` (e.g. personal task submission), an `ADMIN` account without faculty status is denied access.
   - Routes intended for both must explicitly declare `require_role(['ADMIN', 'FACULTY'])`.
3. **Faculty-Free Admin Accounts:** System administrators do not require a `faculty_profiles` record to authenticate.
4. **Faculty Responsibilities:** `has_responsibility('EXAM_COORDINATOR')` and `require_responsibility(...)` verify academic committee credentials.

---

## Testing & Verification Steps

### Step 1: PHP CLI Syntax Linting
Run PHP linting across all scripts:
```bash
php -l config/config.php
php -l config/config.example.php
php -l includes/db.php
php -l includes/functions.php
php -l includes/auth.php
php -l includes/header.php
php -l includes/footer.php
php -l index.php
```

### Step 2: Database Initialization (When Ready)
In your local MySQL / MariaDB server (via phpMyAdmin or CLI):
```sql
CREATE DATABASE IF NOT EXISTS `cse_department_task_hub`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
```
Import `database/schema.sql`:
```bash
mysql -u root -p cse_department_task_hub < database/schema.sql
```
*(Per project rules, no database is dropped or automatically modified).*

### Step 3: Browser Verification
Start Apache and MySQL in XAMPP and visit:
```text
http://localhost/CSEDepartmentTaskHub/
```
The diagnostics dashboard will verify runtime compatibility, database connection, and display the 14 schema entities.

---

## Next Steps

1. **Module 2:** Authentication and Login View (secure credential verification, session hydration for ADMIN, FACULTY, and HOD).
2. **Module 3:** Task Management & Assignment Board (HOD task creation, delegation, category filtering).
3. **Module 4:** Faculty Submission Portal (deliverable upload, completion/partial reflections).
4. **Module 5:** Evaluation & Review Workflow (approval, revision requests).
