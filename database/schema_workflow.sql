-- ============================================================================
-- CSE Department TaskHub: Additive Workflow & Member 4 Migration Schema
-- Database: csetaskhub_db
-- Compatibility: MySQL 5.7+ / MariaDB 10.3+ / SQLite 3+
-- ============================================================================

-- 1. Faculty / User Registry (Compatible with Member 1 Authentication)
CREATE TABLE IF NOT EXISTS faculty (
    id VARCHAR(50) PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    email VARCHAR(150) NOT NULL,
    phone VARCHAR(20) NULL,
    email_verified TINYINT(1) NOT NULL DEFAULT 0,
    phone_verified TINYINT(1) NOT NULL DEFAULT 0,
    phone_otp_code VARCHAR(10) NULL,
    phone_otp_expires_at DATETIME NULL,
    role VARCHAR(30) NOT NULL DEFAULT 'faculty', -- 'hod', 'faculty', 'admin'
    designation VARCHAR(100) NOT NULL,
    specialization VARCHAR(100) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- 2. Tasks Registry (Agreed Task Status Rules & Member 2 Integration)
CREATE TABLE IF NOT EXISTS tasks (
    id VARCHAR(50) PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    description TEXT,
    assigned_to VARCHAR(50) NOT NULL,
    assigned_by VARCHAR(50) NOT NULL,
    category VARCHAR(100) DEFAULT 'General',
    priority VARCHAR(20) DEFAULT 'medium', -- 'low', 'medium', 'high', 'urgent'
    status VARCHAR(30) NOT NULL DEFAULT 'assigned', -- 'assigned', 'in_progress', 'completed', 'completed_late', 'overdue', 'pending'
    original_deadline DATETIME NOT NULL,
    revised_deadline DATETIME NULL,
    submitted_at DATETIME NULL,
    is_late TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- 3. Task Submissions & Audit Evidence (Member 3 Integration)
CREATE TABLE IF NOT EXISTS task_submissions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    task_id VARCHAR(50) NOT NULL,
    faculty_id VARCHAR(50) NOT NULL,
    submission_notes TEXT,
    file_attachment VARCHAR(255) NULL,
    submitted_at DATETIME NOT NULL,
    is_late TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- 4. Notifications Registry (In-App Channel)
CREATE TABLE IF NOT EXISTS notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id VARCHAR(50) NOT NULL,
    type VARCHAR(50) NOT NULL, -- 'task_assigned', 'deadline_approaching', 'task_overdue', 'task_completed', 'task_completed_late', 'deadline_changed'
    title VARCHAR(255) NOT NULL,
    message TEXT NOT NULL,
    task_id VARCHAR(50) NULL,
    sender VARCHAR(100) DEFAULT 'System',
    priority VARCHAR(20) DEFAULT 'medium',
    action_url VARCHAR(255) NULL,
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    read_at DATETIME NULL,
    email_sent TINYINT(1) NOT NULL DEFAULT 0,
    sms_sent TINYINT(1) NOT NULL DEFAULT 0,
    timestamp DATETIME NOT NULL
);

-- 5. Multi-Channel Delivery Audit Registry (In-App, Email, SMS Tracking)
CREATE TABLE IF NOT EXISTS notification_deliveries (
    id INT AUTO_INCREMENT PRIMARY KEY,
    notification_id INT NULL,
    user_id VARCHAR(50) NOT NULL,
    task_id VARCHAR(50) NULL,
    event_type VARCHAR(50) NOT NULL,
    channel VARCHAR(20) NOT NULL, -- 'in_app', 'email', 'sms'
    recipient_address VARCHAR(150) NULL,
    status VARCHAR(30) NOT NULL, -- 'delivered', 'simulated', 'failed', 'not_configured'
    provider_ref VARCHAR(100) NULL,
    error_message TEXT NULL,
    sent_at DATETIME NOT NULL
);

-- 6. Reminders Registry (Member 4 Reminders)
CREATE TABLE IF NOT EXISTS reminders (
    id VARCHAR(50) PRIMARY KEY,
    user_id VARCHAR(50) NOT NULL,
    title VARCHAR(255) NOT NULL,
    description TEXT,
    due_datetime DATETIME NOT NULL,
    priority VARCHAR(20) DEFAULT 'medium',
    category VARCHAR(100) DEFAULT 'General',
    associated_task VARCHAR(50) NULL,
    repeat_cycle VARCHAR(20) DEFAULT 'none',
    status VARCHAR(20) DEFAULT 'active', -- 'active', 'completed', 'dismissed'
    created_at DATETIME NOT NULL
);

-- Indexes for performance
CREATE INDEX IF NOT EXISTS idx_tasks_assigned_to ON tasks(assigned_to);
CREATE INDEX IF NOT EXISTS idx_tasks_status ON tasks(status);
CREATE INDEX IF NOT EXISTS idx_notifications_user_unread ON notifications(user_id, is_read);
CREATE INDEX IF NOT EXISTS idx_deliveries_user_event ON notification_deliveries(user_id, event_type);
CREATE INDEX IF NOT EXISTS idx_reminders_user ON reminders(user_id, status);

-- Seed Initial Faculty Members with Verified Email and E.164 Phone
INSERT INTO faculty (id, name, email, phone, email_verified, phone_verified, role, designation, specialization) VALUES
('FAC-01', 'Dr. K. Raman', 'hod.cse@institution.edu', '+919840112233', 1, 1, 'hod', 'Professor & HOD', 'Artificial Intelligence'),
('FAC-02', 'Dr. S. Anitha', 'anitha.cse@institution.edu', '+919840223344', 1, 1, 'faculty', 'Associate Professor', 'Cloud Computing & Cyber'),
('FAC-03', 'Prof. M. Vignesh', 'vignesh.cse@institution.edu', '+919840334455', 1, 1, 'faculty', 'Assistant Professor', 'Data Science & Big Data'),
('FAC-04', 'Dr. P. Shalini', 'shalini.cse@institution.edu', '+919840445566', 1, 1, 'faculty', 'Associate Professor', 'Software Engineering'),
('FAC-05', 'Prof. R. Dinesh', 'dinesh.cse@institution.edu', '+919840556677', 1, 1, 'faculty', 'Assistant Professor', 'Computer Networks'),
('FAC-06', 'Dr. V. Meenakshi', 'meenakshi.cse@institution.edu', '+919840667788', 1, 1, 'faculty', 'Professor', 'Machine Learning')
ON DUPLICATE KEY UPDATE name=VALUES(name), phone=VALUES(phone), email_verified=VALUES(email_verified), phone_verified=VALUES(phone_verified);
