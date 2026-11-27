<?php
declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;

require_once __DIR__ . '/vendor/autoload.php';

function password_reset_mail_settings(): array
{
    $settings = [
        'host' => trim((string) getenv('WORKBOARD_SMTP_HOST')),
        'port' => (int) getenv('WORKBOARD_SMTP_PORT'),
        'username' => (string) getenv('WORKBOARD_SMTP_USERNAME'),
        'password' => (string) getenv('WORKBOARD_SMTP_PASSWORD'),
        'encryption' => strtolower(trim((string) getenv('WORKBOARD_SMTP_ENCRYPTION'))),
        'from_address' => trim((string) getenv('WORKBOARD_MAIL_FROM_ADDRESS')),
        'from_name' => trim((string) getenv('WORKBOARD_MAIL_FROM_NAME')),
        'base_url' => rtrim(trim((string) getenv('WORKBOARD_BASE_URL')), '/'),
    ];

    foreach ($settings as $key => $value) {
        if ($value === '' || ($key === 'port' && $value < 1)) {
            throw new RuntimeException('Password-reset email settings are incomplete.');
        }
    }

    if (
        $settings['port'] > 65535
        || !in_array($settings['encryption'], ['tls', 'ssl'], true)
        || !filter_var($settings['from_address'], FILTER_VALIDATE_EMAIL)
    ) {
        throw new RuntimeException('Password-reset email settings are invalid.');
    }

    $baseUrlParts = parse_url($settings['base_url']);
    if (
        filter_var($settings['base_url'], FILTER_VALIDATE_URL) === false
        || !is_array($baseUrlParts)
        || !isset($baseUrlParts['scheme'], $baseUrlParts['host'])
        || !in_array(strtolower($baseUrlParts['scheme']), ['http', 'https'], true)
        || isset($baseUrlParts['user'])
        || isset($baseUrlParts['pass'])
        || isset($baseUrlParts['query'])
        || isset($baseUrlParts['fragment'])
    ) {
        throw new RuntimeException('The password-reset base URL is invalid.');
    }

    return $settings;
}

function send_password_reset_email(string $recipient, string $resetLink, array $settings): void
{
    $mail = new PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = $settings['host'];
    $mail->SMTPAuth = true;
    $mail->Username = $settings['username'];
    $mail->Password = $settings['password'];
    $mail->Port = $settings['port'];
    $mail->SMTPSecure = $settings['encryption'] === 'ssl'
        ? PHPMailer::ENCRYPTION_SMTPS
        : PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Timeout = 15;
    $mail->CharSet = PHPMailer::CHARSET_UTF8;
    $mail->setFrom($settings['from_address'], $settings['from_name']);
    $mail->addAddress($recipient);
    $mail->isHTML(true);
    $mail->Subject = 'Reset your WorkBoard password';
    $escapedLink = htmlspecialchars($resetLink, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $mail->Body = '<p>We received a request to reset your WorkBoard password.</p>'
        . '<p><a href="' . $escapedLink . '">Reset your password</a></p>'
        . '<p>This link expires in 15 minutes and can be used once. If you did not request this, ignore this email.</p>';
    $mail->AltBody = "We received a request to reset your WorkBoard password.\n\n"
        . "Reset your password using this link: {$resetLink}\n\n"
        . 'This link expires in 15 minutes and can be used once. If you did not request this, ignore this email.';
    $mail->send();
}
