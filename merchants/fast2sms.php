<?php

require __DIR__ . '/../vendor/autoload.php';
use Aws\Kms\KmsClient;
use Dotenv\Dotenv;

// ❗ path fix
$dotenv = Dotenv::createImmutable(__DIR__ . '/../');
$dotenv->load();

$fas2key = $_ENV['FAST2SMS'];

$curl = curl_init();

    curl_setopt_array($curl, [
        CURLOPT_URL => "https://www.fast2sms.com/dev/bulkV2",
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => "POST",
        CURLOPT_POSTFIELDS => json_encode($data),
        CURLOPT_HTTPHEADER => [
            "authorization: $fas2key",
            "content-type: application/json"
        ]
    ]);

    $response = curl_exec($curl);
    curl_close($curl);

    ?>