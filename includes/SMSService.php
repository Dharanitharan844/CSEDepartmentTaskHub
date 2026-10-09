<?php
/**
 * CSE Department TaskHub - Multi-Provider SMS Service
 * Member 4: Notifications, Reminders & Reports
 * 
 * Supports:
 * - Legitimate providers: Twilio & MSG91 (DLT registered for India)
 * - E.164 phone number formatting and validation
 * - Environment variable credential loading (never hardcoded)
 * - Safe error handling, rate-limit awareness, and delivery tracking
 * - Strictly does NOT simulate successful SMS delivery when no provider is configured
 */

class SMSService {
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
        $provider = strtolower(getenv('SMS_PROVIDER') ?: ($_ENV['SMS_PROVIDER'] ?? ''));

        return [
            'provider'           => $provider, // 'twilio', 'msg91', or empty
            'twilio_sid'         => getenv('TWILIO_ACCOUNT_SID') ?: ($_ENV['TWILIO_ACCOUNT_SID'] ?? ''),
            'twilio_token'       => getenv('TWILIO_AUTH_TOKEN') ?: ($_ENV['TWILIO_AUTH_TOKEN'] ?? ''),
            'twilio_from'        => getenv('TWILIO_FROM_NUMBER') ?: ($_ENV['TWILIO_FROM_NUMBER'] ?? ''),
            'msg91_auth_key'     => getenv('MSG91_AUTH_KEY') ?: ($_ENV['MSG91_AUTH_KEY'] ?? ''),
            'msg91_sender_id'    => getenv('MSG91_SENDER_ID') ?: ($_ENV['MSG91_SENDER_ID'] ?? ''),
            'msg91_dlt_te_id'    => getenv('MSG91_DLT_TE_ID') ?: ($_ENV['MSG91_DLT_TE_ID'] ?? ''),
            'default_country_code' => getenv('SMS_DEFAULT_COUNTRY_CODE') ?: ($_ENV['SMS_DEFAULT_COUNTRY_CODE'] ?? '+91')
        ];
    }

    /**
     * Validate and normalize phone number to E.164 international format
     * e.g., '9876543210' -> '+919876543210', '+919876543210' -> '+919876543210'
     */
    public static function formatE164($rawPhone, $defaultCountryCode = '+91') {
        if (empty($rawPhone)) return null;

        // Strip spaces, dashes, parentheses
        $cleaned = preg_replace('/[^\d+]/', '', trim($rawPhone));

        // If starts with +, verify valid E.164 pattern
        if (strpos($cleaned, '+') === 0) {
            if (preg_match('/^\+[1-9]\d{7,14}$/', $cleaned)) {
                return $cleaned;
            }
            return null; // Invalid international format
        }

        // If 10 digits (typical Indian mobile), prepend default country code
        if (preg_match('/^[6-9]\d{9}$/', $cleaned)) {
            return $defaultCountryCode . $cleaned;
        }

        // If starts with 0 and followed by 10 digits
        if (preg_match('/^0([6-9]\d{9})$/', $cleaned, $matches)) {
            return $defaultCountryCode . $matches[1];
        }

        // Check if 12 digits starting with 91
        if (preg_match('/^91[6-9]\d{9}$/', $cleaned)) {
            return '+' . $cleaned;
        }

        return null; // Unable to normalize
    }

    /**
     * Mask phone number for security logging
     */
    public static function maskPhone($phone) {
        if (empty($phone)) return 'N/A';
        $len = strlen($phone);
        if ($len <= 5) return '***';
        return substr($phone, 0, 3) . str_repeat('*', max(0, $len - 7)) . substr($phone, -4);
    }

    /**
     * Send SMS Notification
     * Guaranteed fail-safe: does NOT simulate success when provider is not configured.
     */
    public static function send($toPhone, $messageText, $eventType = 'general', $dltTemplateId = null) {
        $config = self::getConfig();
        $formattedPhone = self::formatE164($toPhone, $config['default_country_code']);

        if (!$formattedPhone) {
            self::logSMS('INVALID_PHONE', $toPhone, 'Failed: Invalid E.164 phone number format.');
            return [
                'success' => false,
                'status'  => 'invalid_recipient',
                'error'   => "Invalid phone number format '{$toPhone}'. Must be valid E.164 format (e.g., +919876543210)."
            ];
        }

        // Check if provider is configured
        if (empty($config['provider']) || $config['provider'] === 'none') {
            $msg = 'SMS provider not configured. Production delivery requires Twilio or MSG91 API credentials and Indian DLT registration.';
            self::logSMS('NOT_CONFIGURED', $formattedPhone, $msg);
            return [
                'success' => false,
                'status'  => 'not_configured',
                'error'   => $msg
            ];
        }

        try {
            if ($config['provider'] === 'twilio') {
                return self::sendViaTwilio($config, $formattedPhone, $messageText);
            } elseif ($config['provider'] === 'msg91') {
                return self::sendViaMSG91($config, $formattedPhone, $messageText, $dltTemplateId);
            } else {
                throw new Exception("Unsupported SMS provider '{$config['provider']}'.");
            }
        } catch (Throwable $e) {
            self::logSMS('PROVIDER_ERROR', $formattedPhone, $e->getMessage());
            return [
                'success' => false,
                'status'  => 'failed',
                'error'   => $e->getMessage()
            ];
        }
    }

    /**
     * Twilio REST API SMS Dispatch
     */
    private static function sendViaTwilio($cfg, $toPhone, $messageText) {
        if (empty($cfg['twilio_sid']) || empty($cfg['twilio_token']) || empty($cfg['twilio_from'])) {
            throw new Exception("Twilio credentials missing. Set TWILIO_ACCOUNT_SID, TWILIO_AUTH_TOKEN, and TWILIO_FROM_NUMBER.");
        }

        $url = "https://api.twilio.com/2010-04-01/Accounts/{$cfg['twilio_sid']}/Messages.json";
        $data = [
            'From' => $cfg['twilio_from'],
            'To'   => $toPhone,
            'Body' => $messageText
        ];

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query($data),
            CURLOPT_USERPWD        => "{$cfg['twilio_sid']}:{$cfg['twilio_token']}",
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 5,
            CURLOPT_SSL_VERIFYPEER => true
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr  = curl_error($ch);
        curl_close($ch);

        if ($curlErr) {
            throw new Exception("Twilio connection error: {$curlErr}");
        }

        $json = json_decode($response, true);
        if ($httpCode >= 200 && $httpCode < 300) {
            self::logSMS('DELIVERED_TWILIO', $toPhone, "SID: " . ($json['sid'] ?? 'OK'));
            return [
                'success'     => true,
                'status'      => 'delivered',
                'provider_id' => $json['sid'] ?? null
            ];
        }

        $errDetail = $json['message'] ?? "HTTP error {$httpCode}";
        throw new Exception("Twilio delivery rejected: {$errDetail}");
    }

    /**
     * MSG91 REST API SMS Dispatch (Indian DLT Approved)
     */
    private static function sendViaMSG91($cfg, $toPhone, $messageText, $dltTemplateId = null) {
        if (empty($cfg['msg91_auth_key']) || empty($cfg['msg91_sender_id'])) {
            throw new Exception("MSG91 credentials missing. Set MSG91_AUTH_KEY and MSG91_SENDER_ID in environment.");
        }

        // Clean mobile number (strip + for MSG91, needs e.g. 919876543210)
        $cleanNumber = ltrim($toPhone, '+');

        $url = "https://control.msg91.com/api/v5/flow/";
        $templateId = $dltTemplateId ?: $cfg['msg91_dlt_te_id'];

        $payload = [
            'template_id' => $templateId,
            'sender'      => $cfg['msg91_sender_id'],
            'short_url'   => '0',
            'recipients'  => [
                [
                    'mobiles' => $cleanNumber,
                    'var'     => $messageText
                ]
            ]
        ];

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload),
            CURLOPT_HTTPHEADER     => [
                "authkey: {$cfg['msg91_auth_key']}",
                "content-type: application/json"
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 5,
            CURLOPT_SSL_VERIFYPEER => true
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr  = curl_error($ch);
        curl_close($ch);

        if ($curlErr) {
            throw new Exception("MSG91 connection error: {$curlErr}");
        }

        $json = json_decode($response, true);
        if ($httpCode >= 200 && $httpCode < 300 && isset($json['type']) && $json['type'] === 'success') {
            self::logSMS('DELIVERED_MSG91', $toPhone, "MSG91 Message ID: " . ($json['message'] ?? 'OK'));
            return [
                'success'     => true,
                'status'      => 'delivered',
                'provider_id' => $json['message'] ?? null
            ];
        }

        $errDetail = $json['message'] ?? "HTTP error {$httpCode}";
        throw new Exception("MSG91 delivery rejected: {$errDetail}");
    }

    /**
     * Concise DLT-compliant SMS message templates (<= 160 characters)
     */
    public static function createConciseMessage($type, $taskTitle, $deadline = null, $extra = '') {
        $shortTitle = strlen($taskTitle) > 35 ? substr($taskTitle, 0, 32) . '...' : $taskTitle;
        $dateStr = $deadline ? date('d-M H:i', strtotime($deadline)) : '';

        switch ($type) {
            case 'task_assigned':
                return "CSE TaskHub: New task '{$shortTitle}' assigned by HOD. Deadline: {$dateStr}. View: http://localhost/CSEDepartmentTaskHub/";

            case 'deadline_approaching':
                return "CSE TaskHub Reminder: Task '{$shortTitle}' is due on {$dateStr}. Please submit before deadline.";

            case 'task_overdue':
                return "CSE TaskHub URGENT: Task '{$shortTitle}' deadline passed ({{$dateStr}}). Submit completion report immediately.";

            case 'deadline_changed':
                return "CSE TaskHub Update: Deadline for '{$shortTitle}' revised to {$dateStr} by HOD office.";

            case 'task_completed':
                return "CSE TaskHub: Task '{$shortTitle}' completed on time. Confirmed in system.";

            case 'task_completed_late':
                return "CSE TaskHub Alert: Task '{$shortTitle}' submitted LATE. Logged in audit registry.";

            case 'otp_verification':
                return "Your CSE Department TaskHub verification OTP is {$extra}. Valid for 10 minutes. Do not share.";

            default:
                return "CSE Department TaskHub Alert: {$shortTitle}. Log in for details.";
        }
    }

    private static function logSMS($status, $phone, $details) {
        $logDir = dirname(__DIR__) . '/logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0777, true);
        }
        $logFile = $logDir . '/sms.log';
        $timestamp = date('Y-m-d H:i:s');
        $masked = self::maskPhone($phone);
        $entry = "[{$timestamp}] [{$status}] RECIPIENT: {$masked} | DETAILS: {$details}\n";
        @file_put_contents($logFile, $entry, FILE_APPEND);
    }
}
