<?php


session_start();

header('Content-Type: application/json');

include '../db.php';
error_reporting(E_ALL);
ini_set('display_errors', 1);

/* 🔥 NEW ADD */
include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';

// require __DIR__ . '/../aws/aws-autoloader.php';
include '../auth/aws_config.php';

use Aws\S3\S3Client;
use Aws\Exception\AwsException;

/* ❌ OLD ENCRYPT FUNCTION REMOVED */
/*
function encryptData($data) {
    if ($data === null || $data === '') return $data;

    $key = hash('sha256', SECRET_KEY);
    $iv = substr(hash('sha256', SECRET_IV), 0, 16);

    return base64_encode(openssl_encrypt($data, "AES-256-CBC", $key, 0, $iv));
}
*/

/* check application */

if (!isset($_POST['application_id'])) {
    echo json_encode(["status" => "error", "message" => "Application ID missing"]);
    exit;
}

/* Admin (staff) session can upload on behalf of any merchant — uses POST id.
   Merchant session always uses their own session-bound application_id. */
if (!empty($_SESSION['merchant_info']['application_id'])) {
    $application_id = $_SESSION['merchant_info']['application_id'];
} elseif (!empty($_SESSION['user']) && !empty($_POST['application_id'])) {
    $application_id = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string) $_POST['application_id']);
} else {
    echo json_encode(["status" => "error", "message" => "Unauthorized"]);
    exit;
}

/* upload folder */

$uploadDir = "../uploads/";

if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0777, true);
}

/* allowed extensions */

$allowedExt = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];

/* document fields */

$fileFields = [
    'aadhaarfile',
    'personalpanfile',
    'photograph',
    'addressfile',
    'coifile',
    'moafile',
    'aoafile',
    'brfile',
    'udyamfile',
    'gstinfile',
    'businesspanfile',
    'bofile',
    'rentfile',
    'trustdeedfile',
    'annexurebfile',
    'cancelledchequefile',
    'chequefileadn',          /* secondary bank cancelled cheque #2 */
    'aadhaaradnfile',
    'personalpanadnfile',
    'signatoryphotoadnfile',
    'addressadnfile',
    'signatorysignfile',
    'signatorysignadnfile'
];

$uploadedFiles = [];

foreach ($fileFields as $field) {
    if (isset($_FILES[$field]) && $_FILES[$field]['error'] === UPLOAD_ERR_OK) {
        $originalName = basename($_FILES[$field]['name']);
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

        if (!in_array($ext, $allowedExt)) {
            continue;
        }

        $alias = $field;
        switch ($field) {
            case 'aadhaarfile': $alias = 'aadhaar'; break;
            case 'personalpanfile': $alias = 'pan'; break;
            case 'photograph': $alias = 'photo'; break;
            case 'addressfile': $alias = 'address'; break;
            case 'signatorysignfile': $alias = 'sign'; break;

            case 'coifile': $alias = 'coi'; break;
            case 'moafile': $alias = 'moa'; break;
            case 'aoafile': $alias = 'aoa'; break;
            case 'brfile': $alias = 'br'; break;
            case 'udyamfile': $alias = 'udyam'; break;

            case 'gstinfile': $alias = 'gst'; break;
            case 'businesspanfile': $alias = 'businesspan'; break;
            case 'bofile': $alias = 'bo'; break;
            case 'rentfile': $alias = 'rent'; break;
            case 'trustdeedfile': $alias = 'trustdeed'; break;
            case 'annexurebfile': $alias = 'annexureb'; break;
            case 'cancelledchequefile': $alias = 'cheque'; break;
            case 'chequefileadn':       $alias = 'cheque2'; break;


            case 'aadhaaradnfile': $alias = 'aadhaar2'; break;
            case 'personalpanadnfile': $alias = 'pan2'; break;
            case 'signatoryphotoadnfile': $alias = 'photo2'; break;
            case 'addressadnfile': $alias = 'address2'; break;
            case 'signatorysignadnfile': $alias = 'sign2'; break;
        }

        $fileName = $application_id . "_" . $alias . "." . $ext;
        $targetPath = $uploadDir . $fileName;

        if (move_uploaded_file($_FILES[$field]['tmp_name'], $targetPath)) {

            try {

                $result = $s3->putObject([
                    'Bucket' => $bucket,
                    'Key' => $_ENV['AWS_BUCKET_FOLDER'] . $fileName,
                    'SourceFile' => $targetPath,
                    'ContentType' => mime_content_type($targetPath),
                    'ServerSideEncryption' => 'AES256'
                ]);

                $baseUrl = $_ENV['AWS_BASE_URL'];
                $fileUrl = $baseUrl . $_ENV['AWS_BUCKET_FOLDER'] . $fileName;

                /* 🔐 ENCRYPT URL BEFORE DB SAVE (KMS) */
                $encUrl = encryptData($fileUrl);

                $uploadedFiles[$field] = $encUrl;

                if (file_exists($targetPath)) {
                    unlink($targetPath);
                }

            } catch (AwsException $e) {

                echo json_encode([
                    "status" => "error",
                    "message" => "S3 Upload Failed",
                    "error" => $e->getAwsErrorMessage()
                ]);
                exit;
            }

        } else {
            $uploadedFiles[$field] = '';
        }

    } else {
        $uploadedFiles[$field] = '';
    }
}

/* update DB */

if (!empty($uploadedFiles)) {
    $set = [];
    foreach ($uploadedFiles as $column => $url) {
        if (!empty($url)) {
            $set[] = "$column='" . $url . "'";
        }
    }

    if (!empty($set)) {
        $sql = "UPDATE business_documents SET " . implode(",", $set) . " WHERE application_id='$application_id'";
        mysqli_query($mysqli, $sql);
    }
}

/* 📍 If the cancelled-cheque file was uploaded in this batch, mark
   onboarding_step = 3 (bank step reached). Idempotent via GREATEST so a
   later step can't be regressed. */
if (!empty($uploadedFiles['cancelledchequefile'])) {
    try {
        $stChq = $mysqli->prepare("
            UPDATE business_applications
               SET onboarding_step = GREATEST(COALESCE(onboarding_step,0), 3)
             WHERE id = ?
             LIMIT 1
        ");
        if ($stChq) {
            $stChq->bind_param("s", $application_id);
            $stChq->execute();
            $stChq->close();
        }
    } catch (\Throwable $e) {
        error_log('[upload_document cheque step3] ' . $e->getMessage());
    }
}

/* response */

echo json_encode([
    "status" => "success",
    "files" => $uploadedFiles
]);