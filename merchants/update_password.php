<?php

session_start();
require_once '../db.php';

/* 🔥 ADD KMS */
include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';   // for encryptData()

header('Content-Type: application/json');

/* 🔐 DECRYPT FUNCTION (UNCHANGED) */
function decryptValue($data)
{
    if (empty($data)) return $data;

    global $kmsClient;

    $decoded = json_decode(base64_decode($data), true);

    if (is_array($decoded) && isset($decoded['key'])) {
        try {

            $result = $kmsClient->decrypt([
                'CiphertextBlob' => base64_decode($decoded['key'])
            ]);

            $plainKey = $result['Plaintext'];

            return openssl_decrypt(
                base64_decode($decoded['ciphertext']),
                'aes-256-gcm',
                $plainKey,
                OPENSSL_RAW_DATA,
                base64_decode($decoded['iv']),
                base64_decode($decoded['tag'])
            );

        } catch (\Throwable $e) {
            return null;
        }
    }

    return $data;
}

/* ============================================================
   🔥 NEW SECURITY CHECK (IMPORTANT)
============================================================ */

/* ❌ OTP VERIFY NAHI HUA */
if (empty($_SESSION['forgot_verified']) || empty($_SESSION['forgot_user'])) {
    echo json_encode([
        "status" => "error",
        "message" => "Unauthorized or session expired"
    ]);
    exit;
}

$value = $_SESSION['forgot_user'];

/* ============================================================
   🔐 PASSWORD CHECK
============================================================ */

$password = $_POST['password'] ?? '';

if ($password == '') {
    echo json_encode([
        "status" => "error",
        "message" => "Password required"
    ]);
    exit;
}

/* 🔐 KMS ENCRYPT (reversible — same scheme as registration.php) */
$newpass = encryptData($password);

/* ============================================================
   🔥 STEP 1: FIND USER (UNCHANGED LOGIC)
============================================================ */

$stmt = $mysqli->prepare("SELECT merchant_id, email, phone FROM merchant_info");
$stmt->execute();
$result = $stmt->get_result();

$foundUser = null;

while ($row = $result->fetch_assoc()) {

    $decEmail = decryptValue($row['email']);
    $decPhone = decryptValue($row['phone']);

    if ($value == $decEmail || $value == $decPhone) {
        $foundUser = $row;
        break;
    }
}

if (!$foundUser) {
    echo json_encode([
        "status" => "error",
        "message" => "User not found"
    ]);
    exit;
}

/* ============================================================
   🔥 STEP 2: UPDATE PASSWORD
============================================================ */

$stmt = $mysqli->prepare("UPDATE merchant_info SET password=? WHERE merchant_id=?");
$stmt->bind_param("ss", $newpass, $foundUser['merchant_id']);

if ($stmt->execute()) {

    /* 🔥 CLEAR SESSION AFTER SUCCESS */
    unset($_SESSION['forgot_verified']);
    unset($_SESSION['forgot_user']);

    echo json_encode([
        "status" => "success",
        "message" => "Password updated successfully"
    ]);

} else {

    echo json_encode([
        "status" => "error",
        "message" => "Failed to update password"
    ]);
}