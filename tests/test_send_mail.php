<?php
/**
 * CSE Department TaskHub - Interactive Live Email Delivery Test
 * 
 * PHP version 8.2+
 * Tests live email dispatch through Gmail SMTP to verify credentials,
 * STARTTLS handshake, and inbox delivery.
 * 
 * Usage:
 *   php tests/test_send_mail.php [recipient@example.com]
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/mailer.php';

echo "=======================================================\n";
echo "CSEDepartmentTaskHub - Live Email Delivery Test\n";
echo "=======================================================\n\n";

echo "Current Configuration:\n";
echo "  - Driver:       " . MAIL_DRIVER . "\n";
echo "  - SMTP Enabled: " . (SMTP_ENABLED ? 'YES (true)' : 'NO (false - running in local log mode)') . "\n";
echo "  - Host:         " . SMTP_HOST . ":" . SMTP_PORT . "\n";
echo "  - Encryption:   " . SMTP_ENCRYPTION . "\n";
echo "  - From Email:   " . SMTP_FROM_EMAIL . "\n";
echo "  - SMTP User:    " . (empty(SMTP_USER) ? '(Not configured)' : SMTP_USER) . "\n";
echo "  - App Password: " . (empty(SMTP_PASS) ? '(Not configured)' : '******** [CONFIGURED: ' . strlen(str_replace(' ', '', SMTP_PASS)) . ' chars]') . "\n";
echo "-------------------------------------------------------\n\n";

// Target recipient: Command line argument, or SMTP_USER, or prompt
$targetEmail = $argv[1] ?? (filter_var(SMTP_USER, FILTER_VALIDATE_EMAIL) ? SMTP_USER : null);

if (empty($targetEmail)) {
    echo "Enter destination email to send test verification to: ";
    $handle = fopen("php://stdin", "r");
    $targetEmail = trim((string)fgets($handle));
    fclose($handle);
}

if (!filter_var($targetEmail, FILTER_VALIDATE_EMAIL)) {
    echo "ERROR: Invalid email address format ('{$targetEmail}'). Aborting.\n";
    exit(1);
}

echo "Dispatching test verification email to: {$targetEmail}...\n";

$subject = 'CSE Department TaskHub - Gmail SMTP Verification Test';
$sentTime = date('M d, Y h:i:s A');
$senderEmail = htmlspecialchars(SMTP_FROM_EMAIL, ENT_QUOTES, 'UTF-8');

$html = <<<HTML
<!DOCTYPE html>
<html>
<body style="font-family: Arial, sans-serif; background-color: #f8f9fa; padding: 20px;">
    <div style="max-width: 600px; margin: 0 auto; background: #ffffff; border-radius: 8px; border: 1px solid #dee2e6; overflow: hidden;">
        <div style="background: #1a2238; color: #ffffff; padding: 20px; border-bottom: 3px solid #0d6efd;">
            <h2 style="margin: 0;">CSE Department TaskHub</h2>
            <p style="margin: 5px 0 0; color: #adb5bd; font-size: 13px;">Free Email Notification System Verification</p>
        </div>
        <div style="padding: 25px;">
            <div style="display: inline-block; background: #198754; color: #ffffff; font-size: 12px; font-weight: bold; padding: 4px 10px; border-radius: 4px; text-transform: uppercase;">
                Verification Success
            </div>
            <h3 style="color: #212529; margin-top: 15px;">Gmail SMTP Connected Successfully!</h3>
            <p style="color: #495057; font-size: 15px; line-height: 1.6;">
                This test email confirms that your Gmail SMTP credentials and STARTTLS encryption are working properly for <strong>CSE Department TaskHub</strong>.
            </p>
            <div style="background: #f1f3f5; padding: 15px; border-radius: 6px; font-size: 13px; color: #495057;">
                <strong>Test Timestamp:</strong> {$sentTime}<br>
                <strong>SMTP Host:</strong> smtp.gmail.com:587 (TLS)<br>
                <strong>Sender:</strong> {$senderEmail}
            </div>
            <p style="font-size: 13px; color: #6c757d; margin-top: 20px;">
                All departmental task assignments, deliverable review approvals, and revision requests will now be automatically delivered to faculty inboxes.
            </p>
        </div>
    </div>
</body>
</html>
HTML;

$text = "CSE Department TaskHub - Gmail SMTP Test\n\nVerification Success: Live Gmail SMTP dispatch is functioning properly.\nTimestamp: {$sentTime}\nSender: " . SMTP_FROM_EMAIL . "\n";

$result = send_email($targetEmail, 'Department Member', $subject, $html, $text);

echo "\nResult:\n";
if ($result['success']) {
    if ($result['driver'] === 'smtp') {
        echo "  [SUCCESS] Live email was accepted by Google SMTP servers and delivered to {$targetEmail}!\n";
        echo "  Check your inbox (or spam folder) for the verification message.\n";
    } else {
        echo "  [LOG MODE] SMTP_ENABLED is currently false or driver is 'log'.\n";
        echo "  Email payload was safely logged to uploads/logs/mail.log without sending.\n";
        echo "  To send live emails, set SMTP_ENABLED = true in config/config.local.php.\n";
    }
} else {
    echo "  [FAILED] Delivery failed: " . ($result['error'] ?? 'Unknown error') . "\n";
    echo "\nTroubleshooting Tips:\n";
    echo "  1. Did you turn on 2-Step Verification in Google Account (Security)?\n";
    echo "  2. Did you create a 16-character 'App Password' at https://myaccount.google.com/apppasswords ?\n";
    echo "  3. Ensure SMTP_USER and SMTP_FROM_EMAIL match your Gmail address exactly.\n";
}
echo "=======================================================\n";
