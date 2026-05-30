<?php

// ini_set('display_errors', 1);
// error_reporting(E_ALL);

require __DIR__ . '/../vendor/autoload.php';

use Aws\S3\S3Client;
use Dotenv\Dotenv;

$dotenv = Dotenv::createImmutable(__DIR__ . '/../');
$dotenv->safeLoad();

$bucket  = $_ENV['AWS_BUCKET'] ?? getenv('AWS_BUCKET') ?? 'imoneypg-onboarding-data-368310207101-ap-south-1-an';
$region  = $_ENV['AWS_REGION'] ?? getenv('AWS_REGION') ?? 'ap-south-1';
$baseUrl = $_ENV['AWS_BASE_URL'] ?? getenv('AWS_BASE_URL') ?? 'https://kyc.imoneypg.com';

// $awsKey    = $_ENV['AWS_ACCESS_KEY_ID'];
// $awsSecret = $_ENV['AWS_SECRET_ACCESS_KEY'];

// $s3 = new S3Client([
//     'version' => 'latest',
//     'region'  => $region,
//     'credentials' => [
//         'key'    => $awsKey,
//         'secret' => $awsSecret,
//     ],
// ]);

// $s3 = new S3Client([
//     'version' => 'latest',
//     'region'  => $region
// ]);




?>
