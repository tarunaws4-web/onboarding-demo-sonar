<?php 

// Load AWS SDK (adjust the path to aws-sdk-php)
require __DIR__ . '/aws/aws-autoloader.php';

$ds = __DIR__ . '/aws/aws-autoloader.php';

echo $ds;


use Aws\S3\S3Client;
use Aws\Exception\AwsException;


// AWS Config
$bucket    = "imoneypg-onboarding-uat-static";   // only bucket name
$region    = "ap-south-1";        // your bucket region
$awsKey    = "AKIA5JQIL4OY4FKBOJW3";
$awsSecret = "uDHB12twsHxkqo07XWw1oF2hvb9NaL2w770e05lg";


// DB Connection (db.php must create $mysqli)
include 'db.php';


// Create S3 Client
$s3 = new S3Client([
    'version' => 'latest',
    'region'  => $region,
    'credentials' => [
        'key'    => $awsKey,
        'secret' => $awsSecret,
    ],
]);


// File upload handling
if (isset($_FILES['fileToUpload']) && $_FILES['fileToUpload']['error'] === UPLOAD_ERR_OK) {
    // Create unique file name
    $bucket = 'imoneypg-onboarding-uat-static'; // आपका bucket name
    $folder = 'imoneypg-uat/';     // folder name (end में slash जरूरी है)

    $fileName     = time() . "_" . basename($_FILES['fileToUpload']['name']);
    $fileTempPath = $_FILES['fileToUpload']['tmp_name'];


    try {
        // Upload file to S3 inside IT_STARPAY/uploads/
        $result = $s3->putObject([
            'Bucket'     => $bucket,
            'Key'    => $folder . $fileName,
            'SourceFile' => $fileTempPath,
            'ACL'        => 'public-read' // optional, makes file public
        ]);

        // Get file URL
        $fileUrl = $result['ObjectURL'];

        // Save file info in MySQL
        $stmt = $mysqli->prepare("INSERT INTO media_files (file_name, file_url) VALUES (?, ?)");
        $stmt->bind_param("ss", $fileName, $fileUrl);
        $stmt->execute();
        $stmt->close();

        echo "✅ File uploaded to S3 and URL saved in DB.<br>";
        echo "🌐 File URL: <a href='$fileUrl' target='_blank'>$fileUrl</a>";

    } catch (AwsException $e) {
        echo "❌ Upload failed: " . $e->getMessage();
    }

} 

else {
    echo "❌ No file uploaded or error in file.";
}

?>