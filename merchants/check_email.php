<?php

require_once '../db.php';
session_start();

header('Content-Type: application/json');

/* 🔥 ADD KMS */
include '../auth/kms/kms_config.php';

$email = $_POST['email'] ?? '';

if (empty($email)) {
    echo json_encode([
        "status" => "error",
        "message" => "Email required"
    ]);
    exit;
}

/* 🔥 STRICT EMAIL VALIDATION */
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode([
        "status" => "error",
        "message" => "Invalid email format"
    ]);
    exit;
}

/* ❌ BLOCK + SIGN (NO alias allowed) */
if (strpos($email, '+') !== false) {
    echo json_encode([
        "status" => "error",
        "message" => "Email should not contain '+' symbol"
    ]);
    exit;
}

/* =========================
   🔐 DECRYPT FUNCTION (KMS)
========================= */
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

/* =========================
   🔍 CHECK EMAIL (DECRYPT MATCH)
========================= */
$stmt = $mysqli->prepare("SELECT email FROM merchant_info");
$stmt->execute();
$result = $stmt->get_result();

$exists = false;

while ($row = $result->fetch_assoc()) {

    $decEmail = decryptValue($row['email']);

    if ($email === $decEmail) {
        $exists = true;
        break;
    }
}

if ($exists) {

    echo json_encode([
        "status" => "exists",
        "message" => "This email is already registered"
    ]);

} else {

    echo json_encode([
        "status" => "available"
    ]);
}

$stmt->close();
$mysqli->close();
?>
