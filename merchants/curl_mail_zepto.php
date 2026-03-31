<?php

require __DIR__ . '/../vendor/autoload.php';
use Aws\Kms\KmsClient;
use Dotenv\Dotenv;

// ❗ path fix
$dotenv = Dotenv::createImmutable(__DIR__ . '/../');
$dotenv->load();

$zeptokey = $_ENV['ZEPTO_MAIL'];


curl_setopt_array($curl, [
    CURLOPT_URL => 'https://api.zeptomail.in/v1.1/email/template',
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CUSTOMREQUEST => 'POST',
    CURLOPT_POSTFIELDS => json_encode($data),
    CURLOPT_HTTPHEADER => [
        'Accept: application/json',
        'Content-Type: application/json',
        // ❗ variable fix
        'Authorization: Zoho-enczapikey ' . $zeptokey
    ]
]);

$response = curl_exec($curl);

?>