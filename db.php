<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| DATABASE CONFIGURATION
|--------------------------------------------------------------------------
*/

$host = getenv('DB_HOST') ?: '127.0.0.1';
$port = getenv('DB_PORT') ?: '3306';
$dbname = getenv('DB_NAME') ?: 'airforce_info';
$user = getenv('DB_USER') ?: 'root';
$password = getenv('DB_PASSWORD');

// XAMPP commonly uses a local root account with an empty password.
if ($password === false) {
    $password = '';
}


/*
|--------------------------------------------------------------------------
| VALIDATE ENVIRONMENT VARIABLES
|--------------------------------------------------------------------------
*/

if (
    empty($host) ||
    empty($dbname) ||
    empty($user)
) {
    throw new RuntimeException(
        'Database configuration is missing. Please check DB_HOST, DB_PORT, DB_NAME, DB_USER and DB_PASSWORD.'
    );
}


/*
|--------------------------------------------------------------------------
| TIDB CA CERTIFICATE
|--------------------------------------------------------------------------
*/

$caFile = getenv('DB_SSL_CA');
$isLocalDatabase = in_array(
    strtolower($host),
    ['localhost', '127.0.0.1', '::1'],
    true
);

if (!$isLocalDatabase && !$caFile) {
    $caFile = __DIR__ . '/isrgrootx1.pem';
}

if (!$isLocalDatabase && (!is_string($caFile) || !is_file($caFile))) {
    throw new RuntimeException('Database SSL CA certificate is missing. Set DB_SSL_CA to a valid certificate path.');
}


/*
|--------------------------------------------------------------------------
| PDO CONNECTION
|--------------------------------------------------------------------------
*/

try {

    $dsn =
        "mysql:host={$host};" .
        "port={$port};" .
        "dbname={$dbname};" .
        "charset=utf8mb4";


    $options = [

        PDO::ATTR_ERRMODE =>
            PDO::ERRMODE_EXCEPTION,

        PDO::ATTR_DEFAULT_FETCH_MODE =>
            PDO::FETCH_ASSOC,

        PDO::ATTR_EMULATE_PREPARES =>
            false

    ];


    /*
    |--------------------------------------------------------------------------
    | MYSQL SSL
    |--------------------------------------------------------------------------
    */

    if (!$isLocalDatabase && defined('PDO::MYSQL_ATTR_SSL_CA')) {

        $options[PDO::MYSQL_ATTR_SSL_CA] =
            $caFile;
    }


    if (
        defined(
            'PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT'
        )
    ) {

        $options[
            PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT
        ] = true;
    }


    /*
    |--------------------------------------------------------------------------
    | CREATE CONNECTION
    |--------------------------------------------------------------------------
    */

    $connection = new PDO(
        $dsn,
        $user,
        $password,
        $options
    );

} catch (PDOException $e) {

    error_log(
        'CMO DATABASE CONNECTION ERROR: ' .
        $e->getMessage()
    );

    throw new RuntimeException(
        'Unable to connect to the database.'
    );
}
