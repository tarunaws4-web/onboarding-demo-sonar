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

#$mysqli = new mysqli("localhost", "root", "", "onboarding");

$mysqli = new mysqli("localhost", "root", "On@05}BoardIng#04", "onboarding");

if ($mysqli->connect_error) {
    die("Connection failed: " . $mysqli->connect_error);
}  

define('SECRET_KEY', 'suraj_key_123456');
define('SECRET_IV', 'suraj_iv_123456');



// <!-- server db -->

// 
// $mysqli = new mysqli("localhost", "u800867687_onboardingpage", "Onboarding@4028", "u800867687_onboardingpage" );

// if ($mysqli->connect_error) {
//     die("Connection failed: " . $mysqli->connect_error);
// }  

?>

