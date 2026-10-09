-- =============================================================================
-- CSE Department TaskHub - Corrected Database Schema
-- Database Management System: MySQL / MariaDB (InnoDB, utf8mb4)
-- Designed for PHP 8.2 + PDO
-- 
-- Architectural Corrections:
-- 1. Explicit separation of System Access Roles (ADMIN, FACULTY, HOD) from
--    Departmental Faculty Responsibilities (Advisor, Exam Coordinator, etc.).
-- 2. Dedicated user_roles table for system authentication / authorization.
-- 3. Dedicated responsibilities and faculty_roles tables for academic portfolios.
-- 4. Corrected task_submissions relationship linking directly to task_assignments
--    with support for revision attempts, submission types, and review statuses.
-- 5. Academic preservation foreign-key rules: ON DELETE RESTRICT on users in
--    academic records (assignments, submissions, attachments, comments) to
--    prevent catastrophic deletion of historical records when accounts deactivate.
-- 
-- Note: Uses CREATE TABLE IF NOT EXISTS. Does not drop or overwrite live data.
-- =============================================================================

-- Optional database creation (uncomment if creating a fresh database):
-- CREATE DATABASE IF NOT EXISTS `cse_department_task_hub`
--   CHARACTER SET utf8mb4
--   COLLATE utf8mb4_unicode_ci;
-- USE `cse_department_task_hub`;

SET FOREIGN_KEY_CHECKS = 0;

-- -----------------------------------------------------------------------------
-- 1. SYSTEM ROLES TABLE
-- Defines system access permissions: ADMIN, FACULTY, HOD
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `roles` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(50) NOT NULL,
    `display_name` VARCHAR(100) NOT NULL,
    `description` VARCHAR(255) NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_roles_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 2. USERS TABLE
-- Core authentication identity (admins and faculty members)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `username` VARCHAR(60) NOT NULL,
    `email` VARCHAR(120) NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `full_name` VARCHAR(120) NOT NULL,
    `status` ENUM('active', 'inactive', 'suspended') NOT NULL DEFAULT 'active',
    `last_login_at` DATETIME NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_users_username` (`username`),
    UNIQUE KEY `uq_users_email` (`email`),
    INDEX `idx_users_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 3. USER_ROLES TABLE (Dedicated User-to-System-Role Mapping)
-- Maps users to system access roles (ADMIN, FACULTY, HOD).
-- An ADMIN user only requires a mapping here and does NOT require a faculty profile.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `user_roles` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `role_id` INT UNSIGNED NOT NULL,
    `assigned_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_user_roles` (`user_id`, `role_id`),
    INDEX `idx_user_roles_user` (`user_id`),
    INDEX `idx_user_roles_role` (`role_id`),
    CONSTRAINT `fk_user_roles_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_user_roles_role`
        FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 4. FACULTY_PROFILES TABLE
-- Academic, departmental and professional metadata for faculty members.
-- Only FACULTY and HOD users have a profile; ADMIN users do not require one.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `faculty_profiles` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `employee_id` VARCHAR(50) NOT NULL,
    `designation` VARCHAR(100) NOT NULL,
    `department` VARCHAR(100) NOT NULL DEFAULT 'Computer Science and Engineering',
    `qualification` VARCHAR(150) NULL,
    `specialization` VARCHAR(255) NULL,
    `phone` VARCHAR(25) NULL,
    `office_room` VARCHAR(50) NULL,
    `avatar_path` VARCHAR(255) NULL,
    `joining_date` DATE NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_faculty_profiles_user_id` (`user_id`),
    UNIQUE KEY `uq_faculty_profiles_employee_id` (`employee_id`),
    INDEX `idx_faculty_profiles_designation` (`designation`),
    CONSTRAINT `fk_faculty_profiles_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 5. RESPONSIBILITIES TABLE (Master Dictionary for Faculty Portfolios)
-- Master list of academic responsibilities: Advisor, Exam Coordinator, etc.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `responsibilities` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `code` VARCHAR(50) NOT NULL,
    `display_name` VARCHAR(100) NOT NULL,
    `description` VARCHAR(255) NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_responsibilities_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 6. FACULTY_ROLES TABLE (Faculty Responsibilities Mapping)
-- Maps a faculty member to one or more academic responsibilities.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `faculty_roles` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `faculty_id` INT UNSIGNED NOT NULL,
    `responsibility_id` INT UNSIGNED NOT NULL,
    `academic_year` VARCHAR(20) NULL,
    `assigned_by` INT UNSIGNED NULL,
    `assigned_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_faculty_roles` (`faculty_id`, `responsibility_id`, `academic_year`),
    INDEX `idx_faculty_roles_faculty` (`faculty_id`),
    INDEX `idx_faculty_roles_responsibility` (`responsibility_id`),
    INDEX `idx_faculty_roles_assigned_by` (`assigned_by`),
    CONSTRAINT `fk_faculty_roles_faculty`
        FOREIGN KEY (`faculty_id`) REFERENCES `faculty_profiles` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_faculty_roles_responsibility`
        FOREIGN KEY (`responsibility_id`) REFERENCES `responsibilities` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_faculty_roles_assigned_by`
        FOREIGN KEY (`assigned_by`) REFERENCES `users` (`id`)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 7. TASKS TABLE
-- Departmental tasks, assignments, deadlines, priorities and categories
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `tasks` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `title` VARCHAR(255) NOT NULL,
    `description` LONGTEXT NULL,
    `category` VARCHAR(100) NOT NULL DEFAULT 'General',
    `priority` ENUM('low', 'medium', 'high', 'urgent') NOT NULL DEFAULT 'medium',
    `status` ENUM('draft', 'assigned', 'in_progress', 'under_review', 'completed', 'cancelled') NOT NULL DEFAULT 'assigned',
    `due_date` DATETIME NULL,
    `created_by` INT UNSIGNED NOT NULL,
    `completed_at` DATETIME NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_tasks_status` (`status`),
    INDEX `idx_tasks_priority` (`priority`),
    INDEX `idx_tasks_category` (`category`),
    INDEX `idx_tasks_due_date` (`due_date`),
    INDEX `idx_tasks_created_by` (`created_by`),
    CONSTRAINT `fk_tasks_created_by`
        FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 8. TASK_ASSIGNMENTS TABLE
-- Junction assigning tasks to individual faculty members with acknowledgment state.
-- RESTRICT on users preserves historical assignment records upon account deactivation.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `task_assignments` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `task_id` INT UNSIGNED NOT NULL,
    `assigned_to` INT UNSIGNED NOT NULL,
    `assigned_by` INT UNSIGNED NOT NULL,
    `status` ENUM('pending', 'accepted', 'in_progress', 'completed', 'declined') NOT NULL DEFAULT 'pending',
    `remarks` TEXT NULL,
    `assigned_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `completed_at` DATETIME NULL,
    UNIQUE KEY `uq_task_assignments` (`task_id`, `assigned_to`),
    INDEX `idx_task_assignments_task` (`task_id`),
    INDEX `idx_task_assignments_assigned_to` (`assigned_to`),
    INDEX `idx_task_assignments_assigned_by` (`assigned_by`),
    INDEX `idx_task_assignments_status` (`status`),
    CONSTRAINT `fk_task_assignments_task`
        FOREIGN KEY (`task_id`) REFERENCES `tasks` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_task_assignments_assigned_to`
        FOREIGN KEY (`assigned_to`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_task_assignments_assigned_by`
        FOREIGN KEY (`assigned_by`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 9. TASK_SUBMISSIONS TABLE
-- Submission deliverables referencing individual task_assignments records.
-- Supports revision attempts, distinct submission types, and review statuses.
-- RESTRICT on submitted_by protects historical deliverables and audit integrity.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `task_submissions` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `assignment_id` INT UNSIGNED NOT NULL,
    `task_id` INT UNSIGNED NOT NULL,
    `submitted_by` INT UNSIGNED NOT NULL,
    `attempt_number` INT UNSIGNED NOT NULL DEFAULT 1,
    `submission_type` ENUM('COMPLETED', 'PARTIAL', 'NOT_COMPLETED') NOT NULL DEFAULT 'COMPLETED',
    `completion_description` LONGTEXT NULL,
    `partial_work_explanation` TEXT NULL,
    `non_completion_reason` TEXT NULL,
    `review_status` ENUM('PENDING_REVIEW', 'APPROVED', 'REVISION_REQUIRED') NOT NULL DEFAULT 'PENDING_REVIEW',
    `reviewed_by` INT UNSIGNED NULL,
    `reviewed_at` DATETIME NULL,
    `review_feedback` TEXT NULL,
    `submitted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_task_submissions_assignment` (`assignment_id`),
    INDEX `idx_task_submissions_task` (`task_id`),
    INDEX `idx_task_submissions_submitted_by` (`submitted_by`),
    INDEX `idx_task_submissions_review_status` (`review_status`),
    INDEX `idx_task_submissions_type` (`submission_type`),
    INDEX `idx_task_submissions_attempt` (`assignment_id`, `attempt_number`),
    CONSTRAINT `fk_task_submissions_assignment`
        FOREIGN KEY (`assignment_id`) REFERENCES `task_assignments` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_task_submissions_task`
        FOREIGN KEY (`task_id`) REFERENCES `tasks` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_task_submissions_submitted_by`
        FOREIGN KEY (`submitted_by`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_task_submissions_reviewed_by`
        FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 10. TASK_ATTACHMENTS TABLE
-- Supporting documents, deliverables, and evidence files.
-- RESTRICT on uploaded_by preserves historical file audit trails.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `task_attachments` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `task_id` INT UNSIGNED NOT NULL,
    `submission_id` INT UNSIGNED NULL,
    `uploaded_by` INT UNSIGNED NOT NULL,
    `file_name` VARCHAR(255) NOT NULL,
    `original_name` VARCHAR(255) NOT NULL,
    `file_path` VARCHAR(500) NOT NULL,
    `file_size` BIGINT UNSIGNED NOT NULL,
    `mime_type` VARCHAR(100) NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_task_attachments_task` (`task_id`),
    INDEX `idx_task_attachments_submission` (`submission_id`),
    INDEX `idx_task_attachments_uploaded_by` (`uploaded_by`),
    CONSTRAINT `fk_task_attachments_task`
        FOREIGN KEY (`task_id`) REFERENCES `tasks` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_task_attachments_submission`
        FOREIGN KEY (`submission_id`) REFERENCES `task_submissions` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_task_attachments_uploaded_by`
        FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 11. TASK_COMMENTS TABLE
-- Discussion threads, clarifications and remarks on department tasks.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `task_comments` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `task_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `parent_comment_id` INT UNSIGNED NULL,
    `comment_text` TEXT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_task_comments_task` (`task_id`),
    INDEX `idx_task_comments_user` (`user_id`),
    INDEX `idx_task_comments_parent` (`parent_comment_id`),
    CONSTRAINT `fk_task_comments_task`
        FOREIGN KEY (`task_id`) REFERENCES `tasks` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_task_comments_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_task_comments_parent`
        FOREIGN KEY (`parent_comment_id`) REFERENCES `task_comments` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 12. NOTIFICATIONS TABLE
-- Real-time & in-app alerts for tasks, deadlines, reviews and reminders.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `notifications` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `title` VARCHAR(200) NOT NULL,
    `message` TEXT NOT NULL,
    `type` ENUM('task_assigned', 'task_updated', 'submission_received', 'submission_reviewed', 'comment_added', 'reminder', 'system') NOT NULL DEFAULT 'system',
    `entity_type` VARCHAR(50) NULL,
    `entity_id` INT UNSIGNED NULL,
    `is_read` TINYINT(1) NOT NULL DEFAULT 0,
    `read_at` DATETIME NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_notifications_user_read` (`user_id`, `is_read`),
    INDEX `idx_notifications_created_at` (`created_at`),
    CONSTRAINT `fk_notifications_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 13. PERSONAL_REMINDERS TABLE
-- Individual faculty reminders, personal deadlines, and calendar alerts.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `personal_reminders` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `task_id` INT UNSIGNED NULL,
    `title` VARCHAR(255) NOT NULL,
    `note` TEXT NULL,
    `remind_at` DATETIME NOT NULL,
    `status` ENUM('pending', 'completed', 'dismissed') NOT NULL DEFAULT 'pending',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_personal_reminders_user_status` (`user_id`, `status`),
    INDEX `idx_personal_reminders_remind_at` (`remind_at`),
    INDEX `idx_personal_reminders_task` (`task_id`),
    CONSTRAINT `fk_personal_reminders_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_personal_reminders_task`
        FOREIGN KEY (`task_id`) REFERENCES `tasks` (`id`)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 14. ACTIVITY_LOGS TABLE
-- Audit trail tracking departmental actions, edits, status transitions.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `activity_logs` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NULL,
    `action` VARCHAR(100) NOT NULL,
    `entity_type` VARCHAR(50) NOT NULL,
    `entity_id` INT UNSIGNED NULL,
    `details` JSON NULL,
    `ip_address` VARCHAR(45) NULL,
    `user_agent` VARCHAR(255) NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_activity_logs_user` (`user_id`),
    INDEX `idx_activity_logs_action` (`action`),
    INDEX `idx_activity_logs_entity` (`entity_type`, `entity_id`),
    INDEX `idx_activity_logs_created_at` (`created_at`),
    CONSTRAINT `fk_activity_logs_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- -----------------------------------------------------------------------------
-- DEFAULT SEED DATA
-- -----------------------------------------------------------------------------

-- 1. System Access Roles (ADMIN, FACULTY, HOD)
INSERT INTO `roles` (`name`, `display_name`, `description`) VALUES
    ('ADMIN', 'System Administrator', 'System management, user provisioning, global configuration, and security audits'),
    ('FACULTY', 'Faculty Member', 'Personal faculty workspace, assigned task deliverables, reflections, and reminders'),
    ('HOD', 'Head of Department', 'Departmental task delegation, submission review/approval, metrics, and responsibility allocation')
ON DUPLICATE KEY UPDATE `display_name` = VALUES(`display_name`), `description` = VALUES(`description`);

-- 2. Departmental Faculty Responsibilities Master List
INSERT INTO `responsibilities` (`code`, `display_name`, `description`) VALUES
    ('ADVISOR', 'Advisor', 'Student counseling, mentor-mentee academic monitoring, and advising'),
    ('EXAM_COORDINATOR', 'Exam Coordinator', 'Internal assessments, university examinations, hall arrangements, and invigilation duties'),
    ('LAB_INCHARGE', 'Lab In-charge', 'Laboratory equipment maintenance, stock registers, and software license compliance'),
    ('CLASS_INCHARGE', 'Class In-charge', 'Student attendance, parent communication, and class performance tracking'),
    ('PLACEMENT_COORDINATOR', 'Placement Coordinator', 'Student placement drives, internship tracking, and industry interaction'),
    ('TIMETABLE_COORDINATOR', 'Timetable Coordinator', 'Department master timetable, faculty workload allocation, and hall scheduling'),
    ('EVENT_COORDINATOR', 'Event Coordinator', 'Department workshops, guest lectures, symposiums, and hackathons')
ON DUPLICATE KEY UPDATE `display_name` = VALUES(`display_name`), `description` = VALUES(`description`);
