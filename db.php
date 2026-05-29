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


// connection

// $mysqli = new mysqli("localhost", "root", "", "onboarding");
// 
$mysqli = new mysqli($host, $user, $pass, $db);

// error check
if ($mysqli->connect_error) {
    die("DB Error: " . $mysqli->connect_error);
}
// error_reporting(0);