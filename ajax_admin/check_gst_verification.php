<?php

// ini_set('display_errors', 0);
// error_reporting(E_ALL);
session_start();
/* 🔐 sirf logged-in staff */
if (!isset($_SESSION['user']) || !is_array($_SESSION['user'])) { http_response_code(403); echo json_encode(['status'=>'error','message'=>'Unauthorized']); exit; }

header('Content-Type: application/json');

/* =========================
   🔗 DB CONNECTION
========================= */
include '../db.php';

/* =========================
   🔐 AWS KMS CONFIG
========================= */
include '../auth/kms/kms_config.php';
/* =========================
   🔐 DECRYPT FUNCTION
========================= */
function decryptValue($data)
{
    if (empty($data)) return '';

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

            if ($decrypted !== false) {
                return $decrypted;
            }

        } catch (\Throwable $e) {
            return '';
        }
    }

    return '';
}

/* =========================
   📥 INPUT
========================= */
$application_id = $_SESSION['admin_update_id'] ?? '';

if (empty($application_id)) {
    echo json_encode(["verified" => false]);
    exit;
}

/* =========================
   🔍 DB FETCH
========================= */
$query = "SELECT gst_verified FROM business_applications WHERE id=?";
$stmt = $mysqli->prepare($query);

if (!$stmt) {
    echo json_encode(["verified" => false]);
    exit;
}

$stmt->bind_param("s", $application_id);
$stmt->execute();

$result = $stmt->get_result()->fetch_assoc();

$verified = false;

/* =========================
   🔐 DECRYPT + CHECK
========================= */
if ($result && !empty($result['gst_verified'])) {

    $decrypted = decryptValue($result['gst_verified']);

    if (trim($decrypted) === "verified") {
        $verified = true;
    }
}

/* =========================
   📤 RESPONSE
========================= */
echo json_encode([
    "verified" => $verified
]);

exit;