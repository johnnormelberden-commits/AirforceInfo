<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Run this script from the command line.\n");
}

$username = strtolower(trim($argv[1] ?? ''));
$plainPassword = (string) ($argv[2] ?? '');

if (!filter_var($username, FILTER_VALIDATE_EMAIL) || $plainPassword === '') {
    fwrite(STDERR, "Usage: php create_user.php <email> <password>\n");
    exit(1);
}

require_once __DIR__ . '/db.php';

$passwordHash = password_hash($plainPassword, PASSWORD_DEFAULT);
if ($passwordHash === false) {
    fwrite(STDERR, "Unable to hash the password.\n");
    exit(1);
}

try {
    $stmt = $connection->prepare(
        'INSERT INTO users (username, password) VALUES (:username, :password)'
    );
    $stmt->execute([
        ':username' => $username,
        ':password' => $passwordHash,
    ]);
    fwrite(STDOUT, "User created.\n");
} catch (PDOException $e) {
    error_log('User creation failed: ' . $e->getMessage());
    fwrite(STDERR, "Unable to create the user. Check the database and whether the email already exists.\n");
    exit(1);
}

