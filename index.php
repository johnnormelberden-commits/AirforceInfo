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

$totalPersonnel = 0;
$totalCourses   = 0;
$totalBranches  = 0;

$calendarEvents = [];

$requestedMonth = trim((string) ($_GET['month'] ?? date('Y-m')));
$calendarMonth = DateTimeImmutable::createFromFormat('!Y-m', $requestedMonth);
if (!$calendarMonth || $calendarMonth->format('Y-m') !== $requestedMonth) {
    $calendarMonth = new DateTimeImmutable('first day of this month');
}

$monthStart = $calendarMonth->format('Y-m-01');
$nextMonthStart = $calendarMonth->modify('first day of next month')->format('Y-m-d');
$calendarMonthLabel = $calendarMonth->format('F Y');
$previousMonth = $calendarMonth->modify('-1 month')->format('Y-m');
$nextMonth = $calendarMonth->modify('+1 month')->format('Y-m');

$databaseError = false;
$databaseErrorMessage = "";


/*
|--------------------------------------------------------------------------
| LOAD DASHBOARD DATA
|--------------------------------------------------------------------------
*/

try {

    /*
    |--------------------------------------------------------------------------
    | TOTAL PERSONNEL
    |--------------------------------------------------------------------------
    */

    $stmt = $connection->query("
        SELECT COUNT(*)
        FROM military_personnel
    ");

    $totalPersonnel = (int) $stmt->fetchColumn();


    /*
    |--------------------------------------------------------------------------
    | TOTAL COURSES
    |--------------------------------------------------------------------------
    */

    $stmt = $connection->query("
        SELECT COUNT(DISTINCT courses)
        FROM military_personnel
        WHERE courses IS NOT NULL
        AND TRIM(courses) <> ''
    ");

    $totalCourses = (int) $stmt->fetchColumn();


    /*
    |--------------------------------------------------------------------------
    | TOTAL BRANCHES
    |--------------------------------------------------------------------------
    */

    $stmt = $connection->query("
        SELECT COUNT(DISTINCT branch_of_service)
        FROM military_personnel
        WHERE branch_of_service IS NOT NULL
        AND TRIM(branch_of_service) <> ''
    ");

    $totalBranches = (int) $stmt->fetchColumn();


    $calendarStmt = $connection->prepare("
        SELECT
            id,
            name,
            DATE_FORMAT(created_at, '%Y-%m-%d') AS added_date
        FROM military_personnel
        WHERE created_at >= :month_start
          AND created_at < :next_month_start
        ORDER BY created_at DESC, id DESC
    ");
    $calendarStmt->execute([
        ':month_start' => $monthStart,
        ':next_month_start' => $nextMonthStart,
    ]);
    $calendarEvents = $calendarStmt->fetchAll(PDO::FETCH_ASSOC);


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

    error_log('DASHBOARD DATABASE ERROR: ' . $e->getMessage());

    $databaseErrorMessage =
        "Unable to load dashboard analytics or calendar data.";

    $totalPersonnel = 0;
    $totalCourses   = 0;
    $totalBranches  = 0;

    $calendarEvents = [];

}

$calendarPersonnelByDate = [];
foreach ($calendarEvents as $calendarEvent) {
    $addedDate = (string) ($calendarEvent['added_date'] ?? '');
    if ($addedDate !== '') {
        $calendarPersonnelByDate[$addedDate][] = $calendarEvent;
    }
}

$daysInMonth = (int) $calendarMonth->format('t');
$leadingCalendarCells = (int) $calendarMonth->format('N') - 1;
$calendarCells = array_merge(
    array_fill(0, $leadingCalendarCells, null),
    range(1, $daysInMonth)
);
while (count($calendarCells) % 7 !== 0) {
    $calendarCells[] = null;
}

$requestedDay = (string) ($_GET['day'] ?? '');
$selectedDate = $calendarMonth->format('Y-m') === date('Y-m')
    ? date('Y-m-d')
    : $calendarMonth->format('Y-m-01');
$validRequestedDay = DateTimeImmutable::createFromFormat('!Y-m-d', $requestedDay);
if (
    $validRequestedDay &&
    $validRequestedDay->format('Y-m-d') === $requestedDay &&
    $validRequestedDay->format('Y-m') === $calendarMonth->format('Y-m')
) {
    $selectedDate = $requestedDay;
}
$selectedDayPersonnel = $calendarPersonnelByDate[$selectedDate] ?? [];
$calendarChartValues = [];
foreach (range(1, $daysInMonth) as $chartDay) {
    $chartDate = $calendarMonth->format('Y-m') . '-' . str_pad((string) $chartDay, 2, '0', STR_PAD_LEFT);
    $calendarChartValues[] = count($calendarPersonnelByDate[$chartDate] ?? []);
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
        CMO Training Squadron - Dashboard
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
        href="css/dashboard.css?v=7"
    >

</head>


<body>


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
            class="nav-item active"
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
            class="nav-item"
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
                    Dashboard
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

                    Here's an overview of the personnel database.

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
             STATISTICS CARDS
        ================================================== -->

        <section class="stats-grid">


            <!-- TOTAL PERSONNEL -->

            <div class="stat-card">


                <div class="stat-icon blue">

                    <i class="bi bi-people-fill"></i>

                </div>


                <div class="stat-content">

                    <span>
                        TOTAL PERSONNEL
                    </span>

                    <strong>
                        <?= number_format($totalPersonnel); ?>
                    </strong>

                    <small>
                        Registered personnel
                    </small>

                </div>

            </div>


            <!-- TOTAL COURSES -->

            <div class="stat-card">


                <div class="stat-icon cyan">

                    <i class="bi bi-mortarboard-fill"></i>

                </div>


                <div class="stat-content">

                    <span>
                        COURSES
                    </span>

                    <strong>
                        <?= number_format($totalCourses); ?>
                    </strong>

                    <small>
                        Registered courses
                    </small>

                </div>

            </div>


            <!-- BRANCHES -->

            <div class="stat-card">


                <div class="stat-icon purple">

                    <i class="bi bi-diagram-3-fill"></i>

                </div>


                <div class="stat-content">

                    <span>
                        BRANCHES
                    </span>

                    <strong>
                        <?= number_format($totalBranches); ?>
                    </strong>

                    <small>
                        Branches represented
                    </small>

                </div>

            </div>

        </section>


        <section class="dashboard-analytics-grid">
            <article class="calendar-panel" id="personnelCalendar">
                <div class="dashboard-panel-heading">
                    <div>
                        <span class="section-label">PERSONNEL ACTIVITY</span>
                        <h2>Added personnel calendar</h2>
                        <p>Click any date to see who was added. Use the arrows to move between months.</p>
                    </div>
                    <a class="text-link" href="statistics.php">View full analytics <i class="bi bi-arrow-right"></i></a>
                </div>

                <div class="calendar-toolbar">
                    <a class="calendar-nav-button" href="?month=<?= htmlspecialchars($previousMonth, ENT_QUOTES, 'UTF-8'); ?>#personnelCalendar" aria-label="Previous month" title="Previous month"><i class="bi bi-chevron-left" aria-hidden="true"></i></a>
                    <h3><?= htmlspecialchars($calendarMonthLabel, ENT_QUOTES, 'UTF-8'); ?></h3>
                    <div class="calendar-toolbar-actions">
                        <a class="calendar-nav-button" href="?month=<?= htmlspecialchars($nextMonth, ENT_QUOTES, 'UTF-8'); ?>#personnelCalendar" aria-label="Next month" title="Next month"><i class="bi bi-chevron-right" aria-hidden="true"></i></a>
                        <a class="calendar-today-button" href="?month=<?= htmlspecialchars(date('Y-m'), ENT_QUOTES, 'UTF-8'); ?>&amp;day=<?= htmlspecialchars(date('Y-m-d'), ENT_QUOTES, 'UTF-8'); ?>#personnelCalendar">Today</a>
                    </div>
                </div>

                <div class="calendar-grid" role="grid" aria-label="Personnel additions for <?= htmlspecialchars($calendarMonthLabel, ENT_QUOTES, 'UTF-8'); ?>">
                    <?php foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $weekday): ?>
                        <div class="calendar-weekday" role="columnheader"><?= $weekday ?></div>
                    <?php endforeach; ?>
                    <?php foreach ($calendarCells as $calendarCell): ?>
                        <?php if ($calendarCell === null): ?>
                            <div class="calendar-day calendar-day-empty" role="gridcell" aria-hidden="true"></div>
                        <?php else: ?>
                            <?php
                            $calendarDate = $calendarMonth->format('Y-m') . '-' . str_pad((string) $calendarCell, 2, '0', STR_PAD_LEFT);
                            $dayPersonnelCount = count($calendarPersonnelByDate[$calendarDate] ?? []);
                            $isSelectedDate = $calendarDate === $selectedDate;
                            ?>
                            <a
                                class="calendar-day<?= $dayPersonnelCount > 0 ? ' has-personnel' : ''; ?><?= $isSelectedDate ? ' is-selected' : ''; ?>"
                                <?= $isSelectedDate ? 'aria-current="date"' : ''; ?>
                                aria-label="<?= htmlspecialchars(date('l, F j, Y', strtotime($calendarDate)) . ($dayPersonnelCount > 0 ? ', ' . $dayPersonnelCount . ' personnel added' : ''), ENT_QUOTES, 'UTF-8'); ?>"
                                title="<?= htmlspecialchars(date('F j, Y', strtotime($calendarDate)) . ($dayPersonnelCount > 0 ? ' — ' . $dayPersonnelCount . ' personnel added' : ''), ENT_QUOTES, 'UTF-8'); ?>"
                                href="?month=<?= htmlspecialchars($calendarMonth->format('Y-m'), ENT_QUOTES, 'UTF-8'); ?>&amp;day=<?= htmlspecialchars($calendarDate, ENT_QUOTES, 'UTF-8'); ?>#personnelCalendar"
                            >
                                <span class="calendar-day-number"><?= (int) $calendarCell; ?></span>
                                <?php if ($dayPersonnelCount > 0): ?>
                                    <span class="calendar-day-count"><?= $dayPersonnelCount; ?> added</span>
                                <?php endif; ?>
                            </a>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>

                <div class="calendar-day-details">
                    <h3><?= htmlspecialchars(date('F j, Y', strtotime($selectedDate)), ENT_QUOTES, 'UTF-8'); ?></h3>
                    <?php if ($selectedDayPersonnel): ?>
                        <p><?= count($selectedDayPersonnel); ?> personnel record<?= count($selectedDayPersonnel) === 1 ? '' : 's'; ?> added on this day.</p>
                        <ul>
                            <?php foreach ($selectedDayPersonnel as $addedPerson): ?>
                                <li>
                                    <span><?= htmlspecialchars((string) ($addedPerson['name'] ?? 'Unnamed personnel'), ENT_QUOTES, 'UTF-8'); ?></span>
                                    <a href="personnel.php?search=<?= urlencode((string) ($addedPerson['name'] ?? '')); ?>" aria-label="Find this personnel record"><i class="bi bi-arrow-up-right"></i></a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <p>No personnel were added on this date.</p>
                    <?php endif; ?>
                </div>
            </article>

            <div class="dashboard-side-panels">
                <article class="guide-panel">
                    <span class="section-label">QUICK GUIDE</span>
                    <h2>Add personnel in 3 steps</h2>
                    <ol class="add-personnel-steps">
                        <li><span>1</span><div><strong>Open the form</strong><small>Start a new personnel record.</small></div></li>
                        <li><span>2</span><div><strong>Enter the details</strong><small>Complete rank, name, serial number, branch, course, year, and standing.</small></div></li>
                        <li><span>3</span><div><strong>Save and review</strong><small>The record appears in the personnel list and its added date appears on the calendar.</small></div></li>
                    </ol>
                    <a class="add-button guide-action" href="create.php"><i class="bi bi-person-plus-fill"></i> Add Personnel</a>
                    <a class="secondary-add-button guide-secondary-action" href="personnel.php"><i class="bi bi-list-ul"></i> Open Personnel Records</a>
                </article>

                <article class="monthly-chart-panel">
                    <div class="dashboard-panel-heading compact">
                        <div>
                            <span class="section-label">THIS MONTH</span>
                            <h2>Daily additions</h2>
                        </div>
                        <strong><?= count($calendarEvents); ?></strong>
                    </div>
                    <div class="dashboard-chart-wrap"><canvas id="personnelAdditionsChart" aria-label="Personnel added each day this month"></canvas></div>
                </article>
            </div>
        </section>


    </main>

</div>


<!-- =========================================================
     JAVASCRIPT LIBRARIES
========================================================= -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script src="js/dashboard.js?v=4"></script>
<script>
(() => {
    const canvas = document.getElementById('personnelAdditionsChart');
    if (!canvas || typeof Chart === 'undefined') return;
    const values = <?= json_encode($calendarChartValues, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
    Chart.defaults.color = '#91a2b8';
    Chart.defaults.font.family = 'Inter, Arial, sans-serif';
    new Chart(canvas, {
        type: 'bar',
        data: {
            labels: values.map((_, index) => String(index + 1)),
            datasets: [{
                label: 'Personnel added',
                data: values,
                backgroundColor: 'rgba(69, 157, 255, 0.72)',
                borderColor: '#459dff',
                borderWidth: 1,
                borderRadius: 4
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
                y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: 'rgba(145, 162, 184, 0.14)' } },
                x: { title: { display: true, text: 'Day of month' }, grid: { display: false } }
            }
        }
    });
})();
</script>

</body>

</html>
