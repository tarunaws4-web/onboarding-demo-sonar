<?php
require __DIR__ . '/aws/aws-autoloader.php';

use Aws\S3\S3Client;
use Aws\Exception\AwsException;

// ===== File to fetch =====
$key = "imoneypg-uat/1773988122_nnnnnn.jpg";

// AWS Config
$bucket    = "imoneypg-uat-static-onboarding";
$region    = "ap-south-1";
$awsKey    = "AKIAZ53HEFK26DNKIIEM";
$awsSecret = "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";

// 🔥 CREATE S3 CLIENT (MISSING THA)
$s3 = new S3Client([
    'version' => 'latest',
    'region'  => $region,
    'credentials' => [
        'key'    => $awsKey,
        'secret' => $awsSecret,
    ],
]);

try {

    // 🔥 presigned URL
    $cmd = $s3->getCommand('GetObject', [
        'Bucket' => $bucket,
        'Key'    => $key
    ]);

    $request = $s3->createPresignedRequest($cmd, '+1 minutes');
    $presignedUrl = (string) $request->getUri();
    echo $presignedUrl;

    echo "<h3>Private Media Preview</h3>";
    echo "<img src='{$presignedUrl}' style='max-width:600px;' />";

} catch (AwsException $e) {
    echo "<p style='color:red;'>❌ Error: " . $e->getMessage() . "</p>";
}
?>