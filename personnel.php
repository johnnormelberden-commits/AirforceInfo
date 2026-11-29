<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| SESSION
|--------------------------------------------------------------------------
*/

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}


/*
|--------------------------------------------------------------------------
| LOGIN SECURITY
|--------------------------------------------------------------------------
|
| The user must have:
|
| 1. Successfully entered the correct username/password
| 2. Successfully entered the OTP
|
| verify-otp.php sets logged_in = true only after
| successful OTP verification.
|
*/

if (
    !isset($_SESSION['logged_in']) ||
    $_SESSION['logged_in'] !== true ||
    !isset($_SESSION['user_id']) ||
    !isset($_SESSION['username'])
) {

    header('Location: login.php?error=login_required');
    exit;
}

if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}


/*
|--------------------------------------------------------------------------
| DATABASE CONNECTION
|--------------------------------------------------------------------------
|
| db.php handles the TiDB / MySQL PDO connection.
|
*/

require_once 'db.php';


/*
|--------------------------------------------------------------------------
| DEFAULT VALUES
|--------------------------------------------------------------------------
*/

$personnel = [];
$personnelRecordCount = 0;
$searchTerm = isset($_GET['search']) && is_string($_GET['search'])
    ? trim($_GET['search'])
    : '';

$databaseError = false;
$databaseErrorMessage = "";


/*
|--------------------------------------------------------------------------
| LOAD PERSONNEL RECORDS
|--------------------------------------------------------------------------
*/

try {

    $personnelRecordCount = (int) $connection
        ->query('SELECT COUNT(*) FROM military_personnel')
        ->fetchColumn();

    /*
    |--------------------------------------------------------------------------
    | GET PERSONNEL RECORDS
    |--------------------------------------------------------------------------
    |
    | IMPORTANT:
    | `rank` is enclosed in backticks because this is TiDB/MySQL syntax.
    |
    */

    $sql = "
        SELECT
            id,
            `rank`,
            name,
            serial_number,
            branch_of_service,
            courses,
            year_graduated,
            standing,
            created_at,
            updated_at
        FROM military_personnel
    ";

    if ($searchTerm !== '') {
        $sql .= "
            WHERE CONCAT_WS(' ', id, `rank`, name, serial_number,
                branch_of_service, courses, year_graduated, standing) LIKE :search
        ";
    }

    $sql .= ' ORDER BY id DESC';
    $stmt = $connection->prepare($sql);
    $stmt->execute($searchTerm === '' ? [] : [':search' => '%' . $searchTerm . '%']);
    $personnel = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {

    /*
    |--------------------------------------------------------------------------
    | DATABASE ERROR
    |--------------------------------------------------------------------------
    |
    | Do not expose database credentials or SQL details.
    |
    */

    $databaseError = true;

    $databaseErrorMessage =
        "Unable to load personnel records from the database.";

    $personnel = [];
    $personnelRecordCount = 0;

}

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
        CMO Training Squadron - Military Personnel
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


    <!-- =====================================================
         DASHBOARD CSS
    ====================================================== -->

    <link
        rel="stylesheet"
        href="css/dashboard.css?v=16"
    >

</head>


<body class="personnel-records-page">


<!-- =========================================================
     MOBILE OVERLAY
========================================================= -->

<div
    class="sidebar-overlay"
    id="sidebarOverlay"
></div>


<!-- =========================================================
     SIDEBAR
========================================================= -->

<aside
    class="sidebar"
    id="sidebar"
>


    <!-- =====================================================
         SIDEBAR BRAND
    ====================================================== -->

    <div class="sidebar-brand">

        <div class="sidebar-logo">

            <img
                src="cmo1.png"
                alt="CMO Training Squadron"
            >

        </div>


        <div class="sidebar-brand-text">

            <strong>
                CMO TRAINING
            </strong>

            <span>
                SQUADRON
            </span>

        </div>

    </div>


    <!-- =====================================================
         NAVIGATION
    ====================================================== -->

    <div class="sidebar-section-title">
        NAVIGATION
    </div>


    <nav class="sidebar-nav">


        <!-- DASHBOARD -->

        <a
            href="index.php"
            class="nav-item"
        >

            <span class="nav-icon">
                <i class="bi bi-grid-1x2-fill"></i>
            </span>

            <span>
                Dashboard
            </span>

        </a>


        <!-- MILITARY PERSONNEL -->

        <a
            href="personnel.php"
            class="nav-item active personnel-nav-active"
        >

            <span class="nav-icon">
                <i class="bi bi-person-badge-fill"></i>
            </span>

            <span>
                Military Personnel
            </span>

        </a>


        <!-- STATISTICS -->

        <a
            href="statistics.php"
            class="nav-item"
        >

            <span class="nav-icon">
                <i class="bi bi-bar-chart-fill"></i>
            </span>

            <span>
                Statistics
            </span>

        </a>


        <!-- COPY FILE -->

        <div class="nav-dropdown">

            <button
                type="button"
                class="nav-item nav-dropdown-toggle"
                id="copyFileToggle"
            >

                <span class="nav-icon">
                    <i class="bi bi-file-earmark-arrow-down-fill"></i>
                </span>

                <span>
                    Copy File
                </span>

                <i class="bi bi-chevron-down nav-chevron"></i>

            </button>


            <div
                class="nav-submenu"
                id="copyFileMenu"
            >

                <a
                    href="#"
                    id="exportExcel"
                >

                    <i class="bi bi-file-earmark-excel"></i>

                    Export to Excel

                </a>


                <a
                    href="#"
                    id="exportPDF"
                >

                    <i class="bi bi-file-earmark-pdf"></i>

                    Export to PDF

                </a>


                <a
                    href="#"
                    id="exportPrint"
                >

                    <i class="bi bi-printer"></i>

                    Print Table

                </a>

            </div>

        </div>

    </nav>


    <!-- =====================================================
         MANAGEMENT
    ====================================================== -->

    <div class="sidebar-section-title management-title">
        MANAGEMENT
    </div>


    <nav class="sidebar-nav">


        <!-- ADD PERSONNEL -->

        <a
            href="create.php"
            class="nav-item add-personnel-nav"
        >

            <span class="nav-icon">
                <i class="bi bi-person-plus-fill"></i>
            </span>

            <span>
                Add New Personnel
            </span>

        </a>


        <!-- CHANGE PASSWORD -->

        <a
            href="change_password.php"
            class="nav-item"
        >

            <span class="nav-icon">
                <i class="bi bi-key-fill"></i>
            </span>

            <span>
                Change Password
            </span>

        </a>

    </nav>


    <!-- =====================================================
         SIDEBAR BOTTOM
    ====================================================== -->

    <div class="sidebar-bottom">


        <div class="system-status">

            <span class="status-dot"></span>

            System Online

        </div>


        <a
            href="logout.php"
            class="logout-nav"
        >

            <i class="bi bi-box-arrow-right"></i>

            Logout

        </a>

    </div>

</aside>


<!-- =========================================================
     MAIN WRAPPER
========================================================= -->

<div class="main-wrapper">


    <!-- =====================================================
         TOP HEADER
    ====================================================== -->

    <header class="topbar">


        <!-- MOBILE MENU -->

        <button
            type="button"
            class="mobile-menu-btn"
            id="mobileMenuBtn"
        >

            <i class="bi bi-list"></i>

        </button>


        <!-- HEADER TITLE -->

        <div class="topbar-title">

            <span>
                CMO Training Squadron
            </span>

            <small>
                Student Database Information System
            </small>

        </div>


        <!-- HEADER RIGHT -->

        <div class="topbar-right">


            <!-- NOTIFICATION -->

            <button
                type="button"
                class="header-icon-btn"
                title="Notifications"
            >

                <i class="bi bi-bell"></i>

            </button>


            <!-- USER -->

            <div class="user-menu">


                <div class="user-avatar">

                    <i class="bi bi-person-fill"></i>

                </div>


                <div class="user-info">

                    <strong>
                        <?= htmlspecialchars(
                            $_SESSION['username'],
                            ENT_QUOTES,
                            'UTF-8'
                        ); ?>
                    </strong>

                    <span>
                        Administrator
                    </span>

                </div>

            </div>

        </div>

    </header>


    <!-- =====================================================
         PAGE CONTENT
    ====================================================== -->

    <main class="page-content">


        <!-- =================================================
             WELCOME
        ================================================== -->

        <div class="page-heading">


            <div>

                <div class="page-label">
                    CMO INFORMATION SYSTEM
                </div>


                <h1>
                    Military Personnel
                </h1>


                <p>

                    Welcome back,

                    <strong>
                        <?= htmlspecialchars(
                            $_SESSION['username'],
                            ENT_QUOTES,
                            'UTF-8'
                        ); ?>
                    </strong>.

                    Search, review, edit, and remove personnel records.

                </p>

            </div>


            <a
                href="create.php"
                class="add-button"
            >

                <i class="bi bi-plus-lg"></i>

                Add New Personnel

            </a>

        </div>


        <!-- =================================================
             SUCCESS MESSAGES
        ================================================== -->

        <?php if (isset($_GET['deleted'])): ?>

            <div class="success-message">

                <i class="bi bi-check-circle-fill"></i>

                Record deleted successfully.

            </div>

        <?php endif; ?>


        <?php if (isset($_GET['updated'])): ?>

            <div class="success-message">

                <i class="bi bi-check-circle-fill"></i>

                Record updated successfully.

            </div>

        <?php endif; ?>


        <?php if (isset($_GET['created'])): ?>

            <div class="success-message">

                <i class="bi bi-check-circle-fill"></i>

                Personnel record added successfully.

            </div>

        <?php endif; ?>

        <?php if (isset($_GET['error'])): ?>

            <div class="alert alert-danger" role="alert">

                <?php
                switch ((string) $_GET['error']) {
                    case 'csrf':
                        echo 'Your session expired. Refresh the page and try again.';
                        break;
                    case 'invalid_id':
                        echo 'The selected personnel record ID is invalid.';
                        break;
                    case 'record_not_found':
                        echo 'That personnel record no longer exists.';
                        break;
                    case 'delete_failed':
                        echo 'The personnel record could not be deleted. Please try again.';
                        break;
                    default:
                        echo 'The requested action could not be completed.';
                        break;
                }
                ?>

            </div>

        <?php endif; ?>


        <!-- =================================================
             DATABASE ERROR
        ================================================== -->

        <?php if ($databaseError): ?>

            <div
                class="alert alert-danger"
                role="alert"
            >

                <i class="bi bi-exclamation-triangle-fill"></i>

                <?= htmlspecialchars(
                    $databaseErrorMessage,
                    ENT_QUOTES,
                    'UTF-8'
                ); ?>

            </div>

        <?php endif; ?>


        <!-- =================================================
             PERSONNEL SECTION
        ================================================== -->

        <section
            class="content-card"
            id="personnel"
        >


            <!-- CARD HEADER -->

            <div class="content-card-header">


                <div>

                    <h2>
                        Military Personnel Information
                    </h2>

                    <p>All personnel records are listed below. Use Search to find a record, or choose Update or Delete in its Action column.</p>

                </div>


            </div>


            <p class="personnel-results-count"><i class="bi bi-list-check" aria-hidden="true"></i>
                <?php if ($searchTerm !== ''): ?>
                    Showing <strong><?= count($personnel); ?></strong> matching record<?= count($personnel) === 1 ? '' : 's'; ?> of <strong><?= $personnelRecordCount; ?></strong> total personnel records.
                <?php else: ?>
                    Showing all <strong><?= count($personnel); ?></strong> of <strong><?= $personnelRecordCount; ?></strong> personnel records.
                <?php endif; ?>
            </p>

            <form class="personnel-fallback-controls" id="personnelFallbackControls" method="GET" action="personnel.php" role="search">
                <div class="personnel-search-group">
                    <label class="fallback-search" for="personnelSearch">Search personnel</label>
                    <div class="personnel-search-input-group">
                        <i class="bi bi-search" aria-hidden="true"></i>
                        <input id="personnelSearch" name="search" type="search" placeholder="Name, rank, serial number, branch, course..." value="<?= htmlspecialchars($searchTerm, ENT_QUOTES, 'UTF-8'); ?>">
                        <button type="submit" class="personnel-search-submit">Search</button>
                    </div>
                </div>
                <?php if ($searchTerm !== ''): ?>
                    <a class="personnel-search-clear" href="personnel.php">Show all <?= $personnelRecordCount; ?> records</a>
                <?php endif; ?>
            </form>


            <!-- Server-rendered records view, independent of table plugins. -->
            <div class="personnel-list-scroll">
                <div class="personnel-list-grid" role="table" aria-label="Military personnel records">
                    <div class="personnel-list-header" role="row">
                        <div role="columnheader">ID</div>
                        <div role="columnheader">Rank</div>
                        <div role="columnheader">Name</div>
                        <div role="columnheader">Serial Number</div>
                        <div role="columnheader">Branch of Service</div>
                        <div role="columnheader">Courses</div>
                        <div role="columnheader">Year Graduated</div>
                        <div role="columnheader">Standing</div>
                        <div role="columnheader">Created At</div>
                        <div role="columnheader">Updated At</div>
                        <div role="columnheader">Actions</div>
                    </div>
                    <?php foreach ($personnel as $row): ?>
                        <div class="personnel-list-row" role="row">
                            <div role="cell" class="personnel-list-id"><?= htmlspecialchars((string) $row['id'], ENT_QUOTES, 'UTF-8'); ?></div>
                            <div role="cell"><?= htmlspecialchars((string) ($row['rank'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></div>
                            <div role="cell" class="personnel-list-name"><?= htmlspecialchars((string) ($row['name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></div>
                            <div role="cell"><?= htmlspecialchars((string) ($row['serial_number'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></div>
                            <div role="cell"><?= htmlspecialchars((string) ($row['branch_of_service'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></div>
                            <div role="cell"><?= htmlspecialchars((string) ($row['courses'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></div>
                            <div role="cell"><?= htmlspecialchars((string) ($row['year_graduated'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></div>
                            <div role="cell"><span class="standing-badge"><?= htmlspecialchars((string) ($row['standing'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></span></div>
                            <div role="cell"><?= !empty($row['created_at']) && strtotime((string) $row['created_at']) !== false ? htmlspecialchars(date('M d, Y', strtotime((string) $row['created_at'])), ENT_QUOTES, 'UTF-8') : '—'; ?></div>
                            <div role="cell"><?= !empty($row['updated_at']) && strtotime((string) $row['updated_at']) !== false ? htmlspecialchars(date('M d, Y', strtotime((string) $row['updated_at'])), ENT_QUOTES, 'UTF-8') : '—'; ?></div>
                            <div role="cell" class="personnel-list-actions">
                                <a class="action-btn edit" href="edit.php?id=<?= urlencode((string) $row['id']); ?>" aria-label="Edit <?= htmlspecialchars((string) ($row['name'] ?? 'personnel record'), ENT_QUOTES, 'UTF-8'); ?>">Update</a>
                                <button type="button" class="action-btn delete btn-delete" data-id="<?= htmlspecialchars((string) $row['id'], ENT_QUOTES, 'UTF-8'); ?>" data-name="<?= htmlspecialchars((string) ($row['name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">Delete</button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    <?php if (empty($personnel) && !$databaseError): ?>
                        <div class="personnel-list-empty" role="row">
                            <div role="cell"><?= $searchTerm !== '' ? 'No matching personnel. Try a different search.' : 'No personnel records yet.'; ?></div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>


            <!-- =================================================
                 TABLE
            ================================================== -->

            <div class="table-container">


                <table
                    id="personnelTable"
                    class="table personnel-table"
                >

                    <colgroup>
                        <col style="width: 72px">
                        <col style="width: 118px">
                        <col style="width: 160px">
                        <col style="width: 122px">
                        <col style="width: 155px">
                        <col style="width: 112px">
                        <col style="width: 122px">
                        <col style="width: 100px">
                        <col style="width: 126px">
                        <col style="width: 126px">
                        <col style="width: 110px">
                    </colgroup>


                    <thead>

                        <tr>

                            <th>ID</th>

                            <th>Rank</th>

                            <th>Name</th>

                            <th>Serial Number</th>

                            <th>Branch of Service</th>

                            <th>Courses</th>

                            <th>Year Graduated</th>

                            <th>Standing</th>

                            <th>Created At</th>

                            <th>Updated At</th>

                            <th class="actions-column">Action</th>

                        </tr>

                    </thead>


                    <tbody>


                    <?php foreach ($personnel as $row): ?>


                        <tr>


                            <!-- ID -->

                            <td>

                                <span class="id-badge">

                                    <?= htmlspecialchars(
                                        (string) $row['id'],
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ); ?>

                                </span>

                            </td>


                            <!-- RANK -->

                            <td>

                                <span class="rank-text">

                                    <?= htmlspecialchars(
                                        $row['rank'] ?? '',
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ); ?>

                                </span>

                            </td>


                            <!-- NAME -->

                            <td class="person-name">

                                <?= htmlspecialchars(
                                    $row['name'] ?? '',
                                    ENT_QUOTES,
                                    'UTF-8'
                                ); ?>

                            </td>


                            <!-- SERIAL NUMBER -->

                            <td>

                                <?= htmlspecialchars(
                                    $row['serial_number'] ?? '',
                                    ENT_QUOTES,
                                    'UTF-8'
                                ); ?>

                            </td>


                            <!-- BRANCH -->

                            <td>

                                <?= htmlspecialchars(
                                    $row['branch_of_service'] ?? '',
                                    ENT_QUOTES,
                                    'UTF-8'
                                ); ?>

                            </td>


                            <!-- COURSES -->

                            <td>

                                <?= htmlspecialchars(
                                    $row['courses'] ?? '',
                                    ENT_QUOTES,
                                    'UTF-8'
                                ); ?>

                            </td>


                            <!-- YEAR GRADUATED -->

                            <td>

                                <?= htmlspecialchars(
                                    $row['year_graduated'] ?? '',
                                    ENT_QUOTES,
                                    'UTF-8'
                                ); ?>

                            </td>


                            <!-- STANDING -->

                            <td>

                                <?php

                                $standing =
                                    trim(
                                        $row['standing'] ?? ''
                                    );

                                $standingClass =
                                    strtolower(
                                        preg_replace(
                                            '/[^a-zA-Z0-9]+/',
                                            '-',
                                            $standing
                                        )
                                    );

                                ?>


                                <span
                                    class="standing-badge <?= htmlspecialchars(
                                        $standingClass,
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ); ?>"
                                >

                                    <?= htmlspecialchars(
                                        $standing,
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ); ?>

                                </span>

                            </td>


                            <!-- CREATED -->

                            <td class="date-cell">

                                <?php

                                if (
                                    !empty(
                                        $row['created_at']
                                    )
                                ) {

                                    $createdTimestamp =
                                        strtotime(
                                            $row['created_at']
                                        );

                                    if (
                                        $createdTimestamp !== false
                                    ) {

                                        echo htmlspecialchars(
                                            date(
                                                'M d, Y',
                                                $createdTimestamp
                                            ),
                                            ENT_QUOTES,
                                            'UTF-8'
                                        );

                                    }

                                }

                                ?>

                            </td>


                            <!-- UPDATED -->

                            <td class="date-cell">

                                <?php

                                if (
                                    !empty(
                                        $row['updated_at']
                                    )
                                ) {

                                    $updatedTimestamp =
                                        strtotime(
                                            $row['updated_at']
                                        );

                                    if (
                                        $updatedTimestamp !== false
                                    ) {

                                        echo htmlspecialchars(
                                            date(
                                                'M d, Y',
                                                $updatedTimestamp
                                            ),
                                            ENT_QUOTES,
                                            'UTF-8'
                                        );

                                    }

                                }

                                ?>

                            </td>


                            <!-- ACTION -->

                            <td class="actions-column">

                                <div class="action-buttons" style="display:flex;flex-direction:column;align-items:center;gap:4px;">


                                    <!-- EDIT -->

                                    <a
                                        href="edit.php?id=<?= urlencode(
                                            $row['id']
                                        ); ?>"
                                        class="action-btn edit"
                                        title="Edit"
                                        aria-label="Edit <?= htmlspecialchars($row['name'] ?? 'personnel record', ENT_QUOTES, 'UTF-8'); ?>"
                                        style="display:inline-flex;align-items:center;justify-content:center;width:70px;height:30px;padding:0 6px;border:0;border-radius:5px;background:#078bef;color:#fff;text-decoration:none;font-size:12px;"
                                    >

                                        <i class="bi bi-pencil" aria-hidden="true"></i>
                                        <span>Update</span>

                                    </a>


                                    <!-- DELETE -->

                                    <button
                                        type="button"
                                        class="action-btn delete btn-delete"
                                        data-id="<?= htmlspecialchars(
                                            (string) $row['id'],
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ); ?>"
                                        data-name="<?= htmlspecialchars(
                                            $row['name'] ?? '',
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ); ?>"
                                        title="Delete"
                                        aria-label="Delete <?= htmlspecialchars($row['name'] ?? 'personnel record', ENT_QUOTES, 'UTF-8'); ?>"
                                        style="display:inline-flex;align-items:center;justify-content:center;width:70px;height:30px;padding:0 6px;border:0;border-radius:5px;background:#dc3545;color:#fff;font-size:12px;"
                                    >

                                        <i class="bi bi-trash" aria-hidden="true"></i>
                                        <span>Delete</span>

                                    </button>

                                </div>

                            </td>

                        </tr>


                    <?php endforeach; ?>


                    <?php if (empty($personnel) && !$databaseError): ?>

                        <tr>

                            <td
                                colspan="11"
                                class="text-center py-4"
                            >

                                <div class="personnel-empty-state">
                                    <span class="personnel-empty-icon" aria-hidden="true"><i class="bi bi-people"></i></span>
                                    <strong><?= $searchTerm !== '' ? 'No matching personnel' : 'No personnel records yet'; ?></strong>
                                    <span><?= $searchTerm !== '' ? 'Try another name, rank, serial number, or keyword.' : 'Personnel records will appear here after they are added.'; ?></span>
                                </div>

                            </td>

                        </tr>

                    <?php endif; ?>


                    </tbody>

                </table>

            </div>

        </section>

    </main>

</div>


<!-- =========================================================
     DELETE MODAL
========================================================= -->

<div
    class="modal fade"
    id="deleteModal"
    tabindex="-1"
    aria-hidden="true"
>


    <div class="modal-dialog modal-dialog-centered">


        <div class="modal-content delete-modal">


            <div class="modal-header">


                <h5 class="modal-title">

                    <i class="bi bi-exclamation-triangle-fill"></i>

                    Confirm Deletion

                </h5>


                <button
                    type="button"
                    class="btn-close"
                    data-bs-dismiss="modal"
                    aria-label="Close"
                ></button>

            </div>


            <div class="modal-body">

                <p>
                    Are you sure you want to delete this personnel record?
                </p>


                <strong id="deletePersonName"></strong>

            </div>


            <div class="modal-footer">


                <button
                    type="button"
                    class="modal-cancel"
                    data-bs-dismiss="modal"
                >

                    Cancel

                </button>


                <form id="deleteForm" action="delete.php" method="POST" class="m-0">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="id" id="deleteRecordId" value="">
                    <button type="submit" id="confirmDeleteBtn" class="modal-delete">

                    Delete Record

                    </button>
                </form>

            </div>

        </div>

    </div>

</div>


<!-- =========================================================
     JAVASCRIPT LIBRARIES
========================================================= -->

<!-- Bootstrap -->

<script
    src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"
></script>


<!-- =========================================================
     CUSTOM DASHBOARD JAVASCRIPT
========================================================= -->

<script
    src="js/dashboard.js?v=10"
></script>

<script>
const exportPersonnelCsv = () => {
    const table = document.getElementById('personnelTable');
    const rows = Array.from(table.querySelectorAll('tr'));
    const csv = '\uFEFF' + rows.map((row) =>
        Array.from(row.cells).slice(0, -1).map((cell) =>
            '"' + (cell.innerText || cell.textContent || '').trim().replace(/"/g, '""') + '"'
        ).join(',')
    ).join('\r\n');
    const url = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }));
    const link = document.createElement('a');
    link.href = url;
    link.download = 'CMO_Training_Squadron_Personnel.csv';
    link.click();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
};

document.getElementById('exportExcel')?.addEventListener('click', (event) => {
    event.preventDefault();
    exportPersonnelCsv();
});
['exportPDF', 'exportPrint'].forEach((id) => {
    document.getElementById(id)?.addEventListener('click', (event) => {
        event.preventDefault();
        window.print();
    });
});

document.querySelectorAll('.btn-delete').forEach((button) => {
    button.addEventListener('click', () => {
        document.getElementById('deleteRecordId').value = button.dataset.id || '';
        document.getElementById('deletePersonName').textContent = button.dataset.name || '';
        bootstrap.Modal.getOrCreateInstance(
            document.getElementById('deleteModal')
        ).show();
    });
});

// The server-side query already returns every matching record. Normalize the
// table after page scripts run so stale client-side table state cannot hide rows.
document.addEventListener('DOMContentLoaded', () => {
    const personnelTable = document.getElementById('personnelTable');
    const personnelBody = personnelTable?.tBodies[0];
    if (!personnelBody) return;

    Array.from(personnelBody.rows).forEach((row) => {
        row.removeAttribute('hidden');
        row.style.removeProperty('display');
        row.style.setProperty('display', 'table-row', 'important');
        row.style.setProperty('visibility', 'visible', 'important');
    });
});
</script>


</body>

</html>
