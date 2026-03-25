<?php
require_once '../db.php';

header('Content-Type: application/json');

/* 🔥 ADD KMS */
include '../auth/kms/kms_config.php';

$phone = $_POST['phone'] ?? '';

if($phone == ""){
    echo json_encode([
        "status"=>"error",
        "message"=>"Please enter mobile number"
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
   🔍 CHECK PHONE (DECRYPT MATCH)
========================= */
$stmt = $mysqli->prepare("SELECT phone FROM merchant_info");
$stmt->execute();
$result = $stmt->get_result();

$exists = false;

while ($row = $result->fetch_assoc()) {

    $decPhone = decryptValue($row['phone']);

    if ($phone === $decPhone) {
        $exists = true;
        break;
    }
}

if($exists){

    echo json_encode([
        "status"=>"exists",
        "message"=>"This mobile number is already registered"
    ]);

}else{

    echo json_encode([
        "status"=>"available"
    ]);
}
?>
