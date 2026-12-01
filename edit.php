<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| EDIT PERSONNEL
|--------------------------------------------------------------------------
| CMO Training Squadron
| Student Database Information System
|--------------------------------------------------------------------------
*/


/*
|--------------------------------------------------------------------------
| SESSION SECURITY
|--------------------------------------------------------------------------
*/

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}


if (
    ($_SESSION['logged_in'] ?? false) !== true ||
    empty($_SESSION['user_id']) ||
    empty($_SESSION['username'])
) {

    header("Location: login.php");
    exit;

}


/*
|--------------------------------------------------------------------------
| DATABASE CONNECTION
|--------------------------------------------------------------------------
|
| db.php handles the TiDB / MySQL PDO connection.
|
*/

try {
    require_once __DIR__ . '/db.php';
    require_once __DIR__ . '/includes/audit.php';
} catch (Throwable $e) {
    error_log('Personnel edit database connection failed: ' . $e->getMessage());
    http_response_code(503);
    exit('The personnel database is temporarily unavailable. Please try again later.');
}


/*
|--------------------------------------------------------------------------
| CSRF TOKEN
|--------------------------------------------------------------------------
|
| Create a CSRF token for this form.
|
*/

if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {

    $_SESSION['csrf_token'] =
        bin2hex(random_bytes(32));

}


/*
|--------------------------------------------------------------------------
| FORM VARIABLES
|--------------------------------------------------------------------------
*/

$id                = '';
$rank              = '';
$name              = '';
$serial_number     = '';
$branch_of_service = '';
$courses           = '';
$year_graduated    = '';
$standing          = '';

$errorMessage = '';


/*
|--------------------------------------------------------------------------
| HELPER FUNCTION
|--------------------------------------------------------------------------
*/

function e($value)
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

function readPostString(string $key): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

function textLength(string $value): int
{
    return function_exists('mb_strlen')
        ? mb_strlen($value, 'UTF-8')
        : strlen($value);
}


/*
|--------------------------------------------------------------------------
| LOAD RECORD
|--------------------------------------------------------------------------
|
| This happens when edit.php?id=123 is opened.
|
*/

if ($_SERVER['REQUEST_METHOD'] === 'GET') {


    /*
    |--------------------------------------------------------------------------
    | CHECK ID
    |--------------------------------------------------------------------------
    */

    $requestedId = $_GET['id'] ?? '';
    if (!is_string($requestedId) || !ctype_digit($requestedId)) {

        header("Location: personnel.php");
        exit;

    }


    $id = (int) $requestedId;


    if ($id <= 0) {

        header("Location: personnel.php");
        exit;

    }


    /*
    |--------------------------------------------------------------------------
    | GET PERSONNEL RECORD
    |--------------------------------------------------------------------------
    */

    try {

        $stmt = $connection->prepare(
            "
            SELECT
                id,
                `rank`,
                name,
                serial_number,
                branch_of_service,
                courses,
                year_graduated,
                standing
            FROM military_personnel
            WHERE id = :id
            LIMIT 1
            "
        );


        $stmt->execute([
            ':id' => $id
        ]);


        $row =
            $stmt->fetch(PDO::FETCH_ASSOC);


        /*
        |--------------------------------------------------------------------------
        | RECORD NOT FOUND
        |--------------------------------------------------------------------------
        */

        if (!$row) {

            header("Location: personnel.php");
            exit;

        }


        /*
        |--------------------------------------------------------------------------
        | LOAD VALUES INTO FORM
        |--------------------------------------------------------------------------
        */

        $rank =
            $row['rank'] ?? '';

        $name =
            $row['name'] ?? '';

        $serial_number =
            $row['serial_number'] ?? '';

        $branch_of_service =
            $row['branch_of_service'] ?? '';

        $courses =
            $row['courses'] ?? '';

        $year_graduated =
            $row['year_graduated'] ?? '';

        $standing =
            $row['standing'] ?? '';


    } catch (PDOException $e) {

        /*
        |--------------------------------------------------------------------------
        | DO NOT DISPLAY DATABASE DETAILS
        |--------------------------------------------------------------------------
        */

        $errorMessage =
            "Unable to load the personnel information.";

    }

}


/*
|--------------------------------------------------------------------------
| HANDLE UPDATE
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {


    /*
    |--------------------------------------------------------------------------
    | GET FORM VALUES
    |--------------------------------------------------------------------------
    */

    $id = readPostString('id');

    $rank = readPostString('rank');

    $name = readPostString('name');

    $serial_number = readPostString('serial_number');

    $branch_of_service = readPostString('branch_of_service');

    $courses = readPostString('courses');

    $year_graduated = readPostString('year_graduated');

    $standing = readPostString('standing');


    /*
    |--------------------------------------------------------------------------
    | VERIFY CSRF TOKEN
    |--------------------------------------------------------------------------
    */

    $submittedToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($submittedToken) ||
        $submittedToken === '' ||
        empty($_SESSION['csrf_token']) ||
        !is_string($_SESSION['csrf_token']) ||
        !hash_equals(
            $_SESSION['csrf_token'],
            $submittedToken
        )
    ) {

        $errorMessage =
            "Invalid form request. Please refresh the page and try again.";

    }


    /*
    |--------------------------------------------------------------------------
    | VALIDATE ID
    |--------------------------------------------------------------------------
    */

    elseif (
        !ctype_digit((string) $id)
    ) {

        $errorMessage =
            "Invalid personnel ID.";

    } else {

        $id = (int) $id;


        if ($id <= 0) {

            $errorMessage =
                "Invalid personnel ID.";

        }


        /*
        |--------------------------------------------------------------------------
        | REQUIRED FIELDS
        |--------------------------------------------------------------------------
        */

        elseif (
            $rank === '' ||
            $name === '' ||
            $serial_number === '' ||
            $branch_of_service === '' ||
            $courses === '' ||
            $year_graduated === '' ||
            $standing === ''
        ) {

            $errorMessage =
                "All fields are required.";

        }

        elseif (
            textLength($name) > 255 ||
            textLength($serial_number) > 100 ||
            textLength($courses) > 255 ||
            textLength($standing) > 100
        ) {

            $errorMessage =
                "Some fields are too long. Shorten the name, serial number, course, or standing and try again.";

        }


        /*
        |--------------------------------------------------------------------------
        | VALIDATE YEAR
        |--------------------------------------------------------------------------
        */

        elseif (
            !ctype_digit($year_graduated)
        ) {

            $errorMessage =
                "Please select a valid graduation year.";

        } else {

            $year =
                (int) $year_graduated;

            $currentYear =
                (int) date('Y');


            if (
                $year < 1960 ||
                $year > $currentYear
            ) {

                $errorMessage =
                    "Please select a valid graduation year.";

            }

        }


        /*
        |--------------------------------------------------------------------------
        | UPDATE DATABASE
        |--------------------------------------------------------------------------
        */

        if ($errorMessage === '') {

            try {

                audit_ensure_table($connection);

                /*
                |--------------------------------------------------------------------------
                | START TRANSACTION
                |--------------------------------------------------------------------------
                */

                $connection->beginTransaction();


                /*
                |--------------------------------------------------------------------------
                | CHECK RECORD EXISTS
                |--------------------------------------------------------------------------
                */

                $checkStmt =
                    $connection->prepare(
                        "
                        SELECT
                            id
                        FROM military_personnel
                        WHERE id = :id
                        LIMIT 1
                        "
                    );


                $checkStmt->execute([
                    ':id' => $id
                ]);


                $existingRecord =
                    $checkStmt->fetch(PDO::FETCH_ASSOC);


                if (!$existingRecord) {

                    $connection->rollBack();

                    $errorMessage =
                        "Personnel record was not found.";

                } else {


                    /*
                    |--------------------------------------------------------------------------
                    | CHECK DUPLICATE SERIAL NUMBER
                    |--------------------------------------------------------------------------
                    |
                    | Prevent another personnel record from using
                    | the same serial number.
                    |
                    */

                    $duplicateStmt =
                        $connection->prepare(
                            "
                            SELECT
                                id
                            FROM military_personnel
                            WHERE serial_number = :serial_number
                            AND id <> :id
                            LIMIT 1
                            "
                        );


                    $duplicateStmt->execute([
                        ':serial_number' =>
                            $serial_number,

                        ':id' =>
                            $id
                    ]);


                    $duplicate =
                        $duplicateStmt->fetch(
                            PDO::FETCH_ASSOC
                        );


                    if ($duplicate) {

                        $connection->rollBack();

                        $errorMessage =
                            "The serial number is already registered to another personnel record.";

                    } else {


                        /*
                        |--------------------------------------------------------------------------
                        | UPDATE RECORD
                        |--------------------------------------------------------------------------
                        */

                        $sql = "
                            UPDATE military_personnel
                            SET
                                `rank` = :rank,
                                name = :name,
                                serial_number = :serial_number,
                                branch_of_service = :branch_of_service,
                                courses = :courses,
                                year_graduated = :year_graduated,
                                standing = :standing,
                                updated_at = CURRENT_TIMESTAMP
                            WHERE id = :id
                        ";


                        $stmt =
                            $connection->prepare($sql);


                        $stmt->execute([
                            ':rank' =>
                                $rank,

                            ':name' =>
                                $name,

                            ':serial_number' =>
                                $serial_number,

                            ':branch_of_service' =>
                                $branch_of_service,

                            ':courses' =>
                                $courses,

                            ':year_graduated' =>
                                $year,

                            ':standing' =>
                                $standing,

                            ':id' =>
                                $id
                        ]);

                        audit_log_activity(
                            $connection,
                            (int) $_SESSION['user_id'],
                            'personnel_updated',
                            $id,
                            'Updated a personnel record.'
                        );


                        /*
                        |--------------------------------------------------------------------------
                        | COMMIT
                        |--------------------------------------------------------------------------
                        */

                        $connection->commit();


                        /*
                        |--------------------------------------------------------------------------
                        | SUCCESS REDIRECT
                        |--------------------------------------------------------------------------
                        */

                        header(
                            "Location: personnel.php?updated=1"
                        );

                        exit;

                    }

                }


            } catch (Throwable $e) {


                /*
                |--------------------------------------------------------------------------
                | ROLLBACK IF NECESSARY
                |--------------------------------------------------------------------------
                */

                if (
                    $connection->inTransaction()
                ) {

                    $connection->rollBack();

                }


                /*
                |--------------------------------------------------------------------------
                | GENERIC ERROR
                |--------------------------------------------------------------------------
                */

                $errorMessage =
                    "Unable to update the personnel information.";

            }

        }

    }

}


/*
|--------------------------------------------------------------------------
| CURRENT YEAR
|--------------------------------------------------------------------------
*/

$currentYear =
    (int) date('Y');

?>

<!DOCTYPE html>

<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>
        Edit Personnel - CMO Training Squadron
    </title>


    <!-- =====================================================
         BOOTSTRAP
    ====================================================== -->

    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css"
    >


    <!-- =====================================================
         BOOTSTRAP ICONS
    ====================================================== -->

    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css"
    >


    <!-- =====================================================
         GOOGLE FONT
    ====================================================== -->

    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap"
        rel="stylesheet"
    >


    <style>

        /*
        |--------------------------------------------------------------------------
        | GLOBAL
        |--------------------------------------------------------------------------
        */

        * {
            box-sizing: border-box;
        }


        body {

            margin: 0;

            min-height: 100vh;

            background:
                radial-gradient(
                    circle at top left,
                    #021631 0%,
                    #05254d 45%,
                    #020b18 100%
                );

            color: #e6edf3;

            font-family:
                "Inter",
                "Segoe UI",
                sans-serif;

            overflow-x: hidden;

        }


        /*
        |--------------------------------------------------------------------------
        | HEADER
        |--------------------------------------------------------------------------
        */

        .paf-header {

            background:
                linear-gradient(
                    90deg,
                    #002b6b,
                    #0057b7
                );

            border-bottom:
                3px solid #ffd700;

            padding:
                12px 24px;

            display: flex;

            align-items: center;

            gap: 16px;

            color: #ffffff;

            box-shadow:
                0 6px 20px
                rgba(0, 0, 0, 0.4);

        }


        .paf-header img {

            width: 60px;

            height: 60px;

            object-fit: contain;

        }


        .paf-header-text h1 {

            margin: 0;

            font-size: 1.25rem;

            font-weight: 800;

            letter-spacing: 0.8px;

            text-transform: uppercase;

        }


        .paf-header-text span {

            display: block;

            margin-top: 3px;

            font-size: 0.82rem;

            opacity: 0.9;

        }


        /*
        |--------------------------------------------------------------------------
        | MAIN CONTAINER
        |--------------------------------------------------------------------------
        */

        .container-main {

            max-width: 900px;

            margin-top: 50px;

            margin-bottom: 50px;

            animation:
                slideIn
                0.6s
                ease-in-out;

        }


        @keyframes slideIn {

            from {

                opacity: 0;

                transform:
                    translateY(25px);

            }

            to {

                opacity: 1;

                transform:
                    translateY(0);

            }

        }


        /*
        |--------------------------------------------------------------------------
        | CARD
        |--------------------------------------------------------------------------
        */

        .edit-card {

            background:
                #0f1724;

            border:
                1px solid #1f3b63;

            border-radius:
                15px;

            overflow: hidden;

            box-shadow:
                0 15px 40px
                rgba(0, 0, 0, 0.55);

        }


        /*
        |--------------------------------------------------------------------------
        | CARD HEADER
        |--------------------------------------------------------------------------
        */

        .card-header-custom {

            background:
                linear-gradient(
                    90deg,
                    #003b88,
                    #0057b7
                );

            border-bottom:
                2px solid #ffd700;

            padding:
                18px 24px;

            display: flex;

            align-items: center;

            justify-content: space-between;

            gap: 15px;

        }


        .card-title {

            display: flex;

            align-items: center;

            gap: 10px;

            color: #ffffff;

            font-size: 1.05rem;

            font-weight: 700;

        }


        .card-title i {

            color: #ffd700;

            font-size: 1.25rem;

        }


        .record-id {

            color:
                rgba(255,255,255,0.75);

            font-size:
                0.82rem;

        }


        /*
        |--------------------------------------------------------------------------
        | CARD BODY
        |--------------------------------------------------------------------------
        */

        .card-body-custom {

            padding:
                30px;

        }


        /*
        |--------------------------------------------------------------------------
        | FORM LABEL
        |--------------------------------------------------------------------------
        */

        .form-label {

            color:
                #d0e2ff;

            font-size:
                0.9rem;

            font-weight:
                600;

            margin-bottom:
                8px;

        }


        /*
        |--------------------------------------------------------------------------
        | FORM CONTROLS
        |--------------------------------------------------------------------------
        */

        .form-control,
        .form-select {

            min-height:
                46px;

            color:
                #ffffff !important;

            background:
                rgba(0, 0, 0, 0.35) !important;

            border:
                1px solid #264b7c;

            border-radius:
                8px;

            padding:
                10px 13px;

            transition:
                border-color 0.2s ease,
                box-shadow 0.2s ease,
                transform 0.2s ease;

        }


        .form-control:focus,
        .form-select:focus {

            color:
                #ffffff !important;

            background:
                #071021 !important;

            border-color:
                #ffd700;

            box-shadow:
                0 0 0 3px
                rgba(255, 215, 0, 0.12);

            outline:
                none;

            transform:
                translateY(-1px);

        }


        .form-control::placeholder {

            color:
                rgba(255,255,255,0.45);

        }


        /*
        |--------------------------------------------------------------------------
        | SELECT
        |--------------------------------------------------------------------------
        */

        .form-select option {

            color:
                #ffffff;

            background:
                #17243a;

        }


        /* Refined edit-record layout */
        .container-main {
            max-width: 1040px;
            margin-top: clamp(28px, 5vh, 58px);
        }

        .paf-header {
            min-height: 96px;
            padding: 14px clamp(18px, 3vw, 42px);
            background: linear-gradient(112deg, #07336f 0%, #0756ad 58%, #0c6ac7 100%);
            border-bottom-width: 2px;
        }

        .paf-header img {
            width: 58px;
            height: 58px;
            padding: 4px;
            border: 1px solid rgba(255, 255, 255, .24);
            border-radius: 50%;
            background: rgba(255, 255, 255, .08);
        }

        .paf-header-text h1 {
            font-size: clamp(1rem, 1.5vw, 1.25rem);
            letter-spacing: .055em;
        }

        .paf-header-text span {
            color: #d5e7ff;
            font-size: .87rem;
        }

        .edit-card {
            border: 1px solid rgba(115, 163, 224, .22);
            border-radius: 18px;
            background: linear-gradient(155deg, #111c2d 0%, #0d1726 62%, #0c1929 100%);
            box-shadow: 0 24px 70px rgba(0, 0, 0, .42), 0 0 0 1px rgba(255, 255, 255, .025) inset;
        }

        .card-header-custom {
            min-height: 86px;
            padding: 20px 28px;
            background: linear-gradient(105deg, #083d7c, #075ab3);
            border-bottom: 2px solid #f0c94d;
        }

        .card-title {
            gap: 13px;
            font-size: 1.1rem;
        }

        .card-title i {
            display: grid;
            width: 40px;
            height: 40px;
            place-items: center;
            border: 1px solid rgba(255, 216, 83, .36);
            border-radius: 11px;
            background: rgba(255, 215, 0, .1);
            font-size: 1.15rem;
        }

        .card-title-copy {
            display: grid;
            gap: 4px;
        }

        .card-title-copy small {
            color: #c8dcf6;
            font-size: .78rem;
            font-weight: 400;
        }

        .record-id {
            padding: 8px 12px;
            border: 1px solid rgba(255, 255, 255, .15);
            border-radius: 999px;
            background: rgba(5, 22, 46, .22);
            color: #d6e8ff;
            white-space: nowrap;
        }

        .record-id strong {
            color: #fff;
        }

        .card-body-custom {
            padding: clamp(22px, 3.2vw, 36px);
        }

        .edit-personnel-form {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 20px 24px;
        }

        .edit-personnel-form > .mb-3 {
            min-width: 0;
            margin: 0 !important;
        }

        .edit-personnel-form > .mb-3:nth-of-type(2),
        .edit-personnel-form > .mb-3:nth-of-type(5),
        .edit-personnel-form > .form-actions,
        .edit-personnel-form > .alert {
            grid-column: 1 / -1;
        }

        .form-label {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 9px;
            color: #dce9fb;
            font-size: .88rem;
            font-weight: 650;
        }

        .edit-personnel-form .form-control,
        .edit-personnel-form .form-select {
            min-height: 50px;
            border: 1px solid #2a4567;
            border-radius: 10px;
            background: #091321 !important;
            box-shadow: 0 1px 0 rgba(255, 255, 255, .025) inset;
        }

        .edit-personnel-form .form-control:hover,
        .edit-personnel-form .form-select:hover {
            border-color: #41658f;
        }

        .edit-personnel-form .form-control:focus,
        .edit-personnel-form .form-select:focus {
            border-color: #56a6ff;
            box-shadow: 0 0 0 4px rgba(54, 143, 238, .15);
            transform: none;
        }

        .edit-personnel-form .form-select option {
            color: #f1f6ff;
            background: #101c2d;
        }

        .edit-personnel-form .form-actions {
            justify-content: flex-end;
            margin-top: 4px;
            padding-top: 20px;
            border-color: #25384f;
        }

        .edit-personnel-form .btn-cancel,
        .edit-personnel-form .btn-update {
            display: inline-flex;
            min-height: 46px;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 10px 20px;
            border-radius: 9px;
            font-weight: 700;
        }

        .edit-personnel-form .btn-cancel {
            border-color: #3b526e;
            color: #d4e2f3;
        }

        .edit-personnel-form .btn-cancel:hover {
            border-color: #84a9d4;
            background: rgba(132, 169, 212, .1);
            color: #fff;
        }

        .edit-personnel-form .btn-update {
            background: linear-gradient(105deg, #0879e6, #0a9ad0);
            box-shadow: 0 8px 20px rgba(0, 111, 211, .22);
        }

        .edit-personnel-form .btn-update:hover {
            background: linear-gradient(105deg, #1689f7, #11addf);
            box-shadow: 0 10px 24px rgba(0, 111, 211, .32);
        }

        .edit-personnel-form .alert-danger {
            margin: 0 !important;
            padding: 13px 16px;
        }

        @media (max-width: 640px) {
            .card-header-custom {
                align-items: flex-start;
                flex-direction: column;
                padding: 17px 20px;
            }

            .record-id {
                margin-left: 52px;
            }

            .edit-personnel-form {
                grid-template-columns: minmax(0, 1fr);
                gap: 17px;
            }

            .edit-personnel-form > .mb-3:nth-of-type(n),
            .edit-personnel-form > .form-actions,
            .edit-personnel-form > .alert {
                grid-column: 1;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                animation-duration: .01ms !important;
                transition-duration: .01ms !important;
            }
        }


        /*
        |--------------------------------------------------------------------------
        | ERROR
        |--------------------------------------------------------------------------
        */

        .alert-danger {

            color:
                #ffdede;

            background:
                rgba(220, 53, 69, 0.15);

            border:
                1px solid
                rgba(220, 53, 69, 0.45);

            border-radius:
                9px;

        }


        /*
        |--------------------------------------------------------------------------
        | BUTTON AREA
        |--------------------------------------------------------------------------
        */

        .form-actions {

            display: flex;

            justify-content:
                space-between;

            align-items:
                center;

            gap:
                12px;

            margin-top:
                30px;

            padding-top:
                22px;

            border-top:
                1px solid #1f3b63;

        }


        /*
        |--------------------------------------------------------------------------
        | UPDATE BUTTON
        |--------------------------------------------------------------------------
        */

        .btn-update {

            border: none;

            background:
                #0057b7;

            color:
                #ffffff;

            border-radius:
                8px;

            padding:
                11px 24px;

            font-weight:
                600;

            transition:
                all 0.2s ease;

        }


        .btn-update:hover {

            background:
                #003b88;

            color:
                #ffffff;

            box-shadow:
                0 0 14px
                rgba(255, 215, 0, 0.35);

            transform:
                translateY(-1px);

        }


        /*
        |--------------------------------------------------------------------------
        | CANCEL BUTTON
        |--------------------------------------------------------------------------
        */

        .btn-cancel {

            border:
                1px solid #ffd700;

            color:
                #ffd700;

            background:
                transparent;

            border-radius:
                8px;

            padding:
                10px 24px;

            font-weight:
                600;

            text-decoration:
                none;

            transition:
                all 0.2s ease;

        }


        .btn-cancel:hover {

            background:
                #ffd700;

            color:
                #001234;

        }


        /*
        |--------------------------------------------------------------------------
        | MOBILE
        |--------------------------------------------------------------------------
        */

        @media (max-width: 768px) {

            .paf-header {

                padding:
                    10px 15px;

            }


            .paf-header img {

                width:
                    50px;

                height:
                    50px;

            }


            .paf-header-text h1 {

                font-size:
                    1rem;

            }


            .paf-header-text span {

                font-size:
                    0.72rem;

            }


            .container-main {

                margin-top:
                    25px;

                margin-bottom:
                    25px;

                padding-left:
                    15px;

                padding-right:
                    15px;

            }


            .card-body-custom {

                padding:
                    20px;

            }


            .card-header-custom {

                padding:
                    15px 18px;

            }


            .form-actions {

                flex-direction:
                    column-reverse;

                align-items:
                    stretch;

            }


            .btn-update,
            .btn-cancel {

                width:
                    100%;

                text-align:
                    center;

            }

        }

    </style>

</head>


<body>


<!-- =========================================================
     HEADER
========================================================= -->

<header class="paf-header">


    <img
        src="cmo1.png"
        alt="CMO Training Squadron Logo"
    >


    <div class="paf-header-text">

        <h1>
            CMO Squadron Training
        </h1>

        <span>
            Student Database Information System
        </span>

    </div>

</header>


<!-- =========================================================
     MAIN
========================================================= -->

<main class="container container-main">


    <div class="edit-card">


        <!-- =================================================
             CARD HEADER
        ================================================== -->

        <div class="card-header-custom">


            <div class="card-title">

                <i class="bi bi-pencil-square"></i>

                <div class="card-title-copy">
                    <span>Edit Personnel Record</span>
                    <small>Update the personnel details below.</small>
                </div>

            </div>


            <?php if ($id !== ''): ?>

                <div class="record-id">

                    Record ID:
                    <strong><?= e($id); ?></strong>

                </div>

            <?php endif; ?>


        </div>


        <!-- =================================================
             CARD BODY
        ================================================== -->

        <div class="card-body-custom">


            <!-- =================================================
                 ERROR
            ================================================== -->

            <?php if ($errorMessage !== ''): ?>

                <div
                    class="alert alert-danger d-flex align-items-center gap-2 mb-4"
                    role="alert"
                >

                    <i class="bi bi-exclamation-triangle-fill"></i>

                    <span>
                        <?= e($errorMessage); ?>
                    </span>

                </div>

            <?php endif; ?>


            <!-- =================================================
                 FORM
            ================================================== -->

            <form
                method="POST"
                action="edit.php"
                autocomplete="off"
                class="edit-personnel-form"
            >


                <!-- CSRF -->

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e($_SESSION['csrf_token']); ?>"
                >


                <!-- ID -->

                <input
                    type="hidden"
                    name="id"
                    value="<?= e($id); ?>"
                >


                <!-- =================================================
                     RANK
                ================================================== -->

                <div class="mb-3">

                    <label
                        for="rank"
                        class="form-label"
                    >
                        Rank
                    </label>


                    <select
                        id="rank"
                        name="rank"
                        class="form-select"
                        required
                    >

                        <option value="">
                            -- Select Rank --
                        </option>


                        <option
                            value="Airman Basic"
                            <?= $rank === 'Airman Basic'
                                ? 'selected'
                                : ''; ?>
                        >
                            Airman Basic
                        </option>


                        <option
                            value="Airman"
                            <?= $rank === 'Airman'
                                ? 'selected'
                                : ''; ?>
                        >
                            Airman
                        </option>


                        <option
                            value="Airman First Class"
                            <?= $rank === 'Airman First Class'
                                ? 'selected'
                                : ''; ?>
                        >
                            Airman First Class
                        </option>


                        <option
                            value="Sergeant"
                            <?= $rank === 'Sergeant'
                                ? 'selected'
                                : ''; ?>
                        >
                            Sergeant
                        </option>


                        <option
                            value="Technical Sergeant"
                            <?= $rank === 'Technical Sergeant'
                                ? 'selected'
                                : ''; ?>
                        >
                            Technical Sergeant
                        </option>


                        <option
                            value="Master Sergeant"
                            <?= $rank === 'Master Sergeant'
                                ? 'selected'
                                : ''; ?>
                        >
                            Master Sergeant
                        </option>


                        <option
                            value="Senior Master Sergeant"
                            <?= $rank === 'Senior Master Sergeant'
                                ? 'selected'
                                : ''; ?>
                        >
                            Senior Master Sergeant
                        </option>


                        <option
                            value="Chief Master Sergeant"
                            <?= $rank === 'Chief Master Sergeant'
                                ? 'selected'
                                : ''; ?>
                        >
                            Chief Master Sergeant
                        </option>


                        <option
                            value="Lieutenant"
                            <?= $rank === 'Lieutenant'
                                ? 'selected'
                                : ''; ?>
                        >
                            Lieutenant
                        </option>


                        <option
                            value="Captain"
                            <?= $rank === 'Captain'
                                ? 'selected'
                                : ''; ?>
                        >
                            Captain
                        </option>


                        <option
                            value="Major"
                            <?= $rank === 'Major'
                                ? 'selected'
                                : ''; ?>
                        >
                            Major
                        </option>


                        <option
                            value="Lieutenant Colonel"
                            <?= $rank === 'Lieutenant Colonel'
                                ? 'selected'
                                : ''; ?>
                        >
                            Lieutenant Colonel
                        </option>


                        <option
                            value="Colonel"
                            <?= $rank === 'Colonel'
                                ? 'selected'
                                : ''; ?>
                        >
                            Colonel
                        </option>


                        <option
                            value="AW1C"
                            <?= $rank === 'AW1C'
                                ? 'selected'
                                : ''; ?>
                        >
                            AW1C
                        </option>


                        <option
                            value="A1C"
                            <?= $rank === 'A1C'
                                ? 'selected'
                                : ''; ?>
                        >
                            A1C
                        </option>


                        <option
                            value="A2C"
                            <?= $rank === 'A2C'
                                ? 'selected'
                                : ''; ?>
                        >
                            A2C
                        </option>


                        <option
                            value="Staff Sergeant"
                            <?= $rank === 'Staff Sergeant'
                                ? 'selected'
                                : ''; ?>
                        >
                            Staff Sergeant
                        </option>


                    </select>

                </div>


                <!-- =================================================
                     NAME
                ================================================== -->

                <div class="mb-3">

                    <label
                        for="name"
                        class="form-label"
                    >
                        Name
                    </label>


                    <input
                        type="text"
                        id="name"
                        name="name"
                        class="form-control"
                        value="<?= e($name); ?>"
                        maxlength="255"
                        required
                    >

                </div>


                <!-- =================================================
                     SERIAL NUMBER
                ================================================== -->

                <div class="mb-3">

                    <label
                        for="serial_number"
                        class="form-label"
                    >
                        Serial Number
                    </label>


                    <input
                        type="text"
                        id="serial_number"
                        name="serial_number"
                        class="form-control"
                        value="<?= e($serial_number); ?>"
                        maxlength="100"
                        required
                    >

                </div>


                <!-- =================================================
                     BRANCH
                ================================================== -->

                <div class="mb-3">

                    <label
                        for="branch_of_service"
                        class="form-label"
                    >
                        Branch of Service
                    </label>


                    <select
                        id="branch_of_service"
                        name="branch_of_service"
                        class="form-select"
                        required
                    >

                        <option value="">
                            -- Select Branch --
                        </option>


                        <option
                            value="Philippine Air Force"
                            <?= $branch_of_service === 'Philippine Air Force'
                                ? 'selected'
                                : ''; ?>
                        >
                            Philippine Air Force
                        </option>


                        <option
                            value="Philippine Army"
                            <?= $branch_of_service === 'Philippine Army'
                                ? 'selected'
                                : ''; ?>
                        >
                            Philippine Army
                        </option>


                        <option
                            value="Philippine Navy"
                            <?= $branch_of_service === 'Philippine Navy'
                                ? 'selected'
                                : ''; ?>
                        >
                            Philippine Navy
                        </option>


                        <option
                            value="Reserved Force"
                            <?= $branch_of_service === 'Reserved Force'
                                ? 'selected'
                                : ''; ?>
                        >
                            Reserved Force
                        </option>


                        <option
                            value="Others"
                            <?= $branch_of_service === 'Others'
                                ? 'selected'
                                : ''; ?>
                        >
                            Others
                        </option>


                    </select>

                </div>


                <!-- =================================================
                     COURSES
                ================================================== -->

                <div class="mb-3">

                    <label
                        for="courses"
                        class="form-label"
                    >
                        Course/s
                    </label>


                    <input
                        type="text"
                        id="courses"
                        name="courses"
                        class="form-control"
                        value="<?= e($courses); ?>"
                        maxlength="255"
                        required
                    >

                </div>


                <!-- =================================================
                     YEAR GRADUATED
                ================================================== -->

                <div class="mb-3">

                    <label
                        for="year_graduated"
                        class="form-label"
                    >
                        Year Graduated
                    </label>


                    <select
                        id="year_graduated"
                        name="year_graduated"
                        class="form-select"
                        required
                    >

                        <option value="">
                            -- Select Year --
                        </option>


                        <?php for (
                            $y = $currentYear;
                            $y >= 1960;
                            $y--
                        ): ?>

                            <option
                                value="<?= $y; ?>"
                                <?= (string) $year_graduated ===
                                    (string) $y
                                    ? 'selected'
                                    : ''; ?>
                            >
                                <?= $y; ?>
                            </option>

                        <?php endfor; ?>


                    </select>

                </div>


                <!-- =================================================
                     STANDING
                ================================================== -->

                <div class="mb-3">

                    <label
                        for="standing"
                        class="form-label"
                    >
                        Standing
                    </label>


                    <input
                        type="text"
                        id="standing"
                        name="standing"
                        class="form-control"
                        value="<?= e($standing); ?>"
                        maxlength="100"
                        required
                    >

                </div>


                <!-- =================================================
                     BUTTONS
                ================================================== -->

                <div class="form-actions">


                    <a
                        href="personnel.php"
                        class="btn-cancel"
                    >

                        <i class="bi bi-arrow-left"></i>

                        Cancel

                    </a>


                    <button
                        type="submit"
                        class="btn-update"
                    >

                        <i class="bi bi-check-lg"></i>

                        Update Personnel

                    </button>


                </div>


            </form>


        </div>

    </div>

</main>


<!-- =========================================================
     BOOTSTRAP JAVASCRIPT
========================================================= -->

<script
    src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"
></script>


</body>

</html>
