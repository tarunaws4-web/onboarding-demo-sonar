<?php

ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once 'db.php';

include 'auth/kms/kms_config.php';
include 'auth/kms/kms_helper.php';

/* ============================================================
   🔐 ENCRYPT COMPLETE PAYLOAD
============================================================ */
function encryptFullPayload($payload)
{
    global $kmsClient, $KMS_KEY_ID;

    if (empty($payload) || !is_array($payload)) {
        throw new Exception('Payload empty');
    }

    /* payload -> json */
    $jsonPayload = json_encode(
        $payload,
        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
    );

    if (!$jsonPayload) {
        throw new Exception('JSON encode failed');
    }

    /* generate AES key from AWS KMS */
    $result = $kmsClient->generateDataKey([
        'KeyId'   => $KMS_KEY_ID,
        'KeySpec' => 'AES_256'
    ]);

    $plainKey     = $result['Plaintext'];
    $encryptedKey = $result['CiphertextBlob'];

    /* AES GCM */
    $iv  = random_bytes(12);
    $tag = '';

    $ciphertext = openssl_encrypt(
        $jsonPayload,
        'aes-256-gcm',
        $plainKey,
        OPENSSL_RAW_DATA,
        $iv,
        $tag
    );

    if ($ciphertext === false) {
        throw new Exception('Encryption failed');
    }

    /* final encrypted blob */
    return base64_encode(json_encode([
        'ciphertext' => base64_encode($ciphertext),
        'iv'         => base64_encode($iv),
        'tag'        => base64_encode($tag),
        'key'        => base64_encode($encryptedKey)
    ]));
}

/* ============================================================
   🔓 DECRYPT COMPLETE PAYLOAD
============================================================ */
function decryptFullPayload($encryptedBlob)
{
    global $kmsClient;

    if (empty($encryptedBlob)) {
        return null;
    }

    try {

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

        /* decrypt AES key via KMS */
        $result = $kmsClient->decrypt([
            'CiphertextBlob' => base64_decode($decoded['key'])
        ]);

        $plainKey = $result['Plaintext'];

        /* decrypt payload */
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

    } catch (Throwable $e) {

        return [
            'error' => $e->getMessage()
        ];
    }
}

/* ============================================================
   🚀 SAMPLE PAYLOAD
============================================================ */
$payload = [

    "application_id" => "APP123456",

    "businessname" => "ABC Pvt Ltd",
    "fullname" => "Suraj Pandey",
    "applicantname" => "Suraj Pandey",

    "entity" => "Private Limited",
    "gstin" => "09ABCDE1234F1Z5",

    "pan" => "ABCDE1234F",
    "pannumber" => "ABCDE1234F",
    "aadhaarnumber" => "123412341234",

    "personalemail" => "suraj@example.com",
    "number" => "9876543210",
    "businessnumber" => "9876543210",
    "supportemail" => "support@example.com",

    "registeredbsuiness" => "Noida Sector 62",
    "operatingaddress" => "Delhi NCR",

    "accountname" => "ABC Pvt Ltd",
    "accountnumber" => "1234567890",
    "ifsccode" => "HDFC0001234",

    "bankname" => "HDFC Bank",
    "branchname" => "Noida",
    "accounttype" => "Current",

    "url" => "https://example.com",

    "app_file" => "https://s3.amazonaws.com/demo.pdf"
];

/* ============================================================
   🔐 ENCRYPT
============================================================ */
try {

    $encryptedPayload = encryptFullPayload($payload);

    /* final API body */
    $finalBody = [
        "data" => $encryptedPayload
    ];

    /* ============================================================
       🚀 CURL HIT
    ============================================================= */

    $curl = curl_init();

    curl_setopt_array($curl, [

        CURLOPT_URL => 'https://xyz.com/api/onboard',

        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,

        CURLOPT_POSTFIELDS => json_encode($finalBody),

        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Accept: application/json'
            // 'Authorization: Bearer YOUR_TOKEN'
        ],

        CURLOPT_TIMEOUT => 30,

        /* 🔥 DEBUG */
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HEADER => true,
        CURLOPT_VERBOSE => true,

        /* optional SSL debug */
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false
    ]);

    $response = curl_exec($curl);

    $httpCode    = curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $redirectUrl = curl_getinfo($curl, CURLINFO_REDIRECT_URL);
    $curlInfo    = curl_getinfo($curl);

    $curlErr = curl_error($curl);

    curl_close($curl);

    /* ============================================================
       🔓 LOCAL DECRYPT TEST
    ============================================================= */

    $decryptedPayload = decryptFullPayload($encryptedPayload);

    ?>
    
    <!DOCTYPE html>
    <html>
    <head>
        <title>KMS Encrypt Test</title>
        <style>
            body{
                font-family:Arial;
                padding:30px;
                background:#f5f5f5;
            }
            .box{
                background:#fff;
                padding:20px;
                margin-bottom:25px;
                border-radius:12px;
                box-shadow:0 2px 10px rgba(0,0,0,.08);
            }
            textarea{
                width:100%;
                height:220px;
            }
            pre{
                white-space:pre-wrap;
                word-break:break-word;
            }
            h2{
                margin-top:0;
            }
        </style>
    </head>
    <body>

    <div class="box">
        <h2>✅ Original Payload</h2>
        <pre><?php print_r($payload); ?></pre>
    </div>

    <div class="box">
        <h2>🔐 Encrypted Payload</h2>

        <textarea><?= htmlspecialchars($encryptedPayload) ?></textarea>
    </div>

    <div class="box">
        <h2>📤 Final JSON Sent</h2>

        <pre><?php print_r($finalBody); ?></pre>
    </div>

    <div class="box">
        <h2>🔓 Local Decrypted Payload</h2>

        <pre><?php print_r($decryptedPayload); ?></pre>
    </div>

    <div class="box">
        <h2>🌐 API RESPONSE</h2>

        <b>HTTP CODE:</b>
        <?= $httpCode ?>

        <br><br>

        <b>REDIRECT URL:</b>
        <?= $redirectUrl ?: 'NO REDIRECT' ?>

        <br><br>

        <?php if ($curlErr): ?>

            <div style="color:red;font-weight:bold">
                cURL ERROR:
            </div>

            <pre><?= htmlspecialchars($curlErr) ?></pre>

        <?php else: ?>

            <h3>Raw Response</h3>

            <pre><?= htmlspecialchars($response) ?></pre>

        <?php endif; ?>

    </div>

    <div class="box">
        <h2>🧠 Full cURL Info</h2>

        <pre><?php print_r($curlInfo); ?></pre>
    </div>

    </body>
    </html>

    <?php

} catch (Throwable $e) {

    ?>
    
    <!DOCTYPE html>
    <html>
    <head>
        <title>Error</title>
    </head>
    <body style="font-family:Arial;padding:30px">

        <h2 style="color:red">
            ❌ ERROR
        </h2>

        <pre>
<?= htmlspecialchars($e->getMessage()) ?>
        </pre>

    </body>
    </html>

    <?php
}
?>