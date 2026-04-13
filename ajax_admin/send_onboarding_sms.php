<?php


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

            return $decrypted ?: null;

        } catch (\Throwable $e) {
            return null;
        }
    }

    return $data;
}



/* 🔥 MAIN FUNCTION */
function sendOnboardingSMS($phone, $name)
{
    global $FAST2SMS;

    // echo $FAST2SMS;

    $phone = decryptValue($phone);
    $name = decryptValue($name);

    // echo $phone;

    if (!$phone) return false;

    $curl = curl_init();

    $smsData = [
        "variables_values" => $name,
        "route" => "dlt",
        "sender_id" => "iMONEY",
        "message" => "211459",
        "numbers" => $phone
    ];

    curl_setopt_array($curl, [
        CURLOPT_URL => "https://www.fast2sms.com/dev/bulkV2",
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => "POST",
        CURLOPT_POSTFIELDS => json_encode($smsData),
        CURLOPT_HTTPHEADER => [
            "authorization: ".$FAST2SMS,
            "content-type: application/json"
        ]
    ]);

    $response = curl_exec($curl);
    curl_close($curl);

    return $response;
}