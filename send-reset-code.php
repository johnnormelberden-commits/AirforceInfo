<?php

declare(strict_types=1);

$isHttps = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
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
    header('Location: forgot-password.php?error=csrf');
    exit;
}

$email = strtolower(trim((string) ($_POST['email'] ?? '')));
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    header('Location: reset-password.php?sent=1');
    exit;
}

// Limit repeated code requests in this browser session.
if (!empty($_SESSION['reset_last_sent']) && time() - (int) $_SESSION['reset_last_sent'] < 60) {
    header('Location: reset-password.php?sent=1&wait=1');
    exit;
}

unset(
    $_SESSION['reset_code_hash'],
    $_SESSION['reset_expires'],
    $_SESSION['reset_attempts'],
    $_SESSION['reset_user_id']
);
$_SESSION['reset_last_sent'] = time();

$failureType = 'database';

try {
    require_once __DIR__ . '/db.php';
    $failureType = 'setup';
    require_once __DIR__ . '/email_relay.php';

    $stmt = $connection->prepare(
        'SELECT id, username FROM users WHERE LOWER(username) = :email LIMIT 1'
    );
    $stmt->execute([':email' => $email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($user) {
        $code = (string) random_int(100000, 999999);
        $codeHash = password_hash($code, PASSWORD_DEFAULT);
        if ($codeHash === false) {
            throw new RuntimeException('Unable to hash the password reset code.');
        }
        if (!session_regenerate_id(true)) {
            throw new RuntimeException('Unable to regenerate the session ID.');
        }

        $_SESSION['reset_code_hash'] = $codeHash;
        $_SESSION['reset_expires'] = time() + 600;
        $_SESSION['reset_attempts'] = 0;
        $_SESSION['reset_user_id'] = (int) $user['id'];

        $safeCode = htmlspecialchars($code, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $htmlBody = '<p>Your password reset verification code is:</p><p style="font-size:28px;font-weight:bold;letter-spacing:6px">' . $safeCode . '</p><p>This code expires in 10 minutes. If you did not request a password reset, ignore this email.</p>';
        $plainBody = "Your password reset verification code is: {$code}\nIt expires in 10 minutes. If you did not request a password reset, ignore this email.";
        $failureType = 'relay';
        sendEmailThroughGoogleRelay(
            (string) $user['username'],
            'CMO Information System - Password Reset Code',
            $htmlBody,
            $plainBody
        );
    }

    // Keep the response the same whether or not an account exists.
    header('Location: reset-password.php?sent=1');
    exit;
} catch (PDOException $e) {
    error_log('PASSWORD RESET DATABASE ERROR: ' . $e->getMessage());
    $failureType = 'database';
} catch (MailRelayException $e) {
    error_log('PASSWORD RESET EMAIL RELAY ERROR: ' . $e->getMessage());
    $failureType = 'relay';
} catch (Throwable $e) {
    error_log('PASSWORD RESET ERROR: ' . $e->getMessage());
}

unset(
    $_SESSION['reset_code_hash'],
    $_SESSION['reset_expires'],
    $_SESSION['reset_attempts'],
    $_SESSION['reset_user_id']
);
header('Location: forgot-password.php?error=' . rawurlencode($failureType));
exit;
