<?php

declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (
    ($_SESSION['logged_in'] ?? false) !== true ||
    empty($_SESSION['user_id'])
) {
    header('Location: login.php?error=login_required');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Method not allowed.');
}

$submittedToken = $_POST['csrf_token'] ?? '';
if (
    empty($_SESSION['csrf_token']) ||
    !is_string($_SESSION['csrf_token']) ||
    !is_string($submittedToken) ||
    $submittedToken === '' ||
    !hash_equals($_SESSION['csrf_token'], $submittedToken)
) {
    header('Location: personnel.php?error=csrf');
    exit;
}

$idValue = $_POST['id'] ?? '';
if (!is_string($idValue) || !ctype_digit($idValue) || (int) $idValue <= 0) {
    header('Location: personnel.php?error=invalid_id');
    exit;
}

try {
    require_once __DIR__ . '/db.php';

    $stmt = $connection->prepare(
        'DELETE FROM military_personnel WHERE id = :id'
    );
    $stmt->execute([':id' => (int) $idValue]);

    if ($stmt->rowCount() !== 1) {
        header('Location: personnel.php?error=record_not_found');
        exit;
    }

    header('Location: personnel.php?deleted=1');
    exit;
} catch (Throwable $e) {
    error_log('Personnel deletion failed: ' . $e->getMessage());
    header('Location: personnel.php?error=delete_failed');
    exit;
}
