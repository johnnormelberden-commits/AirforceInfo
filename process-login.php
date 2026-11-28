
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
| REQUIRED FILES
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/mail_config.php';
require_once __DIR__ . '/vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as PHPMailerException;

/*
|--------------------------------------------------------------------------
| AJAX DETECTION
|--------------------------------------------------------------------------
*/

$isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) &&
    strtolower((string) $_SERVER['HTTP_X_REQUESTED_WITH']) ===
    'xmlhttprequest';

/*
|--------------------------------------------------------------------------
| JSON RESPONSE
|--------------------------------------------------------------------------
*/

function jsonResponse(
    bool $success,
    string $message,
    array $extra = []
): void {

    http_response_code(200);

    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');

    echo json_encode(
        array_merge([
            'success' => $success,
            'message' => $message
        ], $extra),
        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES
    );

    exit;
}

/*
|--------------------------------------------------------------------------
| REDIRECT
|--------------------------------------------------------------------------
*/

function redirectError(string $error): void {

    header(
        'Location: login.php?error=' .
        rawurlencode($error)
    );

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
| POST REQUEST ONLY
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    if ($isAjax) {
        jsonResponse(false, 'Invalid request method.');
    }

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

    if ($isAjax) {
        jsonResponse(
            false,
            'Your session has expired. Please refresh the page.'
        );
    }

    redirectError('csrf');
}

/*
|--------------------------------------------------------------------------
| LOGIN DATA
|--------------------------------------------------------------------------
*/

$username = strtolower(trim(
    (string) ($_POST['username'] ?? '')
));

$password = (string) ($_POST['password'] ?? '');

$remember = isset($_POST['remember']) &&
    (string) $_POST['remember'] === '1';

/*
|--------------------------------------------------------------------------
| VALIDATE INPUT
|--------------------------------------------------------------------------
*/

if ($username === '' || $password === '') {

    if ($isAjax) {
        jsonResponse(
            false,
            'Please enter your email address and password.'
        );
    }

    redirectError('empty');
}

if (!filter_var($username, FILTER_VALIDATE_EMAIL)) {

    if ($isAjax) {
        jsonResponse(
            false,
            'Please enter a valid email address.'
        );
    }

    redirectError('invalid_email');
}

if (strlen($password) > 4096) {

    if ($isAjax) {
        jsonResponse(false, 'Invalid email address or password.');
    }

    redirectError('invalid');
}

/*
|--------------------------------------------------------------------------
| DATABASE CONNECTION
|--------------------------------------------------------------------------
*/

try {

    if (
        !isset($connection) ||
        !($connection instanceof PDO)
    ) {
        throw new RuntimeException(
            'Database connection is unavailable.'
        );
    }

    $connection->setAttribute(
        PDO::ATTR_ERRMODE,
        PDO::ERRMODE_EXCEPTION
    );

    /*
    |--------------------------------------------------------------------------
    | FIND USER
    |--------------------------------------------------------------------------
    */

    $stmt = $connection->prepare("
        SELECT
            id,
            username,
            password
        FROM users
        WHERE LOWER(username) = :username
        LIMIT 1
    ");

    $stmt->execute([
        ':username' => $username
    ]);

    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    /*
    |--------------------------------------------------------------------------
    | VERIFY PASSWORD
    |--------------------------------------------------------------------------
    */

    if (
        !$user ||
        empty($user['password']) ||
        !password_verify(
            $password,
            (string) $user['password']
        )
    ) {

        if ($isAjax) {
            jsonResponse(
                false,
                'The email address or password is incorrect.'
            );
        }

        redirectError('invalid');
    }

    /*
    |--------------------------------------------------------------------------
    | UPGRADE PASSWORD HASH IF NECESSARY
    |--------------------------------------------------------------------------
    */

    if (
        password_needs_rehash(
            (string) $user['password'],
            PASSWORD_DEFAULT
        )
    ) {

        $newHash = password_hash(
            $password,
            PASSWORD_DEFAULT
        );

        if ($newHash === false) {
            throw new RuntimeException(
                'Unable to update password hash.'
            );
        }

        $update = $connection->prepare("
            UPDATE users
            SET password = :password
            WHERE id = :id
        ");

        $update->execute([
            ':password' => $newHash,
            ':id' => (int) $user['id']
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | REGENERATE SESSION ID
    |--------------------------------------------------------------------------
    */

    if (!session_regenerate_id(true)) {
        throw new RuntimeException(
            'Unable to regenerate session ID.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | REMOVE PREVIOUS AUTHENTICATION DATA
    |--------------------------------------------------------------------------
    */

    unset(
        $_SESSION['logged_in'],
        $_SESSION['user_id'],
        $_SESSION['username'],
        $_SESSION['remember_me']
    );

    clearOtpSession();

    /*
    |--------------------------------------------------------------------------
    | GENERATE OTP
    |--------------------------------------------------------------------------
    */

    $otp = (string) random_int(100000, 999999);

    $otpHash = password_hash(
        $otp,
        PASSWORD_DEFAULT
    );

    if ($otpHash === false) {
        throw new RuntimeException(
            'Unable to generate OTP hash.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | SAVE OTP SESSION
    |--------------------------------------------------------------------------
    */

    $_SESSION['otp_hash'] = $otpHash;

    $_SESSION['otp_expires'] = time() + 600;

    $_SESSION['otp_attempts'] = 0;

    $_SESSION['otp_user_id'] = (int) $user['id'];

    $_SESSION['otp_username'] = (string) $user['username'];

    $_SESSION['otp_remember'] = $remember;

    /*
    |--------------------------------------------------------------------------
    | SMTP CONFIGURATION
    |--------------------------------------------------------------------------
    */

    $mail = new PHPMailer(true);

    $mail->isSMTP();

    $mail->Host = 'smtp.gmail.com';

    $mail->SMTPAuth = true;

    $mail->Username = SMTP_USERNAME;

    $mail->Password = SMTP_PASSWORD;

    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;

    $mail->Port = 587;

    $mail->CharSet = 'UTF-8';

    $mail->Timeout = 20;

    $mail->SMTPDebug = 0;

    /*
    |--------------------------------------------------------------------------
    | EMAIL SENDER
    |--------------------------------------------------------------------------
    */

    $mail->setFrom(
        MAIL_FROM_EMAIL,
        MAIL_FROM_NAME
    );

    /*
    |--------------------------------------------------------------------------
    | EMAIL RECIPIENT
    |--------------------------------------------------------------------------
    */

    $mail->addAddress(
        (string) $user['username']
    );

    /*
    |--------------------------------------------------------------------------
    | EMAIL SUBJECT
    |--------------------------------------------------------------------------
    */

    $mail->Subject =
        'CMO Information System - Verification Code';

    /*
    |--------------------------------------------------------------------------
    | EMAIL CONTENT
    |--------------------------------------------------------------------------
    */

    $safeOtp = htmlspecialchars(
        $otp,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );

    $mail->isHTML(true);

    $mail->Body = '
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <title>CMO Verification Code</title>
    </head>

    <body style="
        margin:0;
        padding:0;
        background:#f4f7fb;
        font-family:Arial,Helvetica,sans-serif;
    ">

        <div style="
            max-width:600px;
            margin:40px auto;
            background:#ffffff;
            border:1px solid #e2e8f0;
            border-radius:12px;
            overflow:hidden;
        ">

            <div style="
                background:#0b5796;
                color:#ffffff;
                padding:25px;
                text-align:center;
            ">

                <h2 style="margin:0;">
                    CMO Information System
                </h2>

                <p style="margin:8px 0 0;font-size:13px;">
                    Philippine Air Force
                </p>

            </div>

            <div style="
                padding:35px;
                color:#24364c;
            ">

                <h3>Verification Code</h3>

                <p style="font-size:14px;line-height:1.6;">
                    A login attempt was made for your
                    CMO Information System account.
                </p>

                <p style="font-size:14px;line-height:1.6;">
                    Use the following verification code
                    to complete your login:
                </p>

                <div style="
                    margin:30px 0;
                    padding:20px;
                    background:#eef7ff;
                    border:1px solid #cfe8ff;
                    border-radius:10px;
                    text-align:center;
                ">

                    <div style="
                        color:#6b7c93;
                        font-size:11px;
                        margin-bottom:8px;
                        text-transform:uppercase;
                        letter-spacing:1px;
                    ">
                        Verification Code
                    </div>

                    <div style="
                        color:#0b5796;
                        font-size:36px;
                        font-weight:bold;
                        letter-spacing:8px;
                    ">
                        ' . $safeOtp . '
                    </div>

                </div>

                <p style="font-size:13px;color:#6b7c93;">
                    This code expires in
                    <strong>10 minutes</strong>.
                </p>

                <p style="font-size:13px;color:#6b7c93;">
                    If you did not attempt to sign in,
                    you can safely ignore this email.
                </p>

            </div>

            <div style="
                padding:18px;
                background:#f8fafc;
                border-top:1px solid #edf0f3;
                text-align:center;
                color:#8d99a6;
                font-size:11px;
            ">
                CMO Information System<br>
                Philippine Air Force
            </div>

        </div>

    </body>
    </html>
    ';

    /*
    |--------------------------------------------------------------------------
    | PLAIN TEXT EMAIL
    |--------------------------------------------------------------------------
    */

    $mail->AltBody =
        "CMO Information System\n\n" .
        "Your verification code is: " . $otp . "\n\n" .
        "This code expires in 10 minutes.\n\n" .
        "If you did not attempt to sign in, you can safely ignore this email.";

    /*
    |--------------------------------------------------------------------------
    | SEND EMAIL
    |--------------------------------------------------------------------------
    */

    $mail->send();

    /*
    |--------------------------------------------------------------------------
    | SUCCESS RESPONSE
    |--------------------------------------------------------------------------
    */

    if ($isAjax) {

        jsonResponse(
            true,
            'Verification code sent successfully.',
            [
                'otp_required' => true,
                'email' => (string) $user['username']
            ]
        );
    }

    header('Location: login.php?otp=1');
    exit;

/*
|--------------------------------------------------------------------------
| ERROR HANDLING
|--------------------------------------------------------------------------
*/

} catch (PDOException $e) {

    error_log(
        'CMO AUTH DATABASE ERROR: ' . $e->getMessage()
    );

    clearOtpSession();

    if ($isAjax) {
        jsonResponse(
            false,
            'The authentication system could not access the database.'
        );
    }

    redirectError('db');

} catch (PHPMailerException $e) {

    error_log(
        'CMO AUTH SMTP ERROR: ' . $e->getMessage()
    );

    clearOtpSession();

    if ($isAjax) {
        jsonResponse(
            false,
            'The verification email could not be sent. Please check your SMTP settings.'
        );
    }

    redirectError('email');

} catch (Throwable $e) {

    error_log(
        'CMO AUTH GENERAL ERROR: ' .
        $e->getMessage() .
        ' | FILE: ' . $e->getFile() .
        ' | LINE: ' . $e->getLine()
    );

    clearOtpSession();

    if ($isAjax) {
        jsonResponse(
            false,
            'Unable to process the login request. Please try again.'
        );
    }

    redirectError('server');
}