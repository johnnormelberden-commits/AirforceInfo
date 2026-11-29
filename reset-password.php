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

$error = '';
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = (string) ($_POST['csrf_token'] ?? '');
    if (
        empty($_SESSION['csrf_token']) ||
        $csrfToken === '' ||
        !hash_equals((string) $_SESSION['csrf_token'], $csrfToken)
    ) {
        $error = 'Your session expired. Please try again.';
    } elseif (
        empty($_SESSION['reset_code_hash']) ||
        empty($_SESSION['reset_expires']) ||
        empty($_SESSION['reset_user_id'])
    ) {
        $error = 'There is no active reset request. Request a new code.';
    } elseif (time() >= (int) $_SESSION['reset_expires']) {
        unset($_SESSION['reset_code_hash'], $_SESSION['reset_expires'], $_SESSION['reset_attempts'], $_SESSION['reset_user_id']);
        $error = 'The code expired. Request a new one.';
    } else {
        $code = trim((string) ($_POST['code'] ?? ''));
        $password = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');
        $attempts = (int) ($_SESSION['reset_attempts'] ?? 0);

        if ($attempts >= 5) {
            unset($_SESSION['reset_code_hash'], $_SESSION['reset_expires'], $_SESSION['reset_attempts'], $_SESSION['reset_user_id']);
            $error = 'Too many incorrect codes. Request a new one.';
        } elseif (strlen($password) < 8 || strlen($password) > 4096) {
            $error = 'Use a password between 8 and 4096 characters.';
        } elseif ($password !== $confirm) {
            $error = 'The new passwords do not match.';
        } elseif (!preg_match('/^\d{6}$/', $code) || !password_verify($code, (string) $_SESSION['reset_code_hash'])) {
            $_SESSION['reset_attempts'] = $attempts + 1;
            if ($_SESSION['reset_attempts'] >= 5) {
                unset($_SESSION['reset_code_hash'], $_SESSION['reset_expires'], $_SESSION['reset_attempts'], $_SESSION['reset_user_id']);
                $error = 'Too many incorrect codes. Request a new one.';
            } else {
                $error = 'The verification code is incorrect.';
            }
        } else {
            try {
                require_once __DIR__ . '/db.php';
                $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                if ($passwordHash === false) {
                    throw new RuntimeException('Unable to hash the new password.');
                }
                $update = $connection->prepare('UPDATE users SET password = :password WHERE id = :id');
                $update->execute([
                    ':password' => $passwordHash,
                    ':id' => (int) $_SESSION['reset_user_id'],
                ]);
                if ($update->rowCount() !== 1) {
                    throw new RuntimeException('The reset account could not be updated.');
                }

                unset($_SESSION['reset_code_hash'], $_SESSION['reset_expires'], $_SESSION['reset_attempts'], $_SESSION['reset_user_id'], $_SESSION['reset_last_sent']);
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                $success = true;
            } catch (Throwable $e) {
                error_log('PASSWORD RESET UPDATE ERROR: ' . $e->getMessage());
                $error = 'Unable to update your password. Please try again.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password - CMO Information System</title>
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
    <?php if ($success): ?>
        <h1>Password updated</h1>
        <div class="alert alert-success" role="status">Your password has been reset. You can now sign in with the new password.</div>
        <a class="btn btn-primary w-100" href="login.php?reset=success">Return to login</a>
    <?php else: ?>
        <h1>Reset your password</h1>
        <?php if (isset($_GET['sent'])): ?>
            <p>If an account matches that email address, a verification code was sent. Check your inbox and spam folder. The code expires in 10 minutes.</p>
        <?php else: ?>
            <p>Enter the verification code sent to your email and choose a new password.</p>
        <?php endif; ?>
        <?php if (isset($_GET['wait'])): ?>
            <div class="alert alert-info">Please wait before requesting another code.</div>
        <?php endif; ?>
        <?php if ($error !== ''): ?>
            <div class="alert alert-danger" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>
        <form method="post" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
            <label class="form-label" for="code">6-digit verification code</label>
            <input class="form-control mb-3" type="text" id="code" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required>
            <label class="form-label" for="new_password">New password</label>
            <input class="form-control mb-3" type="password" id="new_password" name="new_password" minlength="8" maxlength="4096" autocomplete="new-password" required>
            <label class="form-label" for="confirm_password">Confirm new password</label>
            <input class="form-control mb-3" type="password" id="confirm_password" name="confirm_password" minlength="8" maxlength="4096" autocomplete="new-password" required>
            <button class="btn btn-primary w-100" type="submit">Reset password</button>
        </form>
    <?php endif; ?>
    <p class="mt-4 mb-0 text-center"><a class="back-link" href="forgot-password.php">Request another code</a> · <a class="back-link" href="login.php">Login</a></p>
</main>
</body>
</html>
