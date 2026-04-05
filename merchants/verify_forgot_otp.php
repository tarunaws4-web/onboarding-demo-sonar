<?php

ob_start();
// ini_set('display_errors',1);
// error_reporting(E_ALL);

session_start();
header('Content-Type: application/json');

include '../db.php';

$otp = trim($_POST['otp'] ?? '');
$value = $_SESSION['forgot_user'] ?? '';

if(!$otp || !$value){
    echo json_encode(["status"=>"error","message"=>"Missing fields"]);
    exit;
}

/* FETCH */
$stmt = $mysqli->prepare("SELECT * FROM otp_control WHERE identifier=? AND type='forgot'");
$stmt->bind_param("s",$value);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

if(!$row){
    echo json_encode(["status"=>"error","message"=>"OTP not found"]);
    exit;
}

/* BLOCK */
if($row['blocked_until'] && strtotime($row['blocked_until']) > time()){
    echo json_encode(["status"=>"error","message"=>"Blocked 1 hour"]);
    exit;
}

/* EXPIRY */
if(strtotime($row['expires_at']) < time()){
    echo json_encode(["status"=>"error","message"=>"OTP expired"]);
    exit;
}

/* VERIFY */
if(!password_verify($otp,$row['otp_hash'])){

    $attempts = $row['attempts'] + 1;

    $stmt = $mysqli->prepare("UPDATE otp_control SET attempts=? WHERE identifier=? AND type='forgot'");
    $stmt->bind_param("is",$attempts,$value);
    $stmt->execute();
    $stmt->close();

    if($attempts>=5){
        $stmt = $mysqli->prepare("UPDATE otp_control SET blocked_until=DATE_ADD(NOW(),INTERVAL 1 HOUR) WHERE identifier=? AND type='forgot'");
        $stmt->bind_param("s",$value);
        $stmt->execute();
        $stmt->close();

        echo json_encode(["status"=>"error","message"=>"Blocked 1 hour"]);
        exit;
    }

    echo json_encode(["status"=>"error","message"=>"Invalid OTP"]);
    exit;
}

/* SUCCESS */
$_SESSION['forgot_verified'] = true;
$_SESSION['forgot_user'] = $value;

/* DELETE OTP */
$stmt = $mysqli->prepare("DELETE FROM otp_control WHERE identifier=? AND type='forgot'");
$stmt->bind_param("s",$value);
$stmt->execute();
$stmt->close();

echo json_encode(["status"=>"success"]);