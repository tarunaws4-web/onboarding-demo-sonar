<?php


use Dotenv\Dotenv;

// 🔥 correct path (IMPORTANT)
require __DIR__ . 'vendor/autoload.php';

// 🔥 load .env from root
$dotenv = Dotenv::createImmutable(__DIR__ . '/');
$dotenv->load();

$id = $_ENV['DB_USER']; 
$pass = $_ENV['DB_PASS']; 
$dbname = $_ENV['DB_BASE']; 


$mysqli = new mysqli("localhost", $id,$pass , $dbname);

if ($mysqli->connect_error) {
    die("Connection failed: " . $mysqli->connect_error);
}  



?>

