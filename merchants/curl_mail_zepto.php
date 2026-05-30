<?php

require __DIR__ . '/../vendor/autoload.php';
use Aws\Kms\KmsClient;
use Dotenv\Dotenv;

// ❗ path fix
$dotenv = Dotenv::createImmutable(__DIR__ . '/../');
$dotenv->load();

$zeptokey = $_ENV['ZEPTO_MAIL'];


curl_setopt_array($curl, [
    CURLOPT_URL => $_ENV['ZEPTO_MAIL_URL'],
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CUSTOMREQUEST => 'POST',
    CURLOPT_POSTFIELDS => json_encode($data),
    CURLOPT_HTTPHEADER => [
        'Accept: application/json',
        'Content-Type: application/json',
        // ❗ variable fix
        'Authorization: Zoho-enczapikey ' . $zeptokey
    ],
    /* F-59: timeouts + TLS verify */
    CURLOPT_CONNECTTIMEOUT => 5,
    CURLOPT_TIMEOUT        => 15,
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_SSL_VERIFYHOST => 2,
]);

$response = curl_exec($curl);

?>