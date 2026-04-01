<?php
include '../db.php';
session_start();

if(isset($_SESSION['session_token'])){

    $stmt = $mysqli->prepare("UPDATE user_sessions SET status='logged_out' WHERE session_token=?");
    $stmt->bind_param("s", $_SESSION['session_token']);
    $stmt->execute();
    $stmt->close();
}

session_unset();     // Optional: clears session variables
session_destroy();   // Destroys session data

header("Location: merchant_login.php"); // Redirect after logout
exit();
