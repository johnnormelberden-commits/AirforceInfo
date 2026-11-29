<?php

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Method not allowed.');
}

$csrfToken = (string) ($_POST['csrf_token'] ?? '');
if (
    empty($_SESSION['csrf_token']) ||
    $csrfToken === '' ||
    !hash_equals((string) $_SESSION['csrf_token'], $csrfToken)
) {
    header('Location: login.php?error=csrf');
    exit;
}

unset(
    $_SESSION['otp_hash'],
    $_SESSION['otp_expires'],
    $_SESSION['otp_attempts'],
    $_SESSION['otp_user_id'],
    $_SESSION['otp_username'],
    $_SESSION['otp_remember']
);

header('Location: login.php');
exit;
