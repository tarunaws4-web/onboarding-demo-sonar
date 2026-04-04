<?php

session_start();

// AWS SDK load
require __DIR__ . '/aws/aws-autoloader.php';

use Aws\S3\S3Client;
use Aws\Exception\AwsException;

// DB connection
// include 'db.php';

/* =========================
   AWS CONFIG
========================= */

$bucket    = "imoneypg-uat-static-onboarding";
$region    = "ap-south-1";
$awsKey    = "AKIAZ53HEFK26DNKIIEM";
$awsSecret = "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";

/* =========================
   CREATE S3 CLIENT
========================= */

$s3 = new S3Client([
    'version' => 'latest',
    'region'  => $region,
    'credentials' => [
        'key'    => $awsKey,
        'secret' => $awsSecret,
    ],
]);

/* =========================
   FILE UPLOAD
========================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!isset($_FILES['fileToUpload']) || $_FILES['fileToUpload']['error'] !== UPLOAD_ERR_OK) {

        echo "❌ File upload error<br>";

        echo "<pre>";
        print_r($_FILES);
        echo "</pre>";

        exit;
    }

    $fileName     = time() . "_" . basename($_FILES['fileToUpload']['name']);
    $fileTempPath = $_FILES['fileToUpload']['tmp_name'];

    $folder = "imoneypg-uat/"; // S3 folder

    try {

        /* =========================
           UPLOAD TO S3
        ========================= */

        $result = $s3->putObject([
            'Bucket'     => $bucket,
            'Key'        => $folder . $fileName,
            'SourceFile' => $fileTempPath
            // 'ACL'        => 'public-read',
            // 'ContentType' => mime_content_type($fileTempPath),
            //         'ServerSideEncryption' => 'AES256'
        ]);

        $fileUrl = $result['ObjectURL'];

        /* =========================
           SAVE IN DB
        ========================= */

        // $stmt = $mysqli->prepare("INSERT INTO media_files (file_name, file_url) VALUES (?, ?)");

        // if (!$stmt) {
        //     echo "❌ DB Error: " . $mysqli->error;
        //     exit;
        // }

        // $stmt->bind_param("ss", $fileName, $fileUrl);
        // $stmt->execute();
        // $stmt->close();

        /* =========================
           SUCCESS OUTPUT
        ========================= */

        echo "✅ File uploaded successfully!<br><br>";

        echo "📄 File Name: " . $fileName . "<br><br>";

        echo "🌐 URL: <a href='$fileUrl' target='_blank'>$fileUrl</a>";

    } catch (AwsException $e) {

        echo "❌ AWS Error: " . $e->getMessage();

    } catch (Exception $e) {

        echo "❌ General Error: " . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>S3 Upload</title>
</head>
<body>

<h2>Upload File to S3</h2>

<form action="" method="POST" enctype="multipart/form-data">
    
    <input type="file" name="fileToUpload" required>
    
    <br><br>

    <button type="submit">Upload File</button>

</form>

</body>
</html>