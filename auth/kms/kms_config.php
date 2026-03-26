<?php

require __DIR__ . '/../../vendor/autoload.php';
use Aws\Kms\KmsClient;
use Dotenv\Dotenv;

$dotenv = Dotenv::createImmutable(__DIR__ . '/../../');
$dotenv->load();


$kmskey = $_ENV['AWS_KMS_KEY'];
$kmssecret = $_ENV['AWS_KMS_SECRET'];



$kmsClient = new KmsClient([
    'version' => 'latest',
    'region'  => 'ap-south-1',
    'credentials' => [
        'key'    => 'AKIAZ53HEFK2T34KJGOD',
        'secret' => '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',
    ]
]);

$KMS_KEY_ID = $_ENV['AWS_KMS_KEY_ID'];;