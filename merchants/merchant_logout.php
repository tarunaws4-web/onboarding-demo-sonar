<?php
include '../db.php';
// ini_set('display_errors', 1);
// error_reporting(E_ALL);


session_start();

echo $_SESSION['merchant_info']['merchant_id'];

// exit;

if(isset($_SESSION['merchant_info']['merchant_id'])){



    $stmt = $mysqli->prepare("UPDATE user_sessions SET status='logged_out' WHERE merchant_id=?");
    $stmt->bind_param("s", $_SESSION['merchant_info']['merchant_id']);
    $stmt->execute();
    $stmt->close();
}

session_unset();     // Optional: clears session variables
session_destroy();   // Destroys session data

header("Location: merchant_login.php"); // Redirect after logout
exit();
