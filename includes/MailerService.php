<?php
/**
 * CSE Department TaskHub - Fail-Safe SMTP Mailer Service
 * Member 4: Notifications, Reminders & Reports
 * 
 * Features:
 * - Configured via environment variables (.env / getenv).
 * - Safe failover: SMTP failures log error but NEVER block workflow execution.
 * - Supports native socket SMTP with TLS/SSL as well as PHPMailer if loaded.
 * - Formatted department templates for all workflow notification types.
 */

class MailerService {
    private static function loadEnv() {
        static $loaded = false;
        if ($loaded) return;

        $envFile = dirname(__DIR__) . '/.env';
        if (file_exists($envFile)) {
            $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            foreach ($lines as $line) {
                $line = trim($line);
                if ($line === '' || strpos($line, '#') === 0) continue;
                if (strpos($line, '=') !== false) {
                    list($key, $val) = explode('=', $line, 2);
                    $key = trim($key);
                    $val = trim($val, " \t\n\r\0\x0B\"'");
                    if (!isset($_SERVER[$key]) && !isset($_ENV[$key])) {
                        putenv("$key=$val");
                        $_ENV[$key] = $val;
                        $_SERVER[$key] = $val;
                    }
                }
            }
        }
        $loaded = true;
    }

    public static function getConfig() {
        self::loadEnv();
        return [
            'enabled'    => filter_var(getenv('SMTP_ENABLED') ?: ($_ENV['SMTP_ENABLED'] ?? false), FILTER_VALIDATE_BOOLEAN),
            'host'       => getenv('SMTP_HOST') ?: ($_ENV['SMTP_HOST'] ?? 'localhost'),
            'port'       => (int)(getenv('SMTP_PORT') ?: ($_ENV['SMTP_PORT'] ?? 587)),
            'user'       => getenv('SMTP_USER') ?: ($_ENV['SMTP_USER'] ?? ''),
            'pass'       => getenv('SMTP_PASS') ?: ($_ENV['SMTP_PASS'] ?? ''),
            'encryption' => strtolower(getenv('SMTP_ENCRYPTION') ?: ($_ENV['SMTP_ENCRYPTION'] ?? 'tls')),
            'from_email' => getenv('SMTP_FROM_EMAIL') ?: ($_ENV['SMTP_FROM_EMAIL'] ?? 'taskhub@institution.edu'),
            'from_name'  => getenv('SMTP_FROM_NAME') ?: ($_ENV['SMTP_FROM_NAME'] ?? 'CSE Department TaskHub'),
        ];
    }

    /**
     * Send an email notification safely without breaking workflow.
     */
    public static function send($toEmail, $toName, $subject, $htmlBody, $plainText = '') {
        $config = self::getConfig();

        if (empty($plainText)) {
            $plainText = strip_tags($htmlBody);
        }

        // If SMTP is disabled in config, record in log as simulated delivery and return success
        if (!$config['enabled']) {
            self::logMail("SIMULATED_DELIVERY (SMTP_ENABLED=false)", $toEmail, $subject, "Email delivery simulated successfully.");
            return [
                'success' => true,
                'simulated' => true,
                'message' => 'Simulated delivery (SMTP disabled in .env)'
            ];
        }

        // Attempt delivery via PHPMailer if installed, else fallback to socket SMTP
        try {
            if (class_exists('PHPMailer\PHPMailer\PHPMailer')) {
                return self::sendViaPHPMailer($config, $toEmail, $toName, $subject, $htmlBody, $plainText);
            } else {
                return self::sendViaSocketSMTP($config, $toEmail, $toName, $subject, $htmlBody, $plainText);
            }
        } catch (Throwable $e) {
            // Fail-safe: log error and return graceful failure
            self::logMail("SMTP_ERROR", $toEmail, $subject, $e->getMessage());
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * Native Socket SMTP client implementation (no external dependencies needed)
     */
    private static function sendViaSocketSMTP($cfg, $toEmail, $toName, $subject, $htmlBody, $plainText) {
        $timeout = 5; // fast 5s timeout to avoid blocking requests
        $host = $cfg['host'];
        $port = $cfg['port'];

        $socket = @fsockopen($host, $port, $errno, $errstr, $timeout);
        if (!$socket) {
            throw new Exception("Could not connect to SMTP server {$host}:{$port} ({$errstr})");
        }

        stream_set_timeout($socket, $timeout);
        self::expectResponse($socket, 220);

        fputs($socket, "EHLO " . gethostname() . "\r\n");
        self::expectResponse($socket, 250);

        if ($cfg['encryption'] === 'tls') {
            fputs($socket, "STARTTLS\r\n");
            self::expectResponse($socket, 220);
            if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new Exception("STARTTLS cryptographic handshake failed.");
            }
            fputs($socket, "EHLO " . gethostname() . "\r\n");
            self::expectResponse($socket, 250);
        }

        if (!empty($cfg['user']) && !empty($cfg['pass'])) {
            fputs($socket, "AUTH LOGIN\r\n");
            self::expectResponse($socket, 334);
            fputs($socket, base64_encode($cfg['user']) . "\r\n");
            self::expectResponse($socket, 334);
            fputs($socket, base64_encode($cfg['pass']) . "\r\n");
            self::expectResponse($socket, 235);
        }

        fputs($socket, "MAIL FROM: <{$cfg['from_email']}>\r\n");
        self::expectResponse($socket, 250);

        fputs($socket, "RCPT TO: <{$toEmail}>\r\n");
        self::expectResponse($socket, 250);

        fputs($socket, "DATA\r\n");
        self::expectResponse($socket, 354);

        $boundary = "----=_NextPart_" . md5(uniqid());
        $headers = [
            "MIME-Version: 1.0",
            "From: {$cfg['from_name']} <{$cfg['from_email']}>",
            "To: {$toName} <{$toEmail}>",
            "Subject: {$subject}",
            "Date: " . date('r'),
            "Content-Type: multipart/alternative; boundary=\"{$boundary}\""
        ];

        $message = implode("\r\n", $headers) . "\r\n\r\n";
        $message .= "--{$boundary}\r\n";
        $message .= "Content-Type: text/plain; charset=UTF-8\r\n\r\n";
        $message .= $plainText . "\r\n\r\n";
        $message .= "--{$boundary}\r\n";
        $message .= "Content-Type: text/html; charset=UTF-8\r\n\r\n";
        $message .= $htmlBody . "\r\n\r\n";
        $message .= "--{$boundary}--\r\n";
        $message .= ".\r\n";

        fputs($socket, $message);
        self::expectResponse($socket, 250);

        fputs($socket, "QUIT\r\n");
        fclose($socket);

        self::logMail("DELIVERED_SOCKET", $toEmail, $subject, "Success");
        return ['success' => true];
    }

    private static function expectResponse($socket, $expectedCode) {
        $response = '';
        while ($line = fgets($socket, 515)) {
            $response .= $line;
            if (isset($line[3]) && $line[3] == ' ') break;
        }
        $code = (int)substr($response, 0, 3);
        if ($code !== $expectedCode) {
            throw new Exception("SMTP Expected code {$expectedCode}, received: {$response}");
        }
        return $response;
    }

    private static function sendViaPHPMailer($cfg, $toEmail, $toName, $subject, $htmlBody, $plainText) {
        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
        $mail->isSMTP();
        $mail->Host       = $cfg['host'];
        $mail->Port       = $cfg['port'];
        $mail->SMTPAuth   = !empty($cfg['user']);
        $mail->Username   = $cfg['user'];
        $mail->Password   = $cfg['pass'];
        $mail->Timeout    = 5;

        if ($cfg['encryption'] === 'ssl') {
            $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
        } elseif ($cfg['encryption'] === 'tls') {
            $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        }

        $mail->setFrom($cfg['from_email'], $cfg['from_name']);
        $mail->addAddress($toEmail, $toName);
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $htmlBody;
        $mail->AltBody = $plainText;

        $mail->send();
        self::logMail("DELIVERED_PHPMAILER", $toEmail, $subject, "Success");
        return ['success' => true];
    }

    private static function logMail($status, $to, $subject, $detail) {
        $logDir = dirname(__DIR__) . '/logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0777, true);
        }
        $logFile = $logDir . '/mail.log';
        $timestamp = date('Y-m-d H:i:s');
        $entry = "[{$timestamp}] [{$status}] TO: {$to} | SUBJECT: {$subject} | DETAILS: {$detail}\n";
        @file_put_contents($logFile, $entry, FILE_APPEND);
    }

    /**
     * Notification Template Generator
     */
    public static function createTemplate($type, $recipientName, $taskTitle, $taskId, $deadline, $extra = '') {
        $typeTitles = [
            'task_assigned'         => 'New Task Assignment',
            'deadline_approaching'  => 'Upcoming Deadline Reminder',
            'task_overdue'          => 'Urgent: Task Overdue Alert',
            'task_completed'        => 'Task Successfully Completed',
            'task_completed_late'   => 'Task Completed (Late Submission)',
            'deadline_changed'      => 'Task Deadline Updated'
        ];

        $bannerColors = [
            'task_assigned'         => '#6366f1',
            'deadline_approaching'  => '#f59e0b',
            'task_overdue'          => '#ef4444',
            'task_completed'        => '#10b981',
            'task_completed_late'   => '#eab308',
            'deadline_changed'      => '#0ea5e9'
        ];

        $title = $typeTitles[$type] ?? 'Department Notification';
        $color = $bannerColors[$type] ?? '#6366f1';

        $html = "
        <div style='font-family: Arial, sans-serif; background-color: #f8fafc; padding: 25px;'>
            <div style='max-width: 600px; margin: 0 auto; background: #ffffff; border-radius: 12px; overflow: hidden; border: 1px solid #e2e8f0; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1);'>
                <div style='background-color: {$color}; padding: 20px 25px; color: #ffffff;'>
                    <h2 style='margin: 0; font-size: 1.25rem; font-weight: bold;'>CSE Department TaskHub</h2>
                    <p style='margin: 5px 0 0; font-size: 0.9rem; opacity: 0.9;'>{$title}</p>
                </div>
                <div style='padding: 25px; color: #1e293b; line-height: 1.6;'>
                    <p>Dear <strong>{$recipientName}</strong>,</p>
                    <p style='font-size: 0.95rem;'>This is an official departmental notification regarding your task workflow:</p>
                    
                    <div style='background: #f1f5f9; padding: 15px 20px; border-radius: 8px; margin: 20px 0;'>
                        <div style='font-size: 0.85rem; color: #64748b; font-weight: 600;'>TASK REFERENCE</div>
                        <div style='font-size: 1.05rem; font-weight: bold; color: #0f172a; margin-top: 4px;'>{$taskTitle}</div>
                        <div style='font-size: 0.82rem; color: #475569; margin-top: 4px;'>Task ID: <strong>{$taskId}</strong></div>
                        " . ($deadline ? "<div style='font-size: 0.85rem; color: #dc2626; margin-top: 6px;'>Deadline: <strong>{$deadline}</strong></div>" : "") . "
                    </div>
                    
                    " . (!empty($extra) ? "<p style='font-size: 0.9rem; color: #334155;'>{$extra}</p>" : "") . "
                    
                    <p style='margin-top: 25px; font-size: 0.85rem; color: #64748b;'>
                        You can view all task details and submission files by logging into the department portal at 
                        <a href='http://localhost/CSEDepartmentTaskHub/' style='color: #6366f1; text-decoration: none; font-weight: 600;'>CSE Department TaskHub</a>.
                    </p>
                </div>
                <div style='background: #f8fafc; border-top: 1px solid #e2e8f0; padding: 15px 25px; font-size: 0.75rem; color: #94a3b8; text-align: center;'>
                    This is an automated departmental notification from Anna University CSE Department TaskHub.<br>
                    Please do not reply directly to this email.
                </div>
            </div>
        </div>";

        return [
            'subject' => "[CSE TaskHub] {$title}: {$taskTitle}",
            'html'    => $html
        ];
    }
}
