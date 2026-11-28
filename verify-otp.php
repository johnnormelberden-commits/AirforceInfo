
<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| SESSION CONFIGURATION
|--------------------------------------------------------------------------
*/

$isHttps = isset($_SERVER['HTTPS']) &&
    $_SERVER['HTTPS'] !== 'off';

if (session_status() === PHP_SESSION_NONE) {

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    session_start();
}

/*
|--------------------------------------------------------------------------
| ONLY POST REQUESTS
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    header('Location: login.php');
    exit;
}

/*
|--------------------------------------------------------------------------
| CSRF VALIDATION
|--------------------------------------------------------------------------
*/

$csrfToken = (string) ($_POST['csrf_token'] ?? '');

if (
    empty($_SESSION['csrf_token']) ||
    $csrfToken === '' ||
    !hash_equals(
        (string) $_SESSION['csrf_token'],
        $csrfToken
    )
) {

    header('Location: login.php?error=csrf');
    exit;
}

/*
|--------------------------------------------------------------------------
| CLEAR OTP SESSION
|--------------------------------------------------------------------------
*/

function clearOtpSession(): void {

    unset(
        $_SESSION['otp_hash'],
        $_SESSION['otp_expires'],
        $_SESSION['otp_attempts'],
        $_SESSION['otp_user_id'],
        $_SESSION['otp_username'],
        $_SESSION['otp_remember']
    );
}

/*
|--------------------------------------------------------------------------
| GET OTP
|--------------------------------------------------------------------------
*/

$otp = trim(
    (string) ($_POST['otp'] ?? '')
);

/*
|--------------------------------------------------------------------------
| CHECK OTP SESSION
|--------------------------------------------------------------------------
*/

if (
    empty($_SESSION['otp_hash']) ||
    empty($_SESSION['otp_expires']) ||
    empty($_SESSION['otp_user_id']) ||
    empty($_SESSION['otp_username'])
) {

    header('Location: login.php?error=otp_session');
    exit;
}

/*
|--------------------------------------------------------------------------
| CHECK OTP EXPIRATION
|--------------------------------------------------------------------------
*/

if (time() >= (int) $_SESSION['otp_expires']) {

    clearOtpSession();

    header(
        'Location: login.php?otp=1&otp_error=expired'
    );

    exit;
}

/*
|--------------------------------------------------------------------------
| CHECK MAXIMUM ATTEMPTS
|--------------------------------------------------------------------------
*/

$attempts = (int) ($_SESSION['otp_attempts'] ?? 0);

if ($attempts >= 5) {

    clearOtpSession();

    header(
        'Location: login.php?otp=1&otp_error=attempts'
    );

    exit;
}

/*
|--------------------------------------------------------------------------
| VALIDATE OTP FORMAT
|--------------------------------------------------------------------------
*/

if (!preg_match('/^\d{6}$/', $otp)) {

    $_SESSION['otp_attempts'] = $attempts + 1;

    if ($_SESSION['otp_attempts'] >= 5) {

        clearOtpSession();

        header(
            'Location: login.php?otp_error=attempts'
        );

        exit;
    }

    header(
        'Location: login.php?otp=1&otp_error=invalid'
    );

    exit;
}

/*
|--------------------------------------------------------------------------
| VERIFY OTP
|--------------------------------------------------------------------------
*/

if (
    !password_verify(
        $otp,
        (string) $_SESSION['otp_hash']
    )
) {

    $_SESSION['otp_attempts'] = $attempts + 1;

    if ($_SESSION['otp_attempts'] >= 5) {

        clearOtpSession();

        header(
            'Location: login.php?otp_error=attempts'
        );

        exit;
    }

    header(
        'Location: login.php?otp=1&otp_error=invalid'
    );

    exit;
}

/*
|--------------------------------------------------------------------------
| OTP IS CORRECT
|--------------------------------------------------------------------------
*/

$userId = (int) $_SESSION['otp_user_id'];

$username = (string) $_SESSION['otp_username'];

$remember = !empty($_SESSION['otp_remember']);

/*
|--------------------------------------------------------------------------
| VALIDATE USER INFORMATION
|--------------------------------------------------------------------------
*/

if ($userId <= 0 || $username === '') {

    clearOtpSession();

    header('Location: login.php?error=otp_session');
    exit;
}

/*
|--------------------------------------------------------------------------
| REGENERATE SESSION ID
|--------------------------------------------------------------------------
*/

if (!session_regenerate_id(true)) {

    clearOtpSession();

    header('Location: login.php?error=session');
    exit;
}

/*
|--------------------------------------------------------------------------
| CLEAR OTP DATA
|--------------------------------------------------------------------------
*/

clearOtpSession();

/*
|--------------------------------------------------------------------------
| AUTHENTICATED SESSION
|--------------------------------------------------------------------------
*/

$_SESSION['logged_in'] = true;

$_SESSION['user_id'] = $userId;

$_SESSION['username'] = $username;

$_SESSION['remember_me'] = $remember;

/*
|--------------------------------------------------------------------------
| ROTATE CSRF TOKEN
|--------------------------------------------------------------------------
*/

$_SESSION['csrf_token'] = bin2hex(
    random_bytes(32)
);

/*
|--------------------------------------------------------------------------
| REMEMBER USER COOKIE
|--------------------------------------------------------------------------
|
| This cookie only remembers the email address.
| It does not authenticate the user.
|
|--------------------------------------------------------------------------
*/

if ($remember) {

    setcookie(
        'remember_user',
        $username,
        [
            'expires' => time() + (30 * 24 * 60 * 60),
            'path' => '/',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax'
        ]
    );

} else {

    setcookie(
        'remember_user',
        '',
        [
            'expires' => time() - 3600,
            'path' => '/',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax'
        ]
    );
}

/*
|--------------------------------------------------------------------------
| LOGIN COMPLETE
|--------------------------------------------------------------------------
*/

header('Location: index.php');
exit;
