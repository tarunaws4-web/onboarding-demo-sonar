<?php

/* 🔥 ADD KMS (ONLY ADDITION) */
include '../auth/kms/kms_config.php';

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

    return $data; // fallback
}

/* 🔥 IMPORTANT: decrypt phone */
$phone = decryptValue($phone);

if (!isset($phone) || !$phone) return;

$name = $name ?? '';

$curl_sms = curl_init();

$smsData = [
    "variables_values" => $name,
    "route" => "dlt",
    "sender_id" => "iMONEY",
    "message" => 999,
    "numbers" => $phone
];

curl_setopt_array($curl_sms, [
    CURLOPT_URL => "https://www.fast2sms.com/dev/bulkV2",
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CUSTOMREQUEST => "POST",
    CURLOPT_POSTFIELDS => json_encode($smsData),
    CURLOPT_HTTPHEADER => [
        "authorization: MjI4uwA1hEUKGpSlXaiBNWHVOJx7f5tCkPZvzeTsR683Loq09nqgT0bFxmJXiaEUfCuAKsydYR1pHjkI",
        "content-type: application/json"
    ]
]);

$response_sms = curl_exec($curl_sms);
curl_close($curl_sms);

$smsResult = json_decode($response_sms, true);

// optional log
// file_put_contents("sms_log.txt", $response_sms);szza