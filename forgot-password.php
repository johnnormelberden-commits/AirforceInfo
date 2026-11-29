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

if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password - CMO Information System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { min-height: 100vh; display: grid; place-items: center; margin: 0; padding: 20px; background: #0b2c4c; font-family: Arial, sans-serif; }
        .reset-card { width: 100%; max-width: 460px; padding: 36px; border-radius: 18px; background: #fff; box-shadow: 0 18px 55px #001a3355; }
        h1 { color: #142b47; font-size: 25px; font-weight: 700; }
        p { color: #6b7c93; line-height: 1.6; }
        .form-control { min-height: 48px; }
        .btn-primary { min-height: 48px; background: #0b5796; border-color: #0b5796; }
        .back-link { color: #0b5796; text-decoration: none; }
    </style>
</head>
<body>
<main class="reset-card">
    <h1>Forgot your password?</h1>
    <p>Enter the email address for your account. If it matches an account, we’ll send a verification code to reset your password.</p>
    <?php if (isset($_GET['error'])): ?>
        <div class="alert alert-danger" role="alert">
            <?php
            switch ((string) $_GET['error']) {
                case 'database':
                    echo 'The reset service could not access its database. Check the deployed DB_HOST, DB_PORT, DB_NAME, DB_USER, and DB_PASSWORD settings.';
                    break;
                case 'smtp':
                    echo 'The email provider could not send the code. Check SMTP_USERNAME and SMTP_PASSWORD, then review the server error log.';
                    break;
                case 'setup':
                    echo 'The reset email service is not configured. Check that Composer dependencies and mail settings are installed.';
                    break;
                default:
                    echo 'We could not process the request. Please refresh the page and try again.';
                    break;
            }
            ?>
        </div>
    <?php endif; ?>
    <form action="send-reset-code.php" method="post">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
        <label class="form-label" for="email">Email address</label>
        <input class="form-control mb-3" type="email" id="email" name="email" maxlength="254" autocomplete="email" required>
        <button class="btn btn-primary w-100" type="submit">Send verification code</button>
    </form>
    <p class="mt-4 mb-0 text-center"><a class="back-link" href="login.php">Back to login</a></p>
</main>
</body>
</html>
