<?php

declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (
    ($_SESSION['logged_in'] ?? false) !== true ||
    empty($_SESSION['user_id']) ||
    empty($_SESSION['username'])
) {
    header('Location: login.php?error=login_required');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit('Method not allowed.');
}

$databaseError = false;
try {
    require_once __DIR__ . '/db.php';
    require_once __DIR__ . '/includes/audit.php';
} catch (Throwable $e) {
    error_log('Audit trail database connection failed: ' . $e->getMessage());
    $databaseError = true;
}

$activityLabels = [
    'personnel_added' => 'Personnel added',
    'personnel_updated' => 'Personnel updated',
    'personnel_archived' => 'Personnel archived',
    'personnel_restored' => 'Personnel restored',
    'personnel_permanently_deleted' => 'Personnel permanently deleted',
];

$escape = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$validDate = static function ($value): string {
    if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        return '';
    }
    [$year, $month, $day] = array_map('intval', explode('-', $value));
    return checkdate($month, $day, $year) ? $value : '';
};

$activityFilter = isset($_GET['activity']) && is_string($_GET['activity'])
    ? $_GET['activity']
    : '';
if (!array_key_exists($activityFilter, $activityLabels)) {
    $activityFilter = '';
}

$dateFrom = $validDate($_GET['date_from'] ?? '');
$dateTo = $validDate($_GET['date_to'] ?? '');
$personnelReference = isset($_GET['personnel_ref']) && is_string($_GET['personnel_ref'])
    ? trim($_GET['personnel_ref'])
    : '';
$personnelReference = substr($personnelReference, 0, 40);
$page = isset($_GET['page']) && is_string($_GET['page']) && ctype_digit($_GET['page'])
    ? max(1, (int) $_GET['page'])
    : 1;
$perPage = 25;
$totalRows = 0;
$pageCount = 1;
$auditRows = [];

try {
    if (!$databaseError) {
        audit_ensure_table($connection);

    $where = [];
    $parameters = [];

    if ($activityFilter !== '') {
        $where[] = 'a.activity_type = :activity_type';
        $parameters[':activity_type'] = $activityFilter;
    }
    if ($dateFrom !== '') {
        $where[] = 'a.activity_at >= :date_from';
        $parameters[':date_from'] = $dateFrom . ' 00:00:00';
    }
    if ($dateTo !== '') {
        $where[] = 'a.activity_at < :date_to_exclusive';
        $parameters[':date_to_exclusive'] = (new DateTimeImmutable($dateTo))
            ->modify('+1 day')
            ->format('Y-m-d 00:00:00');
    }
    if ($personnelReference !== '') {
        $where[] = 'CAST(a.personnel_id AS CHAR) LIKE :personnel_reference';
        $parameters[':personnel_reference'] = '%' . $personnelReference . '%';
    }

    $whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
    $countStmt = $connection->prepare('SELECT COUNT(*) FROM audit_logs a' . $whereSql);
    $countStmt->execute($parameters);
    $totalRows = (int) $countStmt->fetchColumn();
    $pageCount = max(1, (int) ceil($totalRows / $perPage));
    $page = min($page, $pageCount);
    $offset = ($page - 1) * $perPage;

    $listSql = '
        SELECT
            a.audit_id,
            a.administrator_id,
            COALESCE(NULLIF(u.username, \'\'), CONCAT(\'Administrator #\', a.administrator_id)) AS administrator,
            a.activity_type,
            a.personnel_id,
            a.description,
            a.activity_at
        FROM audit_logs a
        LEFT JOIN users u ON u.id = a.administrator_id
    ' . $whereSql . ' ORDER BY a.activity_at DESC, a.audit_id DESC LIMIT :limit OFFSET :offset';
    $listStmt = $connection->prepare($listSql);
    foreach ($parameters as $key => $value) {
        $listStmt->bindValue($key, $value, PDO::PARAM_STR);
    }
    $listStmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $listStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $listStmt->execute();
        $auditRows = $listStmt->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Throwable $e) {
    error_log('Audit trail could not load: ' . $e->getMessage());
    $databaseError = true;
}

$filterQuery = array_filter([
    'activity' => $activityFilter,
    'date_from' => $dateFrom,
    'date_to' => $dateTo,
    'personnel_ref' => $personnelReference,
], static fn ($value): bool => $value !== '');
$pageUrl = static function (int $targetPage) use ($filterQuery): string {
    return 'audit-trail.php?' . http_build_query($filterQuery + ['page' => $targetPage]);
};

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Audit Trail - CMO Training Squadron</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap">
    <link rel="stylesheet" href="css/dashboard.css?v=16">
    <link rel="stylesheet" href="css/audit-trail.css?v=1">
</head>
<body class="audit-trail-page">
<?php require __DIR__ . '/includes/sidebar.php'; ?>
<div class="main-wrapper">
    <?php require __DIR__ . '/includes/topbar.php'; ?>
    <main class="page-content audit-content">
        <header class="page-heading audit-heading">
            <div>
                <div class="page-label">CMO INFORMATION SYSTEM</div>
                <h1>Audit Trail</h1>
                <p>Read-only history of personnel management activity.</p>
            </div>
            <div class="audit-total"><i class="bi bi-shield-check" aria-hidden="true"></i><span><?= number_format($totalRows); ?> activities</span></div>
        </header>

        <?php if ($databaseError): ?>
            <div class="alert alert-danger" role="alert">Audit activity could not be loaded. Please check the database connection and server log.</div>
        <?php endif; ?>

        <section class="audit-panel" aria-labelledby="auditFiltersHeading">
            <div class="audit-panel-heading">
                <div><span class="section-label">ACTIVITY HISTORY</span><h2 id="auditFiltersHeading">Filter audit entries</h2></div>
                <span class="audit-readonly"><i class="bi bi-lock-fill" aria-hidden="true"></i> Read only</span>
            </div>
            <form class="audit-filters" method="GET" action="audit-trail.php">
                <label>Activity type
                    <select name="activity" class="form-select">
                        <option value="">All activities</option>
                        <?php foreach ($activityLabels as $type => $label): ?>
                            <option value="<?= $escape($type); ?>" <?= $activityFilter === $type ? 'selected' : ''; ?>><?= $escape($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>From date<input type="date" name="date_from" class="form-control" value="<?= $escape($dateFrom); ?>"></label>
                <label>To date<input type="date" name="date_to" class="form-control" value="<?= $escape($dateTo); ?>"></label>
                <label class="audit-reference-filter">Personnel reference<input type="search" name="personnel_ref" class="form-control" maxlength="40" placeholder="Enter personnel ID" value="<?= $escape($personnelReference); ?>"></label>
                <div class="audit-filter-actions">
                    <button type="submit" class="audit-button"><i class="bi bi-funnel" aria-hidden="true"></i> Apply filters</button>
                    <a class="audit-clear" href="audit-trail.php">Clear</a>
                </div>
            </form>
        </section>

        <section class="audit-panel audit-table-panel" aria-labelledby="auditTableHeading">
            <div class="audit-panel-heading audit-table-heading">
                <div><span class="section-label">IMMUTABLE HISTORY</span><h2 id="auditTableHeading">Recorded activities</h2></div>
                <span class="audit-result-count"><?= number_format($totalRows); ?> result<?= $totalRows === 1 ? '' : 's'; ?></span>
            </div>
            <div class="audit-table-scroll">
                <table class="audit-table">
                    <thead><tr><th>Date and time</th><th>Administrator</th><th>Activity</th><th>Personnel reference</th><th>Description</th></tr></thead>
                    <tbody>
                    <?php foreach ($auditRows as $row): ?>
                        <?php $type = (string) ($row['activity_type'] ?? ''); ?>
                        <tr>
                            <td class="audit-date"><?= $escape($row['activity_at'] ?? ''); ?></td>
                            <td><?= $escape($row['administrator'] ?? ('Administrator #' . (int) $row['administrator_id'])); ?></td>
                            <td><span class="audit-badge audit-badge-<?= $escape($type); ?>"><?= $escape($activityLabels[$type] ?? 'Activity'); ?></span></td>
                            <td><?= $row['personnel_id'] === null ? '<span class="audit-muted">—</span>' : '<span class="audit-reference">#' . $escape($row['personnel_id']) . '</span>'; ?></td>
                            <td><?= $escape($row['description'] ?? ''); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$auditRows && !$databaseError): ?>
                        <tr><td colspan="5" class="audit-empty">No audit activities match these filters.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <footer class="audit-pagination">
                <span>Page <?= $page; ?> of <?= $pageCount; ?> · <?= number_format($totalRows); ?> total activities</span>
                <nav aria-label="Audit trail pages">
                    <a class="audit-page-link<?= $page <= 1 ? ' disabled' : ''; ?>" href="<?= $page > 1 ? $escape($pageUrl($page - 1)) : '#'; ?>" <?= $page <= 1 ? 'aria-disabled="true" tabindex="-1"' : ''; ?>>Previous</a>
                    <?php
                    $startPage = max(1, min($page - 2, $pageCount - 4));
                    $endPage = min($pageCount, $startPage + 4);
                    for ($number = $startPage; $number <= $endPage; $number++):
                    ?>
                        <a class="audit-page-link<?= $number === $page ? ' active' : ''; ?>" href="<?= $escape($pageUrl($number)); ?>" <?= $number === $page ? 'aria-current="page"' : ''; ?>><?= $number; ?></a>
                    <?php endfor; ?>
                    <a class="audit-page-link<?= $page >= $pageCount ? ' disabled' : ''; ?>" href="<?= $page < $pageCount ? $escape($pageUrl($page + 1)) : '#'; ?>" <?= $page >= $pageCount ? 'aria-disabled="true" tabindex="-1"' : ''; ?>>Next</a>
                </nav>
            </footer>
        </section>
    </main>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
<script src="js/dashboard.js?v=10"></script>
</body>
</html>
