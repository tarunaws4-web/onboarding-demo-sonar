<?php

function encryptData($plaintext)
{
    global $kmsClient, $KMS_KEY_ID;

    if (empty($plaintext)) return $plaintext;

    $result = $kmsClient->generateDataKey([
        'KeyId' => $KMS_KEY_ID,
        'KeySpec' => 'AES_256'
    ]);

    $plainKey = $result['Plaintext'];
    $encryptedKey = $result['CiphertextBlob'];

    $iv = random_bytes(12);
    $tag = '';

    $ciphertext = openssl_encrypt(
        $plaintext,
        'aes-256-gcm',
        $plainKey,
        OPENSSL_RAW_DATA,
        $iv,
        $tag
    );

    return base64_encode(json_encode([
        'ciphertext' => base64_encode($ciphertext),
        'iv' => base64_encode($iv),
        'tag' => base64_encode($tag),
        'key' => base64_encode($encryptedKey)
    ]));
}