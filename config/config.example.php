<?php
/**
 * CSE Department TaskHub - Environment Configuration Template
 * 
 * INSTRUCTIONS:
 * 1. Copy this file to "config.local.php" in the same directory:
 *    cp config/config.example.php config/config.local.php
 * 2. Fill in your local database credentials and notification settings below.
 * 3. IMPORTANT: "config.local.php" is strictly excluded in .gitignore.
 *    NEVER commit actual passwords, SMTP credentials, or API secret keys to Git.
 */

// -----------------------------------------------------------------------------
// 1. Core Application Environment
// -----------------------------------------------------------------------------
define('APP_ENV', 'development');           // 'development' or 'production'
define('APP_NAME', 'CSEDepartmentTaskHub');
define('APP_SHORT_NAME', 'CSE TaskHub');
define('APP_VERSION', '1.0.0');
define('APP_TIMEZONE', 'Asia/Kolkata');

// Base URLs
define('APP_URL', '/CSEDepartmentTaskHub');                        // Relative web root path
define('APP_BASE_URL', 'http://localhost/CSEDepartmentTaskHub');   // Full absolute URL for emails & SMS links

// -----------------------------------------------------------------------------
// 2. Database Connection (MySQL / MariaDB via PDO)
// -----------------------------------------------------------------------------
define('DB_HOST', '127.0.0.1');
define('DB_PORT', 3306);
define('DB_NAME', 'csedepartmenttaskhub');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');
define('UPLOADS_PATH', dirname(__DIR__) . '/uploads');

// -----------------------------------------------------------------------------
// 3. Email Channel Configuration (SMTP Mailer)
// -----------------------------------------------------------------------------
// MAIL_DRIVER options:
// - 'smtp' : Dispatches live emails via pure PHP socket connection (TLS/SSL).
// - 'mail' : Uses PHP's built-in mail() function.
// - 'log'  : Safe mock mode; logs email contents to uploads/logs/mail.log without sending.
define('MAIL_DRIVER', 'smtp');

// Set to true to attempt real SMTP delivery, or false to log emails locally
define('SMTP_ENABLED', false);

// SMTP Server Details
// Examples:
// - Mailtrap Sandbox : host 'sandbox.smtp.mailtrap.io', port 2525, encryption 'tls'
// - Gmail SMTP      : host 'smtp.gmail.com', port 587, encryption 'tls' (Use App Password)
// - Institutional   : host 'mail.institution.edu', port 587 or 465, encryption 'tls'/'ssl'
// - Local MailHog   : host '127.0.0.1', port 1025, encryption 'none'
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);
define('SMTP_ENCRYPTION', 'tls');             // 'tls', 'ssl', or 'none'
define('SMTP_USER', 'department.cse@institution.edu');
define('SMTP_PASS', 'your-smtp-app-password-here');
define('SMTP_TIMEOUT', 10);                   // Socket timeout in seconds

// Sender Identity
define('SMTP_FROM_EMAIL', 'no-reply@cse-taskhub.institution.edu');
define('SMTP_FROM_NAME', 'CSE Department TaskHub');

// -----------------------------------------------------------------------------
// 4. SMS Channel Configuration (Twilio / MSG91 Gateway)
// -----------------------------------------------------------------------------
// SMS_PROVIDER options:
// - 'twilio' : Dispatches SMS via Twilio REST API
// - 'msg91'  : Dispatches SMS via MSG91 Flow / Transactional API
// - 'log'    : Safe mock mode; logs SMS messages to uploads/logs/sms.log without sending
define('SMS_PROVIDER', 'twilio');

// Set to true to attempt real SMS gateway delivery, or false to log locally
define('SMS_ENABLED', false);

// --- Twilio Settings ---
// Obtain from: https://console.twilio.com/
define('TWILIO_ACCOUNT_SID', 'ACXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXX');
define('TWILIO_AUTH_TOKEN', 'your_twilio_auth_token_here');
define('TWILIO_FROM_NUMBER', '+12025550199'); // Your Twilio phone number (E.164 format)

// --- MSG91 Settings ---
// Obtain from: https://control.msg91.com/
define('MSG91_AUTH_KEY', 'your_msg91_auth_key_here');
define('MSG91_SENDER_ID', 'CSETASK');         // 6-character sender ID approved by DLT
define('MSG91_TEMPLATE_ID', '');              // DLT-registered flow/template ID if required
define('MSG91_ROUTE', '4');                   // 4 = Transactional route
