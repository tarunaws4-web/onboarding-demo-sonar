<?php

require __DIR__ . '/../../vendor/autoload.php';

use Aws\Kms\KmsClient;
use Dotenv\Dotenv;

$dotenv = Dotenv::createImmutable(__DIR__ . '/../../');
$dotenv->load();

$region = $_ENV['AWS_REGION'] ?? 'ap-south-1';

// $kmskey = $_ENV['AWS_KMS_KEY'];
// $kmssecret = $_ENV['AWS_KMS_SECRET'];


// // $kmsClient = new KmsClient([
// //     'version' => 'latest',
// //     'region'  => $region,
// //     'credentials' => [
// //         'key'    => $kmskey,
// //         'secret' => $kmssecret,
// //     ]
// // ]);


$kmsClient = new KmsClient([
    'version' => 'latest',
    'region'  => $region
]);


$KMS_KEY_ID = $_ENV['AWS_KMS_KEY_ID'] ?? null;

if (empty($KMS_KEY_ID)) {
    throw new Exception('AWS_KMS_KEY_ID is missing in .env file');
}

