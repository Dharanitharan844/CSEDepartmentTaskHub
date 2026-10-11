<?php
/**
 * CSE Department TaskHub - Configurable SMS Gateway Adapter
 * 
 * PHP version 8.2+
 * Supports Twilio and MSG91 adapters with phone normalization,
 * safe logging mode, and non-blocking failure recovery.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/config.php';

class SmsGateway
{
    private string $provider;
    private bool $enabled;
    private string $twilioSid;
    private string $twilioToken;
    private string $twilioFrom;
    private string $msg91AuthKey;
    private string $msg91Sender;
    private string $msg91TemplateId;
    private string $msg91Route;

    public function __construct(array $config = [])
    {
        $this->provider        = strtolower($config['provider'] ?? (defined('SMS_PROVIDER') ? SMS_PROVIDER : 'twilio'));
        $this->enabled         = (bool)($config['enabled'] ?? (defined('SMS_ENABLED') ? SMS_ENABLED : false));
        $this->twilioSid       = $config['twilio_sid'] ?? (defined('TWILIO_ACCOUNT_SID') ? TWILIO_ACCOUNT_SID : '');
        $this->twilioToken     = $config['twilio_token'] ?? (defined('TWILIO_AUTH_TOKEN') ? TWILIO_AUTH_TOKEN : '');
        $this->twilioFrom      = $config['twilio_from'] ?? (defined('TWILIO_FROM_NUMBER') ? TWILIO_FROM_NUMBER : '');
        $this->msg91AuthKey    = $config['msg91_key'] ?? (defined('MSG91_AUTH_KEY') ? MSG91_AUTH_KEY : '');
        $this->msg91Sender     = $config['msg91_sender'] ?? (defined('MSG91_SENDER_ID') ? MSG91_SENDER_ID : 'CSETASK');
        $this->msg91TemplateId = $config['msg91_template'] ?? (defined('MSG91_TEMPLATE_ID') ? MSG91_TEMPLATE_ID : '');
        $this->msg91Route      = (string)($config['msg91_route'] ?? (defined('MSG91_ROUTE') ? MSG91_ROUTE : '4'));
    }

    /**
     * Dispatch an SMS message to a mobile number
     * 
     * @return array{success: bool, provider: string, recipient: string, error: ?string}
     */
    public function send(string $toPhone, string $message): array
    {
        $normalizedPhone = $this->normalizePhoneNumber($toPhone);
        if ($normalizedPhone === '') {
            return [
                'success'   => false,
                'provider'  => $this->provider,
                'recipient' => $toPhone,
                'error'     => 'Invalid or empty recipient phone number.'
            ];
        }

        // Clean message text: remove extraneous whitespace and limit length
        $message = trim(preg_replace('/\s+/', ' ', $message));
        if (mb_strlen($message) > 480) {
            $message = mb_substr($message, 0, 477) . '...';
        }

        // 1. If SMS sending is disabled or in log mode, safely record to local log file
        if (!$this->enabled || $this->provider === 'log') {
            $this->logSmsLocally($normalizedPhone, $message);
            return [
                'success'   => true,
                'provider'  => 'log',
                'recipient' => $normalizedPhone,
                'error'     => null
            ];
        }

        // 2. Twilio Gateway Dispatch
        if ($this->provider === 'twilio') {
            return $this->sendViaTwilio($normalizedPhone, $message);
        }

        // 3. MSG91 Gateway Dispatch
        if ($this->provider === 'msg91') {
            return $this->sendViaMsg91($normalizedPhone, $message);
        }

        // Unknown provider fallback
        return [
            'success'   => false,
            'provider'  => $this->provider,
            'recipient' => $normalizedPhone,
            'error'     => "Unsupported SMS provider '{$this->provider}' configured."
        ];
    }

    /**
     * Dispatches SMS via Twilio REST API
     */
    private function sendViaTwilio(string $toPhone, string $message): array
    {
        if (empty($this->twilioSid) || empty($this->twilioToken) || empty($this->twilioFrom)) {
            $err = 'Twilio credentials (Account SID, Auth Token, or From Number) are not configured.';
            $this->logSmsLocally($toPhone, $message . ' [TWILIO_NOT_CONFIGURED]');
            return [
                'success'   => false,
                'provider'  => 'twilio',
                'recipient' => $toPhone,
                'error'     => $err
            ];
        }

        $endpoint = sprintf('https://api.twilio.com/2010-04-01/Accounts/%s/Messages.json', $this->twilioSid);
        $postData = [
            'To'   => $toPhone,
            'From' => $this->twilioFrom,
            'Body' => $message
        ];

        try {
            $response = $this->executeHttpRequest(
                $endpoint,
                'POST',
                $postData,
                [
                    'Authorization: Basic ' . base64_encode($this->twilioSid . ':' . $this->twilioToken)
                ]
            );

            $status = $response['status'];
            $body   = $response['body'];
            $json   = json_decode($body, true);

            if ($status >= 200 && $status < 300 && !empty($json['sid'])) {
                return [
                    'success'   => true,
                    'provider'  => 'twilio',
                    'recipient' => $toPhone,
                    'error'     => null
                ];
            }

            $errorMessage = $json['message'] ?? "Twilio HTTP response {$status}";
            $safeError = $this->sanitizeError($errorMessage);
            error_log("[CSEDepartmentTaskHub SMS] Twilio API error for {$toPhone}: {$safeError}");

            return [
                'success'   => false,
                'provider'  => 'twilio',
                'recipient' => $toPhone,
                'error'     => $safeError
            ];

        } catch (Throwable $e) {
            $safeError = $this->sanitizeError($e->getMessage());
            error_log("[CSEDepartmentTaskHub SMS] Twilio request failure for {$toPhone}: {$safeError}");
            return [
                'success'   => false,
                'provider'  => 'twilio',
                'recipient' => $toPhone,
                'error'     => $safeError
            ];
        }
    }

    /**
     * Dispatches SMS via MSG91 API
     */
    private function sendViaMsg91(string $toPhone, string $message): array
    {
        if (empty($this->msg91AuthKey)) {
            $err = 'MSG91 Auth Key is not configured.';
            $this->logSmsLocally($toPhone, $message . ' [MSG91_NOT_CONFIGURED]');
            return [
                'success'   => false,
                'provider'  => 'msg91',
                'recipient' => $toPhone,
                'error'     => $err
            ];
        }

        // Clean phone for Indian national or international numbers
        $cleanDigits = preg_replace('/[^\d]/', '', $toPhone);

        $endpoint = 'https://api.msg91.com/api/v2/sendsms';
        $payload = [
            'sender' => $this->msg91Sender,
            'route'  => $this->msg91Route,
            'sms'    => [
                [
                    'message' => $message,
                    'to'      => [$cleanDigits]
                ]
            ]
        ];

        try {
            $response = $this->executeHttpRequest(
                $endpoint,
                'POST',
                json_encode($payload),
                [
                    'authkey: ' . $this->msg91AuthKey,
                    'Content-Type: application/json'
                ]
            );

            $status = $response['status'];
            $body   = $response['body'];
            $json   = json_decode($body, true);

            if ($status >= 200 && $status < 300 && (isset($json['type']) && $json['type'] === 'success')) {
                return [
                    'success'   => true,
                    'provider'  => 'msg91',
                    'recipient' => $toPhone,
                    'error'     => null
                ];
            }

            $errorMessage = $json['message'] ?? "MSG91 HTTP {$status}: {$body}";
            $safeError = $this->sanitizeError($errorMessage);
            error_log("[CSEDepartmentTaskHub SMS] MSG91 error for {$toPhone}: {$safeError}");

            return [
                'success'   => false,
                'provider'  => 'msg91',
                'recipient' => $toPhone,
                'error'     => $safeError
            ];

        } catch (Throwable $e) {
            $safeError = $this->sanitizeError($e->getMessage());
            error_log("[CSEDepartmentTaskHub SMS] MSG91 request failure for {$toPhone}: {$safeError}");
            return [
                'success'   => false,
                'provider'  => 'msg91',
                'recipient' => $toPhone,
                'error'     => $safeError
            ];
        }
    }

    /**
     * Normalizes phone number into standard international format (+91...)
     */
    private function normalizePhoneNumber(string $phone): string
    {
        $phone = trim($phone);
        if ($phone === '') {
            return '';
        }

        // Preserve leading +
        $hasPlus = str_starts_with($phone, '+');
        $digits = preg_replace('/[^\d]/', '', $phone);

        if ($digits === '') {
            return '';
        }

        if ($hasPlus) {
            return '+' . $digits;
        }

        // Standard Indian 10-digit mobile number prefix
        if (strlen($digits) === 10) {
            return '+91' . $digits;
        }

        return '+' . $digits;
    }

    /**
     * Safely logs SMS messages to uploads/logs/sms.log without exposure
     */
    private function logSmsLocally(string $toPhone, string $message): void
    {
        $logDir = dirname(__DIR__) . '/uploads/logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0755, true);
        }

        $logFile = $logDir . '/sms.log';
        $timestamp = date('Y-m-d H:i:s');
        $entry = sprintf(
            "[%s] [SMS_DISPATCH_LOG] TO: %s | PROVIDER: %s | MSG: %s\n",
            $timestamp,
            $toPhone,
            $this->provider,
            $message
        );

        @file_put_contents($logFile, $entry, FILE_APPEND | LOCK_EX);
    }

    /**
     * Helper for robust HTTP requests using cURL with stream context fallback
     */
    private function executeHttpRequest(string $url, string $method, array|string $data, array $headers): array
    {
        if (function_exists('curl_init')) {
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 10);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);

            if ($method === 'POST') {
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_POSTFIELDS, is_array($data) ? http_build_query($data) : $data);
            }

            if (!empty($headers)) {
                curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            }

            $body = curl_exec($ch);
            $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $error = curl_error($ch);
            curl_close($ch);

            if ($body === false) {
                throw new RuntimeException("cURL error: {$error}");
            }

            return ['status' => $status, 'body' => (string)$body];
        }

        // Stream context fallback if cURL is absent
        $opts = [
            'http' => [
                'method'  => $method,
                'header'  => implode("\r\n", $headers),
                'content' => is_array($data) ? http_build_query($data) : $data,
                'timeout' => 10,
                'ignore_errors' => true
            ],
            'ssl' => [
                'verify_peer' => false,
                'verify_peer_name' => false
            ]
        ];

        $context = stream_context_create($opts);
        $body = @file_get_contents($url, false, $context);
        $status = 200;
        if (isset($http_response_header[0]) && preg_match('/HTTP\/\d\.\d\s+(\d+)/', $http_response_header[0], $m)) {
            $status = (int)$m[1];
        }

        return ['status' => $status, 'body' => (string)$body];
    }

    /**
     * Masks any secrets before logging
     */
    private function sanitizeError(string $msg): string
    {
        if (!empty($this->twilioToken)) {
            $msg = str_replace($this->twilioToken, '***TWILIO_SECRET***', $msg);
        }
        if (!empty($this->msg91AuthKey)) {
            $msg = str_replace($this->msg91AuthKey, '***MSG91_KEY***', $msg);
        }
        return $msg;
    }
}

/**
 * Functional helper to send an SMS through the configured gateway
 */
function send_sms(string $toPhone, string $message): array
{
    $gateway = new SmsGateway();
    return $gateway->send($toPhone, $message);
}
