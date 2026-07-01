<?php
// ini_set('display_errors', 1);
// error_reporting(E_ALL);
ini_set('display_errors', 0);
error_reporting(0);

require __DIR__ . '/vendor/autoload.php';

use Dotenv\Dotenv;

// load .env
$dotenv = Dotenv::createImmutable(__DIR__);
$dotenv->load();

// env values
$host = $_ENV['DB_HOST'] ?? 'localhost';
$user = $_ENV['DB_USER'] ?? 'root';
$pass = $_ENV['DB_PASS'] ?? '';
$db   = $_ENV['DB_BASE'] ?? 'onboarding';

// echo "hello";
// echo $user;
// echo "<br>";
// echo $pass;
// echo "<br>";
// echo $db;

// exit;


// PHP 8.1+ makes mysqli THROW exceptions by default; this app is written in the
// older "@mysqli_query() + check false" style, so restore silent error mode.
mysqli_report(MYSQLI_REPORT_OFF);

// connection
$mysqli = new mysqli($host, $user, $pass, $db);

$mysqli->set_charset('utf8mb4');
$mysqli->query("SET NAMES utf8mb4 COLLATE utf8mb4_general_ci");

/* F-35: don't echo DB internals to the client. Log + return generic 503. */
if ($mysqli->connect_error) {
    error_log('[db.php] connect_error: ' . $mysqli->connect_error);
    http_response_code(503);
    die('Service temporarily unavailable. Please try again.');
}

/* F-35 / F-41: pin charset to utf8mb4 — defends against GBK / multi-byte
   SQLi bypass tricks and lets emoji + full UTF-8 PII round-trip cleanly. */
@$mysqli->set_charset('utf8mb4');

/* F-35: stricter SQL mode catches NULL/zero-date silently-accepted bugs */
@$mysqli->query("SET SESSION sql_mode='STRICT_ALL_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE,ERROR_FOR_DIVISION_BY_ZERO'");

/* TZ: server UTC pe hai → NOW() UTC deta tha (login time 5:30 peeche dikhti thi).
   Connection ko IST pe pin karo taaki har NOW()/CURDATE()/CURTIME() IST me aaye. */
@$mysqli->query("SET time_zone = '+05:30'");

/* PHP-level date()/strtotime() bhi IST par ho — DB ke saath consistent rahe. */
date_default_timezone_set('Asia/Kolkata');