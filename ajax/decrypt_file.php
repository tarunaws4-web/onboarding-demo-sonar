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

/* F-47: ownership binding — only decrypt blobs that actually live in a row
   the caller can see. For merchants that's their own application_id row in
   business_documents. Admins bypass (they may legitimately view anyone's
   docs). This kills the KMS-oracle for cross-merchant blobs even if an
   attacker can read a blob via some other channel. */
$__isAdmin = isset($_SESSION['user']) && (($_SESSION['user']['role'] ?? '') === 'admin');

if (!$__isAdmin && strpos($encrypted, 'http') !== 0) {
    $appId = $_SESSION['merchant_info']['application_id'] ?? '';
    if ($appId === '') {
        http_response_code(403); echo json_encode(["status"=>"error","message"=>"Forbidden"]); exit;
    }
    /* Pull the merchant's own document row and verify the encrypted value
       matches one of its columns. */
    $oStmt = $mysqli->prepare("SELECT * FROM business_documents WHERE application_id = ? LIMIT 1");
    $oStmt->bind_param("s", $appId);
    $oStmt->execute();
    $oRow = $oStmt->get_result()->fetch_assoc();
    $oStmt->close();

    $ownsBlob = false;
    if ($oRow) {
        foreach ($oRow as $colVal) {
            if (is_string($colVal) && $colVal !== '' && hash_equals((string)$colVal, $encrypted)) {
                $ownsBlob = true;
                break;
            }
        }
    }
    if (!$ownsBlob) {
        http_response_code(403);
        echo json_encode(["status"=>"error","message"=>"Forbidden"]);
        exit;
    }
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
