<?php

ob_start();
// ini_set('display_errors', 1);
// error_reporting(E_ALL);

session_start();
header('Content-Type: application/json');

include '../db.php';

$otp = (string)trim($_POST['otp'] ?? '');

/* =========================
   🔒 SESSION VALIDATION
========================= */
if(empty($_SESSION['phone_token']) || empty($_SESSION['phone_for'])){
    echo json_encode([
        "status"=>"error",
        "message"=>"Invalid flow"
    ]);
    exit;
}

$token = $_SESSION['phone_token'];
$phone = $_SESSION['phone_for'];

/* =========================
   🔍 FETCH USING TOKEN
========================= */
$stmt = $mysqli->prepare("
    SELECT * FROM otp_control 
    WHERE token=? AND type='phone'
");
$stmt->bind_param("s", $token);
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
    $stmt->bind_param("is", $attempts, $token);
    $stmt->execute();
    $stmt->close();

    if($attempts >= 5){

        $stmt = $mysqli->prepare("
            UPDATE otp_control 
            SET blocked_until=DATE_ADD(NOW(), INTERVAL 1 HOUR)
            WHERE token=?
        ");
        $stmt->bind_param("s", $token);
        $stmt->execute();
        $stmt->close();

        echo json_encode([
            "status"=>"error",
            "message"=>"Too many attempts. Blocked for 1 hour"
        ]);
        exit;
    }

    echo json_encode(["status"=>"error","message"=>"Invalid OTP"]);
    exit;
}

/* =========================
   ✅ SUCCESS
========================= */
$stmt = $mysqli->prepare("DELETE FROM otp_control WHERE token=?");
$stmt->bind_param("s", $token);
$stmt->execute();
$stmt->close();

$_SESSION['phone_verified'] = true;
$_SESSION['phone_for'] = $phone;

/* CLEAN */
unset($_SESSION['phone_token']);
// unset($_SESSION['phone_for']);

ob_clean();
echo json_encode(["status"=>"success"]);
exit;
?>
