<?php
// require __DIR__ . '/aws/aws-autoloader.php';

// use Aws\S3\S3Client;

// include './auth/aws_config.php';

// /* =========================
//    AWS CHECK
// ========================= */

// if (!$aws_status) {

//     die(json_encode([
//         "status" => "error",
//         "message" => "AWS connection failed",
//         "error" => $aws_error
//     ]));
// }

/* =========================
   DB CONNECT
========================= */

use Dotenv\Dotenv;

// 🔥 correct path (IMPORTANT)
require __DIR__ . 'vendor/autoload.php';

// 🔥 load .env from root
$dotenv = Dotenv::createImmutable(__DIR__ . '/');
$dotenv->load();

$id = $_ENV['DB_USER']; 
$pass = $_ENV['DB_PASS']; 


$mysqli = new mysqli("localhost", $id,$pass , "onboarding");

if ($mysqli->connect_error) {
    die("Connection failed: " . $mysqli->connect_error);
}  




// <!-- server db -->

// 
// $mysqli = new mysqli("localhost", "u800867687_onboardingpage", "Onboarding@4028", "u800867687_onboardingpage" );

// if ($mysqli->connect_error) {
//     die("Connection failed: " . $mysqli->connect_error);
// }  

?>

