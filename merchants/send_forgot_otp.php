<?php

ob_start();
// ini_set('display_errors', 1);
// error_reporting(E_ALL);

session_start();
header('Content-Type: application/json');

include '../db.php';
include '../auth/kms/kms_config.php';

/* 🔐 DECRYPT */
function decryptValue($data){
    if(empty($data)) return $data;
    global $kmsClient;

    $decoded = json_decode(base64_decode($data), true);

    if(is_array($decoded) && isset($decoded['key'])){
        $result = $kmsClient->decrypt([
            'CiphertextBlob' => base64_decode($decoded['key'])
        ]);

        return openssl_decrypt(
            base64_decode($decoded['ciphertext']),
            'aes-256-gcm',
            $result['Plaintext'],
            OPENSSL_RAW_DATA,
            base64_decode($decoded['iv']),
            base64_decode($decoded['tag'])
        );
    }
    return $data;
}

/* ========================= */
$value = trim($_POST['value'] ?? '');
$type  = $_POST['type'] ?? '';

if(!$value || !$type){
    echo json_encode(["status"=>"error","message"=>"Invalid request"]);
    exit;
}

/* =========================
   🔍 FIND USER
========================= */
$stmt = $mysqli->prepare("SELECT merchant_id,email,phone FROM merchant_info");
$stmt->execute();
$result = $stmt->get_result();

$found = false;

while($row = $result->fetch_assoc()){
    $email = decryptValue($row['email']);
    $phone = decryptValue($row['phone']);

    if(($type=="email" && $value==$email) || ($type=="phone" && $value==$phone)){
        $found = true;
        break;
    }
}

if(!$found){
    echo json_encode(["status"=>"error","message"=>"User not found"]);
    exit;
}

/* =========================
   🔒 BLOCK CHECK
========================= */
$stmt = $mysqli->prepare("SELECT blocked_until FROM otp_control WHERE identifier=? AND type='forgot'");
$stmt->bind_param("s", $value);
$stmt->execute();
$res = $stmt->get_result()->fetch_assoc();
$stmt->close();

if($res && $res['blocked_until'] && strtotime($res['blocked_until']) > time()){
    echo json_encode(["status"=>"error","message"=>"Try after 1 hour"]);
    exit;
}

/* =========================
   🔐 GENERATE OTP
========================= */
$otp = random_int(100000,999999);
$hash = password_hash($otp, PASSWORD_BCRYPT);
$expiry = date("Y-m-d H:i:s", time()+600);

/* =========================
   📧 SEND
========================= */
$sent = false;

if($type=="email"){

    $curl = curl_init();

    $data = [
        "template_key"=>"2518b.488826b58f8c458a.k1.72656940-50fe-11f1-8d78-62d0161cbd93.19e2fd48dd4",
        "from"=>["address"=>"no-reply@imoneypg.com","name"=>"iMoneyPG"],
        "to"=>[["email_address"=>["address"=>$value,"name"=>"User"]]],
        "merge_info"=>["OTP"=>$otp,"valid_time"=>"10 minutes"]
    ];

    include("curl_mail_zepto.php");
    curl_close($curl);

    $r = json_decode($response,true);
    if(isset($r['data'][0]['code']) && $r['data'][0]['code']=="EM_104"){
        $sent = true;
    }

}else{

    $data = [
        "variables_values"=>$otp,
        "route"=>"dlt",
        "sender_id"=>"iMONEY",
        "message"=>"211467",
        "numbers"=>$value
    ];

    include("fast2sms.php");
    $r = json_decode($response,true);

    if(isset($r['return']) && $r['return']==true){
        $sent = true;
    }
}

/* ❌ FAIL */
if(!$sent){
    echo json_encode(["status"=>"error","message"=>"OTP send failed"]);
    exit;
}

/* =========================
   💾 STORE (OVERWRITE OLD)
========================= */
$stmt = $mysqli->prepare("
    INSERT INTO otp_control (identifier,type,otp_hash,attempts,expires_at)
    VALUES (?, 'forgot', ?, 0, ?)
    ON DUPLICATE KEY UPDATE
        otp_hash=?, attempts=0, expires_at=?, blocked_until=NULL
");

$stmt->bind_param("sssss",$value,$hash,$expiry,$hash,$expiry);
$stmt->execute();
$stmt->close();

/* SESSION */
$_SESSION['forgot_user'] = $value;

echo json_encode(["status"=>"success","message"=>"OTP sent"]);