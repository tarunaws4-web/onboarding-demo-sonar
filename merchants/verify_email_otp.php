<?php

ob_start();
// ini_set('display_errors', 1);
// error_reporting(E_ALL);

session_start();
header('Content-Type: application/json');

include '../db.php';

$email = strtolower(trim($_POST['email'] ?? ''));
$otp   = (string)trim($_POST['otp'] ?? '');

if(!$email || !$otp){
    echo json_encode(["status"=>"error","message"=>"Missing fields"]);
    exit;
}

/* =========================
   🔒 SESSION VALIDATION
========================= */
if(empty($_SESSION['email_token']) || $_SESSION['email_for'] !== $email){
    echo json_encode([
        "status"=>"error",
        "message"=>"Invalid flow"
    ]);
    exit;
}

/* =========================
   🔍 FETCH USING TOKEN
========================= */
$stmt = $mysqli->prepare("
    SELECT * FROM otp_control 
    WHERE token=? AND type='email'
");
$stmt->bind_param("s", $_SESSION['email_token']);
$stmt->execute();
$result = $stmt->get_result();
$row = $result->fetch_assoc();
$stmt->close();

if(!$row){
    echo json_encode(["status"=>"error","message"=>"OTP not found"]);
    exit;
}

/* =========================
   ⏱ EXPIRY
========================= */
if(strtotime($row['expires_at']) < time()){
    echo json_encode(["status"=>"error","message"=>"OTP expired"]);
    exit;
}

/* =========================
   🔐 VERIFY
========================= */
if(!password_verify($otp, $row['otp_hash'])){

    $attempts = $row['attempts'] + 1;

    $stmt = $mysqli->prepare("
        UPDATE otp_control SET attempts=? WHERE token=?
    ");
    $stmt->bind_param("is", $attempts, $_SESSION['email_token']);
    $stmt->execute();
    $stmt->close();

    echo json_encode(["status"=>"error","message"=>"Invalid OTP"]);
    exit;
}

/* =========================
   ✅ SUCCESS
========================= */
$stmt = $mysqli->prepare("DELETE FROM otp_control WHERE token=?");
$stmt->bind_param("s", $_SESSION['email_token']);
$stmt->execute();
$stmt->close();

$_SESSION['email_verified'] = true;
$_SESSION['verified_email'] = $email;

unset($_SESSION['email_token']);
unset($_SESSION['email_for']);

ob_clean();
echo json_encode(["status"=>"success"]);
exit;
?>
