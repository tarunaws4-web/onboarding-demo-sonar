<?php

ini_set('display_errors', 1);
error_reporting(E_ALL);


use Aws\S3\S3Client;
use Aws\Exception\AwsException;
use Dotenv\Dotenv;

// 🔥 correct path (IMPORTANT)
require __DIR__ . '/../vendor/autoload.php';

// 🔥 load .env from root
$dotenv = Dotenv::createImmutable(__DIR__ . '/../');
$dotenv->load();

// ✅ test
// echo $_ENV['AWS_ACCESS_KEY_ID'];
// exit;

// AWS Config
$bucket    = $_ENV['AWS_BUCKET'];  // only bucket name
$region    = $_ENV['AWS_REGION'];       // your bucket region
$awsKey    = $_ENV['AWS_ACCESS_KEY_ID'];
$awsSecret = $_ENV['AWS_SECRET_ACCESS_KEY'];

// Create S3 Client
$s3 = new S3Client([
    'version' => 'latest',
    'region'  => $region,
    'credentials' => [
        'key'    => $awsKey,
        'secret' => $awsSecret,
    ],
]);

 $baseUrl = "https://uat-static.imoneypg.com";
//  $uploadedFiles[$field] = $baseUrl . "/imoneypg-uat/" . $fileName;

// test connection
// try {

//     $s3 = new S3Client([
//         'version' => 'latest',
//         'region'  => $region,
//         'credentials' => [
//             'key'    => $awsKey,
//             'secret' => $awsSecret,
//         ],
//     ]);

//     // ✅ bucket check
//     $s3->headBucket(['Bucket' => $bucket]);

//     $aws_status = true;

// } catch (AwsException $e) {

//     $aws_status = false;
//     $aws_error  = $e->getAwsErrorMessage();

// } catch (Exception $e) {

//     $aws_status = false;
//     $aws_error  = $e->getMessage();
// }




?>
