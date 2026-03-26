<?php

require __DIR__ . '/../../vendor/autoload.php';
use Aws\Kms\KmsClient;
use Dotenv\Dotenv;

$dotenv = Dotenv::createImmutable(__DIR__ . '/../../');
$dotenv->load();


$kmskey = $_ENV['AWS_KMS_KEY'];
$kmssecret = $_ENV['AWS_KMS_SECRET'];
$region    = $_ENV['AWS_REGION']; 



$kmsClient = new KmsClient([
    'version' => 'latest',
    'region'  => $region,
    'credentials' => [
        'key'    => $kmskey,
        'secret' => $kmssecret,
    ]
]);

$KMS_KEY_ID = $_ENV['AWS_KMS_KEY_ID'];;