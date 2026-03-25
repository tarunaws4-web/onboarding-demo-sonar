<?php

session_start();
require_once '../db.php';

/* 🔥 ADD KMS */
include '../auth/kms/kms_config.php';

header('Content-Type: application/json');

/* 🔐 DECRYPT FUNCTION */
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

            $decrypted = openssl_decrypt(
                base64_decode($decoded['ciphertext']),
                'aes-256-gcm',
                $plainKey,
                OPENSSL_RAW_DATA,
                base64_decode($decoded['iv']),
                base64_decode($decoded['tag'])
            );

            if ($decrypted !== false && !empty($decrypted)) {
                return $decrypted;
            }

        } catch (\Throwable $e) {
            return null;
        }
    }

    return $data;
}

/* ❌ SESSION CHECK */
if (!isset($_SESSION['forgot_otp_data'])) {
    echo json_encode([
        "status" => "error",
        "message" => "Session expired"
    ]);
    exit;
}

$data = $_SESSION['forgot_otp_data'];

/* ❌ PASSWORD CHECK */
$password = $_POST['password'] ?? '';

if ($password == '') {
    echo json_encode([
        "status" => "error",
        "message" => "Password required"
    ]);
    exit;
}

/* 🔐 HASH (UNCHANGED) */
$newpass = password_hash($password, PASSWORD_DEFAULT);

/* ============================================================
   🔥 STEP 1: FIND USER (DECRYPT MATCH)
============================================================ */

$stmt = $mysqli->prepare("SELECT merchant_id, email, phone FROM merchant_info");
$stmt->execute();
$result = $stmt->get_result();

$foundUser = null;

while ($row = $result->fetch_assoc()) {

    $decEmail = decryptValue($row['email']);
    $decPhone = decryptValue($row['phone']);

    if (
        ($data['type'] == "email" && $data['value'] == $decEmail) ||
        ($data['type'] == "phone" && $data['value'] == $decPhone)
    ) {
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
   🔥 STEP 2: UPDATE USING ID (SAFE)
============================================================ */

$stmt = $mysqli->prepare("UPDATE merchant_info SET password=? WHERE merchant_id=?");
$stmt->bind_param("ss", $newpass, $foundUser['merchant_id']);

/* ✅ EXECUTE */
if ($stmt->execute()) {

    unset($_SESSION['forgot_otp_data']);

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