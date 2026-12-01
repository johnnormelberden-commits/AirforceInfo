<?php

declare(strict_types=1);

/**
 * Create the audit table once per request. The table intentionally has no
 * foreign keys to users or personnel so historical entries survive deletes.
 */
function audit_ensure_table(PDO $connection): void
{
    static $ready = false;
    if ($ready) {
        return;
    }

    $connection->exec(<<<'SQL'
        CREATE TABLE IF NOT EXISTS audit_logs (
            audit_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            administrator_id BIGINT UNSIGNED NOT NULL,
            activity_type VARCHAR(40) NOT NULL,
            personnel_id BIGINT UNSIGNED NULL,
            description VARCHAR(255) NOT NULL,
            activity_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (audit_id),
            KEY idx_audit_activity_at (activity_at, audit_id),
            KEY idx_audit_administrator (administrator_id),
            KEY idx_audit_personnel (personnel_id),
            KEY idx_audit_type_time (activity_type, activity_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        SQL);

    $ready = true;
}

/**
 * Write a minimal, non-sensitive audit event. Call inside the personnel
 * operation's transaction so the operation and its log commit together.
 */
function audit_log_activity(
    PDO $connection,
    int $administratorId,
    string $activityType,
    ?int $personnelId,
    string $description
): void {
    $allowedTypes = [
        'personnel_added',
        'personnel_updated',
        'personnel_archived',
        'personnel_restored',
        'personnel_permanently_deleted',
    ];

    if ($administratorId <= 0 || !in_array($activityType, $allowedTypes, true)) {
        throw new InvalidArgumentException('Invalid audit event.');
    }

    $stmt = $connection->prepare(
        'INSERT INTO audit_logs
            (administrator_id, activity_type, personnel_id, description)
         VALUES (:administrator_id, :activity_type, :personnel_id, :description)'
    );
    $stmt->execute([
        ':administrator_id' => $administratorId,
        ':activity_type' => $activityType,
        ':personnel_id' => $personnelId,
        ':description' => function_exists('mb_substr')
            ? mb_substr($description, 0, 255, 'UTF-8')
            : substr($description, 0, 255),
    ]);
}
