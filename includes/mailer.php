<?php
/**
 * CSE Department TaskHub - Configurable SMTP Mailer Adapter
 * 
 * PHP version 8.2+
 * Pure PHP socket-based SMTP client supporting STARTTLS, SSL, and AUTH LOGIN.
 * Zero external Composer dependencies.
 * Includes fallback to PHP mail() and safe offline logging mode.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/config.php';

class SmtpMailer
{
    private string $host;
    private int $port;
    private string $encryption;
    private string $user;
    private string $pass;
    private int $timeout;
    private string $fromEmail;
    private string $fromName;
    private string $driver;
    private bool $enabled;

    public function __construct(array $config = [])
    {
        $this->host       = $config['host']       ?? (defined('SMTP_HOST') ? SMTP_HOST : 'smtp.gmail.com');
        $this->port       = (int)($config['port'] ?? (defined('SMTP_PORT') ? SMTP_PORT : 587));
        $this->encryption = strtolower($config['encryption'] ?? (defined('SMTP_ENCRYPTION') ? SMTP_ENCRYPTION : 'tls'));
        
        $rawUser = $config['user'] ?? (defined('SMTP_USER') ? SMTP_USER : '');
        $rawPass = $config['pass'] ?? (defined('SMTP_PASS') ? SMTP_PASS : '');
        $this->user = trim((string)$rawUser);
        // Automatically strip spaces from App Passwords (e.g., Google displays 16-char passwords as "xxxx xxxx xxxx xxxx")
        $this->pass = str_replace(' ', '', (string)$rawPass);
        
        $this->timeout = (int)($config['timeout'] ?? (defined('SMTP_TIMEOUT') ? SMTP_TIMEOUT : 15));
        
        $fromEmail = $config['from_email'] ?? (defined('SMTP_FROM_EMAIL') ? SMTP_FROM_EMAIL : '');
        if (empty($fromEmail) || $fromEmail === 'no-reply@cse-taskhub.institution.edu') {
            if (!empty($this->user) && filter_var($this->user, FILTER_VALIDATE_EMAIL)) {
                $fromEmail = $this->user;
            } else {
                $fromEmail = 'no-reply@cse-taskhub.institution.edu';
            }
        }
        $this->fromEmail  = $fromEmail;
        $this->fromName   = $config['from_name']  ?? (defined('SMTP_FROM_NAME') ? SMTP_FROM_NAME : 'CSE Department TaskHub');
        $this->driver     = strtolower($config['driver'] ?? (defined('MAIL_DRIVER') ? MAIL_DRIVER : 'smtp'));
        $this->enabled    = (bool)($config['enabled'] ?? (defined('SMTP_ENABLED') ? SMTP_ENABLED : false));
    }

    /**
     * Dispatch an email to a recipient
     * 
     * @return array{success: bool, driver: string, recipient: string, error: ?string}
     */
    public function send(string $toEmail, string $toName, string $subject, string $htmlBody, string $textBody = ''): array
    {
        $toEmail = trim($toEmail);
        if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            return [
                'success'   => false,
                'driver'    => $this->driver,
                'recipient' => $toEmail,
                'error'     => 'Invalid recipient email address format.'
            ];
        }

        // If plaintext is not provided, generate a clean strip of HTML
        if (trim($textBody) === '') {
            $textBody = strip_tags(preg_replace('/<br\s*\/?>/i', "\n", $htmlBody));
        }

        // 1. If mail sending is disabled or in log mode, record to safe local log
        if (!$this->enabled || $this->driver === 'log') {
            $this->logEmailLocally($toEmail, $toName, $subject, $textBody);
            return [
                'success'   => true,
                'driver'    => 'log',
                'recipient' => $toEmail,
                'error'     => null
            ];
        }

        // 2. Built-in PHP mail() fallback
        if ($this->driver === 'mail') {
            return $this->sendViaPhpMail($toEmail, $toName, $subject, $htmlBody, $textBody);
        }

        // 3. Live SMTP Socket Delivery
        return $this->sendViaSmtpSocket($toEmail, $toName, $subject, $htmlBody, $textBody);
    }

    /**
     * Dispatches mail using native stream socket connection to SMTP server
     */
    private function sendViaSmtpSocket(string $toEmail, string $toName, string $subject, string $htmlBody, string $textBody): array
    {
        $socket = null;
        try {
            $context = stream_context_create([
                'ssl' => [
                    'peer_name'         => $this->host,
                    'verify_peer'       => false,
                    'verify_peer_name'  => false,
                    'allow_self_signed' => true
                ]
            ]);

            $connectTargets = [$this->host];
            $ipv4Addresses = @gethostbynamel($this->host);
            if (is_array($ipv4Addresses)) {
                foreach ($ipv4Addresses as $ip) {
                    if ($ip !== $this->host) {
                        $connectTargets[] = $ip;
                    }
                }
            }

            $connectTimeout = min(6.0, (float)$this->timeout);
            $errno = 0;
            $errstr = '';
            $socket = null;

            foreach ($connectTargets as $targetHost) {
                $prefix = ($this->encryption === 'ssl') ? 'ssl://' : 'tcp://';
                $targetUrl = $prefix . $targetHost . ':' . $this->port;
                $socket = @stream_socket_client(
                    $targetUrl,
                    $errno,
                    $errstr,
                    $connectTimeout,
                    STREAM_CLIENT_CONNECT,
                    $context
                );
                if ($socket) {
                    break;
                }
            }

            if (!$socket) {
                $connErr = "Could not connect to SMTP server {$this->host}:{$this->port} ({$errstr})";
                $this->logDiagnostic('SMTP_CONNECT_FAIL', $connErr, ['host' => $this->host, 'port' => (string)$this->port, 'errno' => (string)$errno]);
                throw new RuntimeException($connErr);
            }

            stream_set_timeout($socket, $this->timeout);

            // Read banner
            $banner = $this->readResponse($socket);
            if (!str_starts_with($banner, '220')) {
                $bannerErr = "Unexpected SMTP greeting banner: {$banner}";
                $this->logDiagnostic('SMTP_REJECT', $bannerErr, ['step' => 'BANNER']);
                throw new RuntimeException($bannerErr);
            }

            // EHLO
            $clientHost = gethostname() ?: 'localhost';
            $this->sendCommand($socket, "EHLO {$clientHost}");
            $ehloResponse = $this->readResponse($socket);

            // STARTTLS if configured
            if ($this->encryption === 'tls') {
                $this->sendCommand($socket, "STARTTLS");
                $starttlsResp = $this->readResponse($socket);
                if (!str_starts_with($starttlsResp, '220')) {
                    $starttlsErr = "STARTTLS command rejected: {$starttlsResp}";
                    $this->logDiagnostic('SMTP_REJECT', $starttlsErr, ['step' => 'STARTTLS']);
                    throw new RuntimeException($starttlsErr);
                }

                $cryptoMethod = STREAM_CRYPTO_METHOD_TLS_CLIENT;
                if (defined('STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT')) {
                    $cryptoMethod |= STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
                }
                if (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT')) {
                    $cryptoMethod |= STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;
                }

                $cryptoSuccess = @stream_socket_enable_crypto($socket, true, $cryptoMethod);
                if (!$cryptoSuccess) {
                    $cryptoErr = "TLS handshake negotiation failed with {$this->host}";
                    $this->logDiagnostic('SMTP_CONNECT_FAIL', $cryptoErr, ['step' => 'TLS_HANDSHAKE']);
                    throw new RuntimeException($cryptoErr);
                }

                // Re-issue EHLO over encrypted socket
                $this->sendCommand($socket, "EHLO {$clientHost}");
                $this->readResponse($socket);
            }

            // AUTH LOGIN if credentials provided
            if (!empty($this->user)) {
                $this->sendCommand($socket, "AUTH LOGIN");
                $authPrompt1 = $this->readResponse($socket);
                if (!str_starts_with($authPrompt1, '334')) {
                    $authErr1 = "AUTH LOGIN not accepted: {$authPrompt1}";
                    $this->logDiagnostic('SMTP_AUTH_FAIL', $authErr1, ['step' => 'AUTH_LOGIN']);
                    throw new RuntimeException($authErr1);
                }

                $this->sendCommand($socket, base64_encode($this->user));
                $authPrompt2 = $this->readResponse($socket);
                if (!str_starts_with($authPrompt2, '334')) {
                    $authErr2 = "SMTP username rejected: {$authPrompt2}";
                    $this->logDiagnostic('SMTP_AUTH_FAIL', $authErr2, ['step' => 'AUTH_USER']);
                    throw new RuntimeException($authErr2);
                }

                $this->sendCommand($socket, base64_encode($this->pass));
                $authSuccess = $this->readResponse($socket);
                if (!str_starts_with($authSuccess, '235')) {
                    $authErr3 = "SMTP authentication failed (credentials rejected): {$authSuccess}";
                    $this->logDiagnostic('SMTP_AUTH_FAIL', $authErr3, ['step' => 'AUTH_PASS']);
                    throw new RuntimeException($authErr3);
                }
            }

            // MAIL FROM
            $this->sendCommand($socket, "MAIL FROM:<{$this->fromEmail}>");
            $mailFromResp = $this->readResponse($socket);
            if (!str_starts_with($mailFromResp, '250')) {
                $mailFromErr = "MAIL FROM rejected: {$mailFromResp}";
                $this->logDiagnostic('SMTP_REJECT', $mailFromErr, ['step' => 'MAIL_FROM', 'from' => $this->fromEmail]);
                throw new RuntimeException($mailFromErr);
            }

            // RCPT TO
            $this->sendCommand($socket, "RCPT TO:<{$toEmail}>");
            $rcptToResp = $this->readResponse($socket);
            if (!str_starts_with($rcptToResp, '250') && !str_starts_with($rcptToResp, '251')) {
                $rcptErr = "Recipient rejected by SMTP server: {$rcptToResp}";
                $this->logDiagnostic('SMTP_REJECT', $rcptErr, ['step' => 'RCPT_TO', 'to' => $toEmail]);
                throw new RuntimeException($rcptErr);
            }

            // DATA
            $this->sendCommand($socket, "DATA");
            $dataPrompt = $this->readResponse($socket);
            if (!str_starts_with($dataPrompt, '354')) {
                $dataErr = "DATA prompt failed: {$dataPrompt}";
                $this->logDiagnostic('SMTP_REJECT', $dataErr, ['step' => 'DATA']);
                throw new RuntimeException($dataErr);
            }

            // Construct multipart message
            $mimeMessage = $this->buildMimeMessage($toEmail, $toName, $subject, $htmlBody, $textBody);
            // End of message is line with single dot
            $this->sendCommand($socket, $mimeMessage . "\r\n.");
            $dataResult = $this->readResponse($socket);
            if (!str_starts_with($dataResult, '250')) {
                $transErr = "Message transmission rejected: {$dataResult}";
                $this->logDiagnostic('SMTP_REJECT', $transErr, ['step' => 'DATA_PAYLOAD', 'to' => $toEmail]);
                throw new RuntimeException($transErr);
            }

            // Record safe delivery acceptance
            $this->logDiagnostic('SMTP_ACCEPTED', "Message delivery accepted by SMTP server for {$toEmail}: {$dataResult}", [
                'recipient' => $toEmail,
                'response'  => $dataResult
            ]);

            // QUIT
            $this->sendCommand($socket, "QUIT");
            @fclose($socket);

            return [
                'success'   => true,
                'driver'    => 'smtp',
                'recipient' => $toEmail,
                'error'     => null
            ];

        } catch (Throwable $e) {
            if ($socket && is_resource($socket)) {
                @fclose($socket);
            }

            $sanitizedError = $this->sanitizeError($e->getMessage());
            error_log("[CSEDepartmentTaskHub Mailer] SMTP delivery failure to {$toEmail}: {$sanitizedError}");
            $this->logDiagnostic('SMTP_DELIVERY_FAIL', "SMTP delivery failure to {$toEmail}: {$sanitizedError}", ['recipient' => $toEmail]);

            return [
                'success'   => false,
                'driver'    => 'smtp',
                'recipient' => $toEmail,
                'error'     => $sanitizedError
            ];
        }
    }

    /**
     * Fallback delivery via PHP's standard mail() function
     */
    private function sendViaPhpMail(string $toEmail, string $toName, string $subject, string $htmlBody, string $textBody): array
    {
        try {
            $boundary = '=_mb_' . md5((string)microtime(true));
            $headers = [
                'From: ' . $this->encodeHeader($this->fromName) . ' <' . $this->fromEmail . '>',
                'Reply-To: ' . $this->fromEmail,
                'MIME-Version: 1.0',
                'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
                'X-Mailer: CSEDepartmentTaskHub PHP Mailer'
            ];

            $body = "--{$boundary}\r\n" .
                    "Content-Type: text/plain; charset=UTF-8\r\n" .
                    "Content-Transfer-Encoding: base64\r\n\r\n" .
                    chunk_split(base64_encode($textBody)) . "\r\n" .
                    "--{$boundary}\r\n" .
                    "Content-Type: text/html; charset=UTF-8\r\n" .
                    "Content-Transfer-Encoding: base64\r\n\r\n" .
                    chunk_split(base64_encode($htmlBody)) . "\r\n" .
                    "--{$boundary}--";

            $sent = @mail($toEmail, $subject, $body, implode("\r\n", $headers));
            if (!$sent) {
                throw new RuntimeException("PHP mail() function returned false.");
            }

            return [
                'success'   => true,
                'driver'    => 'mail',
                'recipient' => $toEmail,
                'error'     => null
            ];
        } catch (Throwable $e) {
            $sanitized = $this->sanitizeError($e->getMessage());
            error_log("[CSEDepartmentTaskHub Mailer] PHP mail() failure to {$toEmail}: {$sanitized}");
            return [
                'success'   => false,
                'driver'    => 'mail',
                'recipient' => $toEmail,
                'error'     => $sanitized
            ];
        }
    }

    /**
     * Safely logs outbound emails to uploads/logs/mail.log when SMTP is offline or disabled
     */
    private function logEmailLocally(string $toEmail, string $toName, string $subject, string $textBody): void
    {
        $logDir = dirname(__DIR__) . '/uploads/logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0755, true);
        }

        $logFile = $logDir . '/mail.log';
        $timestamp = date('Y-m-d H:i:s');
        $snippet = str_replace(["\r\n", "\n"], ' ', substr($textBody, 0, 140));

        $entry = sprintf(
            "[%s] [EMAIL_DISPATCH_LOG] TO: %s <%s> | SUBJECT: %s | BODY: %s...\n",
            $timestamp,
            $toName,
            $toEmail,
            $subject,
            $snippet
        );

        @file_put_contents($logFile, $entry, FILE_APPEND | LOCK_EX);
    }

    /**
     * Construct complete MIME multipart/alternative payload
     */
    private function buildMimeMessage(string $toEmail, string $toName, string $subject, string $htmlBody, string $textBody): string
    {
        $boundary = '=_part_' . bin2hex(random_bytes(16));
        $date = date('r');

        $headers = [
            'Date: ' . $date,
            'From: ' . $this->encodeHeader($this->fromName) . ' <' . $this->fromEmail . '>',
            'To: ' . $this->encodeHeader($toName) . ' <' . $toEmail . '>',
            'Subject: ' . $this->encodeHeader($subject),
            'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . (gethostname() ?: 'institution.edu') . '>',
            'MIME-Version: 1.0',
            'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
            'X-Mailer: CSEDepartmentTaskHub SMTP/8.2+'
        ];

        $content = implode("\r\n", $headers) . "\r\n\r\n";
        $content .= "This is a multi-part message in MIME format.\r\n\r\n";

        // Plain text part
        $content .= "--{$boundary}\r\n";
        $content .= "Content-Type: text/plain; charset=UTF-8\r\n";
        $content .= "Content-Transfer-Encoding: base64\r\n\r\n";
        $content .= chunk_split(base64_encode($textBody)) . "\r\n";

        // HTML part
        $content .= "--{$boundary}\r\n";
        $content .= "Content-Type: text/html; charset=UTF-8\r\n";
        $content .= "Content-Transfer-Encoding: base64\r\n\r\n";
        $content .= chunk_split(base64_encode($htmlBody)) . "\r\n";

        $content .= "--{$boundary}--";

        return $content;
    }

    private function sendCommand($socket, string $command): void
    {
        fwrite($socket, $command . "\r\n");
    }

    private function readResponse($socket): string
    {
        $response = '';
        while (!feof($socket)) {
            $line = fgets($socket, 512);
            if ($line === false) {
                break;
            }
            $response .= $line;
            // Check if end of response (code followed by space, e.g. "250 ")
            if (isset($line[3]) && $line[3] === ' ') {
                break;
            }
        }
        return trim($response);
    }

    private function encodeHeader(string $text): string
    {
        if (preg_match('/[^\x20-\x7E]/', $text)) {
            return '=?UTF-8?B?' . base64_encode($text) . '?=';
        }
        return $text;
    }

    /**
     * Safely logs SMTP events and diagnostic details to uploads/logs/mail.log.
     * Never logs sensitive passwords or App Passwords.
     */
    private function logDiagnostic(string $type, string $message, array $context = []): void
    {
        $logDir = dirname(__DIR__) . '/uploads/logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0755, true);
        }

        $logFile = $logDir . '/mail.log';
        $timestamp = date('Y-m-d H:i:s');
        $cleanMsg = $this->sanitizeError($message);

        $contextStr = '';
        if (!empty($context)) {
            $parts = [];
            foreach ($context as $k => $v) {
                if (is_scalar($v)) {
                    $parts[] = "{$k}=" . $this->sanitizeError((string)$v);
                }
            }
            if (!empty($parts)) {
                $contextStr = ' | ' . implode(', ', $parts);
            }
        }

        $entry = sprintf("[%s] [%s] %s%s\n", $timestamp, $type, $cleanMsg, $contextStr);
        @file_put_contents($logFile, $entry, FILE_APPEND | LOCK_EX);
    }

    /**
     * Strips any sensitive credentials from error messages before recording
     */
    private function sanitizeError(string $msg): string
    {
        if (!empty($this->pass)) {
            $msg = str_replace($this->pass, '********', $msg);
            $msg = str_replace(urlencode($this->pass), '********', $msg);
            $msg = str_replace(base64_encode($this->pass), '********', $msg);
        }
        if (defined('SMTP_PASS') && !empty(SMTP_PASS)) {
            $msg = str_replace(SMTP_PASS, '********', $msg);
            $rawNoSpace = str_replace(' ', '', SMTP_PASS);
            if (!empty($rawNoSpace)) {
                $msg = str_replace($rawNoSpace, '********', $msg);
            }
        }
        if (!empty($this->user) && strlen($this->user) > 3) {
            $msg = str_replace($this->user, '***USER***', $msg);
        }
        return $msg;
    }
}

/**
 * Functional helper to send an email through the configured SMTP mailer
 */
function send_email(string $toEmail, string $toName, string $subject, string $htmlBody, string $textBody = ''): array
{
    $mailer = new SmtpMailer();
    return $mailer->send($toEmail, $toName, $subject, $htmlBody, $textBody);
}
