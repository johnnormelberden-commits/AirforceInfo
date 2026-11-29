<?php

declare(strict_types=1);

$smtpUsername = trim((string) (getenv('SMTP_USERNAME') ?: ''));
$smtpPassword = (string) (getenv('SMTP_PASSWORD') ?: '');
$smtpPassword = preg_replace('/\s+/', '', $smtpPassword) ?? '';
$smtpHost = trim((string) (getenv('SMTP_HOST') ?: 'smtp.gmail.com'));
$smtpPortValue = getenv('SMTP_PORT') ?: '587';
$smtpPort = filter_var(
    $smtpPortValue,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1, 'max_range' => 65535]]
);
$smtpEncryption = strtoupper(trim((string) (getenv('SMTP_ENCRYPTION') ?: 'STARTTLS')));

if ($smtpUsername === '' || $smtpPassword === '' || $smtpHost === '') {
    throw new RuntimeException('SMTP_USERNAME, SMTP_PASSWORD, and SMTP_HOST must be configured.');
}

if ($smtpPort === false) {
    throw new RuntimeException('SMTP_PORT must be a valid port number.');
}

if (!in_array($smtpEncryption, ['STARTTLS', 'SMTPS'], true)) {
    throw new RuntimeException('SMTP_ENCRYPTION must be STARTTLS or SMTPS.');
}

$fromEmail = trim((string) (getenv('MAIL_FROM_EMAIL') ?: $smtpUsername));
if (!filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
    throw new RuntimeException('MAIL_FROM_EMAIL must be a valid email address.');
}

define('SMTP_USERNAME', $smtpUsername);
define('SMTP_PASSWORD', $smtpPassword);
define('SMTP_HOST', $smtpHost);
define('SMTP_PORT', $smtpPort);
define('SMTP_ENCRYPTION', $smtpEncryption);
define('MAIL_FROM_EMAIL', $fromEmail);
define('MAIL_FROM_NAME', (string) (getenv('MAIL_FROM_NAME') ?: 'CMO Information System'));
