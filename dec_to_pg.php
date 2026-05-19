<?php

ini_set('display_errors', 1);
error_reporting(E_ALL);

header('Content-Type: application/json');

/* ============================================================
   AWS KMS CONFIG
============================================================ */

require __DIR__ . '/vendor/autoload.php';

use Aws\Kms\KmsClient;
use Dotenv\Dotenv;

$dotenv = Dotenv::createImmutable(__DIR__);
$dotenv->load();

$kmsClient = new KmsClient([
    'version' => 'latest',
    'region'  => $_ENV['AWS_REGION'],
    'credentials' => [
        'key'    => $_ENV['AWS_KMS_KEY'],
        'secret' => $_ENV['AWS_KMS_SECRET']
    ]
]);

/* ============================================================
   🔓 DECRYPT FULL PAYLOAD
============================================================ */
function decryptFullPayload($encryptedBlob)
{
    global $kmsClient;

    if (empty($encryptedBlob)) {
        throw new Exception('Encrypted payload missing');
    }

    /* decode main blob */
    $decoded = json_decode(
        base64_decode($encryptedBlob),
        true
    );

    if (
        !is_array($decoded)
        || !isset($decoded['ciphertext'])
        || !isset($decoded['iv'])
        || !isset($decoded['tag'])
        || !isset($decoded['key'])
    ) {
        throw new Exception('Invalid encrypted structure');
    }

    /* decrypt AES key from AWS KMS */
    $kmsResult = $kmsClient->decrypt([
        'CiphertextBlob' => base64_decode($decoded['key'])
    ]);

    $plainKey = $kmsResult['Plaintext'];

    /* decrypt actual payload */
    $plaintext = openssl_decrypt(
        base64_decode($decoded['ciphertext']),
        'aes-256-gcm',
        $plainKey,
        OPENSSL_RAW_DATA,
        base64_decode($decoded['iv']),
        base64_decode($decoded['tag'])
    );

    if ($plaintext === false) {
        throw new Exception('Payload decrypt failed');
    }

    return json_decode($plaintext, true);
}

/* ============================================================
   📥 GET RAW JSON
============================================================ */

$rawInput = file_get_contents('php://input');

if (!$rawInput) {

    echo json_encode([
        'status' => 'error',
        'message' => 'Empty request body'
    ]);

    exit;
}

/* ============================================================
   📦 JSON PARSE
============================================================ */

$body = json_decode($rawInput, true);

if (!$body || !isset($body['data'])) {

    echo json_encode([
        'status' => 'error',
        'message' => 'Missing data field'
    ]);

    exit;
}

/* ============================================================
   🔓 DECRYPT
============================================================ */

try {

    $decryptedData = decryptFullPayload($body['data']);

    echo json_encode([
        'status' => 'success',
        'message' => 'Payload decrypted successfully',
        'received_encrypted' => $body['data'],
        'decrypted_payload' => $decryptedData
    ], JSON_PRETTY_PRINT);

} catch (Throwable $e) {

    echo json_encode([
        'status' => 'error',
        'message' => $e->getMessage()
    ], JSON_PRETTY_PRINT);
}
?>