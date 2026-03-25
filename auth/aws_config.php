<?php

use Aws\S3\S3Client;
use Aws\Exception\AwsException;
 

// $dotenv = Dotenv::createImmutable(__DIR__);
// $dotenv->load();

// AWS Config
$bucket    = "imoneypg-uat-static-onboarding";   // only bucket name
$region    = "ap-south-1";        // your bucket region
$awsKey    = "AKIAZ53HEFK26DNKIIEM";
$awsSecret = "AR0Whr2VpzByvre6PtvPSuFAFxPFcsTuXT1N5s6f";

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
