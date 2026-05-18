<?php

session_start();

header('Content-Type: application/json');
include '../db.php';
include '../auth/kms/kms_config.php';

/* 🔐 SESSION CHECK — only logged-in merchants OR admins */
if (
    (!isset($_SESSION['merchant_info']) || empty($_SESSION['merchant_info']['username']))
    && !isset($_SESSION['user'])
) {
    http_response_code(401);
    echo json_encode([
        "status"  => "error",
        "message" => "Unauthorized"
    ]);
    exit;
}

/* 📥 INPUT */
if (!isset($_POST['value'])) {
    echo json_encode([
        "status"  => "error",
        "message" => "No value provided"
    ]);
    exit;
}

$encrypted = (string)$_POST['value'];

/* 🔒 SIZE LIMIT — prevent abuse */
if (strlen($encrypted) > 8192) {
    echo json_encode([
        "status"  => "error",
        "message" => "Payload too large"
    ]);
    exit;
}

/* 🔐 KMS DECRYPT FUNCTION */
function decryptFile($data)
{
    global $kmsClient;

    if (empty($data)) return $data;

    $decoded = json_decode(base64_decode($data), true);

    /* not KMS format → return as-is (old plain data safe) */
    if (!is_array($decoded) || !isset($decoded['key'])) {
        return $data;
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

/* 🔥 already URL → return as-is */
if (strpos($encrypted, 'http') === 0) {
    echo json_encode([
        "status" => "success",
        "url"    => $encrypted
    ]);
    exit;
}

$decrypted = decryptFile($encrypted);

if (!$decrypted) {
    echo json_encode([
        "status"  => "error",
        "message" => "Decryption failed"
    ]);
    exit;
}

/* 🔒 only return if decrypted value looks like a URL — prevents general-purpose KMS oracle */
if (stripos($decrypted, 'http') !== 0) {
    echo json_encode([
        "status"  => "error",
        "message" => "Invalid decrypted format"
    ]);
    exit;
}

echo json_encode([
    "status" => "success",
    "url"    => $decrypted
]);
