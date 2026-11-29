<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| START SESSION
|--------------------------------------------------------------------------
*/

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


/*
|--------------------------------------------------------------------------
| REQUIRED FILES
|--------------------------------------------------------------------------
*/

/*
|--------------------------------------------------------------------------
| AJAX REQUEST
|--------------------------------------------------------------------------
*/

$isAjax =
    isset($_SERVER['HTTP_X_REQUESTED_WITH']) &&
    strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH']) ===
    'xmlhttprequest';


/*
|--------------------------------------------------------------------------
| JSON RESPONSE
|--------------------------------------------------------------------------
|
| IMPORTANT:
| Always return HTTP 200 for AJAX application responses.
| The "success" field tells JavaScript whether login succeeded.
|--------------------------------------------------------------------------
*/

function jsonResponse(
    bool $success,
    string $message,
    array $extra = []
): never {

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    http_response_code(200);

    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');

    echo json_encode(
        array_merge(
            [
                'success' => $success,
                'message' => $message
            ],
            $extra
        ),
        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES
    );

    exit;
}


/*
|--------------------------------------------------------------------------
| REDIRECT ERROR
|--------------------------------------------------------------------------
*/

function redirectError(string $error): never
{
    header(
        'Location: login.php?error=' .
        rawurlencode($error)
    );

    exit;
}


/*
|--------------------------------------------------------------------------
| ONLY POST
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    if ($isAjax) {
        jsonResponse(
            false,
            'Invalid request method.'
        );
    }

    header('Location: login.php');
    exit;
}


/*
|--------------------------------------------------------------------------
| GET LOGIN DATA
|--------------------------------------------------------------------------
*/

$username = trim(
    (string)($_POST['username'] ?? '')
);

$password = (string)(
    $_POST['password'] ?? ''
);

$remember =
    isset($_POST['remember']) &&
    $_POST['remember'] === '1';


/*
|--------------------------------------------------------------------------
| EMPTY INPUT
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


/*
|--------------------------------------------------------------------------
| NORMALIZE EMAIL
|--------------------------------------------------------------------------
*/

$username = strtolower($username);


/*
|--------------------------------------------------------------------------
| VALIDATE EMAIL
|--------------------------------------------------------------------------
*/

if (!filter_var($username, FILTER_VALIDATE_EMAIL)) {

    if ($isAjax) {
        jsonResponse(
            false,
            'Please enter a valid email address.'
        );
    }

    redirectError('invalid_email');
}


/*
|--------------------------------------------------------------------------
| DATABASE
|--------------------------------------------------------------------------
*/

try {

    require_once __DIR__ . '/db.php';
    require_once __DIR__ . '/email_relay.php';

    $csrfToken = (string) ($_POST['csrf_token'] ?? '');
    if (
        empty($_SESSION['csrf_token']) ||
        $csrfToken === '' ||
        !hash_equals((string) $_SESSION['csrf_token'], $csrfToken)
    ) {
        if ($isAjax) {
            jsonResponse(false, 'Your session has expired. Please refresh the page.');
        }
        redirectError('csrf');
    }

    /*
    |--------------------------------------------------------------------------
    | VERIFY DATABASE CONNECTION
    |--------------------------------------------------------------------------
    */

    if (
        !isset($connection) ||
        !($connection instanceof PDO)
    ) {

        throw new RuntimeException(
            'The database connection variable $connection is not available.'
        );
    }


    /*
    |--------------------------------------------------------------------------
    | FIND USER
    |--------------------------------------------------------------------------
    */

    $stmt = $connection->prepare(
        "
        SELECT
            id,
            username,
            password
        FROM users
        WHERE LOWER(username) = :username
        LIMIT 1
        "
    );


    $stmt->execute([
        ':username' => $username
    ]);


    $user = $stmt->fetch(PDO::FETCH_ASSOC);


    /*
    |--------------------------------------------------------------------------
    | USER NOT FOUND
    |--------------------------------------------------------------------------
    */

    if (!$user) {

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
    | GET HASHED PASSWORD
    |--------------------------------------------------------------------------
    */

    $databasePassword =
        trim(
            (string)($user['password'] ?? '')
        );


    /*
    |--------------------------------------------------------------------------
    | VERIFY PASSWORD
    |--------------------------------------------------------------------------
    |
    | Your database contains password_hash() output.
    |
    | Therefore DO NOT use:
    |
    | hash_equals()
    |
    | Use:
    |
    | password_verify()
    |--------------------------------------------------------------------------
    */

    if (
        $databasePassword === '' ||
        !password_verify(
            $password,
            $databasePassword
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
    | PASSWORD HASH UPGRADE
    |--------------------------------------------------------------------------
    */

    if (
        password_needs_rehash(
            $databasePassword,
            PASSWORD_DEFAULT
        )
    ) {

        $newHash = password_hash(
            $password,
            PASSWORD_DEFAULT
        );


        $update = $connection->prepare(
            "
            UPDATE users
            SET password = :password
            WHERE id = :id
            "
        );


        $update->execute([
            ':password' => $newHash,
            ':id' => (int)$user['id']
        ]);
    }

    if (!session_regenerate_id(true)) {
        throw new RuntimeException('Unable to regenerate the login session.');
    }


    /*
    |--------------------------------------------------------------------------
    | CLEAR OLD OTP
    |--------------------------------------------------------------------------
    */

    unset(
        $_SESSION['otp_hash'],
        $_SESSION['otp_expires'],
        $_SESSION['otp_attempts'],
        $_SESSION['otp_user_id'],
        $_SESSION['otp_username'],
        $_SESSION['otp_remember']
    );


    /*
    |--------------------------------------------------------------------------
    | GENERATE OTP
    |--------------------------------------------------------------------------
    */

    $otp = (string)random_int(
        100000,
        999999
    );


    /*
    |--------------------------------------------------------------------------
    | OTP EXPIRATION
    |--------------------------------------------------------------------------
    */

    $otpExpires = time() + (10 * 60);


    /*
    |--------------------------------------------------------------------------
    | SAVE OTP SESSION
    |--------------------------------------------------------------------------
    */

    $otpHash = password_hash($otp, PASSWORD_DEFAULT);
    if ($otpHash === false) {
        throw new RuntimeException('Unable to create the verification code hash.');
    }

    $_SESSION['otp_hash'] = $otpHash;

    $_SESSION['otp_expires'] =
        $otpExpires;

    $_SESSION['otp_attempts'] =
        0;

    $_SESSION['otp_user_id'] =
        (int)$user['id'];

    $_SESSION['otp_username'] =
        (string)$user['username'];

    $_SESSION['otp_remember'] =
        $remember;


    /*
    |--------------------------------------------------------------------------
    | CREATE MAILER
    |--------------------------------------------------------------------------
    */

    $safeOtp = htmlspecialchars($otp, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $htmlBody = '<!doctype html><html><body style="font-family:Arial,sans-serif;color:#24364c">' .
        '<h2>CMO Information System</h2>' .
        '<p>Use this verification code to complete your login:</p>' .
        '<p style="font-size:32px;font-weight:bold;letter-spacing:8px;color:#0b5796">' . $safeOtp . '</p>' .
        '<p>This code expires in 10 minutes. If you did not try to sign in, ignore this email.</p>' .
        '</body></html>';
    $plainBody = "CMO Information System\n\n" .
        "Your verification code is: {$otp}\n\n" .
        "This code expires in 10 minutes. If you did not try to sign in, ignore this email.";

    sendEmailThroughGoogleRelay(
        (string) $user['username'],
        'CMO Information System - Verification Code',
        $htmlBody,
        $plainBody
    );


    /*
    |--------------------------------------------------------------------------
    | SUCCESS
    |--------------------------------------------------------------------------
    */

    if ($isAjax) {

        jsonResponse(
            true,
            'Verification code sent successfully.',
            [
                'otp_required' => true,
                'email' => (string)$user['username']
            ]
        );
    }


    header(
        'Location: login.php?otp=1'
    );

    exit;


/*
|--------------------------------------------------------------------------
| DATABASE ERROR
|--------------------------------------------------------------------------
*/

} catch (PDOException $e) {

    error_log(
        'CMO AUTH DATABASE ERROR: ' .
        $e->getMessage()
    );


    unset(
        $_SESSION['otp_hash'],
        $_SESSION['otp_expires'],
        $_SESSION['otp_attempts'],
        $_SESSION['otp_user_id'],
        $_SESSION['otp_username'],
        $_SESSION['otp_remember']
    );


    if ($isAjax) {

        jsonResponse(
            false,
            'The authentication system could not access the database.'
        );
    }


    redirectError('db');


/*
|--------------------------------------------------------------------------
| EMAIL RELAY ERROR
|--------------------------------------------------------------------------
*/

} catch (MailRelayException $e) {

    error_log(
        'CMO AUTH EMAIL RELAY ERROR: ' .
        $e->getMessage()
    );


    unset(
        $_SESSION['otp_hash'],
        $_SESSION['otp_expires'],
        $_SESSION['otp_attempts'],
        $_SESSION['otp_user_id'],
        $_SESSION['otp_username'],
        $_SESSION['otp_remember']
    );


    if ($isAjax) {

        jsonResponse(
            false,
            'The verification email could not be sent. Check the Google mail relay settings.'
        );
    }


    redirectError('email');


/*
|--------------------------------------------------------------------------
| GENERAL ERROR
|--------------------------------------------------------------------------
*/

} catch (Throwable $e) {

    error_log(
        'CMO AUTH GENERAL ERROR: ' .
        $e->getMessage() .
        ' | FILE: ' .
        $e->getFile() .
        ' | LINE: ' .
        $e->getLine()
    );


    unset(
        $_SESSION['otp_hash'],
        $_SESSION['otp_expires'],
        $_SESSION['otp_attempts'],
        $_SESSION['otp_user_id'],
        $_SESSION['otp_username'],
        $_SESSION['otp_remember']
    );


    if ($isAjax) {

        jsonResponse(
            false,
            'Unable to process the login request. Please check the server log.'
        );
    }


    redirectError('server');
}
