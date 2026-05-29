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
        CURLOPT_URL => $_ENV['FAST_SMS_URL'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => "POST",
        CURLOPT_POSTFIELDS => json_encode($data),
        CURLOPT_HTTPHEADER => [
            "authorization: $fas2key",
            "content-type: application/json"
        ],
        /* F-59: timeouts to avoid hung PHP-FPM workers */
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);

    $response = curl_exec($curl);
    curl_close($curl);

    ?>