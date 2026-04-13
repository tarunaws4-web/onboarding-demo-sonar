<?php

header('Content-Type: application/json');
include '../db.php';

/* 🔥 NEW ADD */
include '../auth/kms/kms_config.php';

if (!isset($_POST['value'])) {
    echo json_encode([
        "status" => "error",
        "message" => "No value provided"
    ]);
    exit;
}

$encrypted = $_POST['value'];

/* 🔐 KMS DECRYPT FUNCTION */
function decryptFile($data) {

    global $kmsClient;

    if (empty($data)) return $data;

    $decoded = json_decode(base64_decode($data), true);

    // ❌ KMS format nahi hai
    if (!is_array($decoded) || !isset($decoded['key'])) {
        return $data; // 🔥 IMPORTANT (old data safe)
    }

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

    } catch (Exception $e) {
        return null;
    }
}

/* 🔥 already URL hai to return same */
if (strpos($encrypted, 'http') === 0) {
    echo json_encode([
        "status" => "success",
        "url" => $encrypted
    ]);
    exit;
}

$decrypted = decryptFile($encrypted);

if (!$decrypted) {
    echo json_encode([
        "status" => "error",
        "message" => "Decryption failed"
    ]);
    exit;
}

echo json_encode([
    "status" => "success",
    "url" => $decrypted
]);