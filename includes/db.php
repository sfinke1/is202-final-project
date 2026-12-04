<?php
/**
 * db.php: one shared PDO connection to MySQL.
 *
 * PREPARED STATEMENTS: every query in this app is written with ? or :name
 * placeholders and the values are sent separately with execute([...]).
 * MySQL never treats user input as SQL code, which prevents SQL injection.
 */

// Values come from the environment in containers; defaults preserve local XAMPP use.
define('DB_HOST', getenv('DB_HOST') !== false ? getenv('DB_HOST') : 'localhost');
define('DB_NAME', getenv('DB_NAME') !== false ? getenv('DB_NAME') : 'music_csr');
define('DB_USER', getenv('DB_USER') !== false ? getenv('DB_USER') : 'root');
define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');

// Change this to your own timezone if lesson times look shifted.
const APP_TIMEZONE = 'America/New_York';
date_default_timezone_set(APP_TIMEZONE);

function db(): PDO
{
    static $pdo = null;   // created once per request, then reused

    if ($pdo === null) {
        try {
            $pdo = new PDO(
                'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
                DB_USER,
                DB_PASS,
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // throw on SQL errors
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,       // rows as ['column' => value]
                    PDO::ATTR_EMULATE_PREPARES   => false,                  // real server-side prepared statements
                ]
            );
        } catch (PDOException $ex) {
            http_response_code(500);
            exit('<h1>Database connection failed</h1>
                  <p>Start MySQL in the XAMPP Control Panel and import schema.sql and seed.sql
                  in phpMyAdmin (see README.md).</p>');
        }

        // Make MySQL's NOW() use the same timezone as PHP's date().
        $pdo->prepare('SET time_zone = ?')->execute([date('P')]);
    }

    return $pdo;
}
