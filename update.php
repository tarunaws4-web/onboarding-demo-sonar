<?php
include 'db.php';

require __DIR__ . '/aws/aws-autoloader.php';
include 'audit/audit_helper.php';


session_start();
$admin_email = $_SESSION['user']['username'];

use Aws\S3\S3Client;
use Aws\Exception\AwsException;


// $dotenv = Dotenv::createImmutable(__DIR__);
// $dotenv->load();

// AWS Config
include 'auth/aws_config.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $status = trim($_POST['emailorphone']);


    function clean($data)
    {
        return htmlspecialchars(strip_tags(trim($data)));
    }
    $application_id = $_POST['id'];
    $uniqueID = $application_id;
    if (!$application_id) {
        die("❌ Application ID missing.");
    }

    // log fetch
    $oldDataQuery = $mysqli->query("SELECT * FROM business_applications WHERE id = '$application_id'");
    $oldData = $oldDataQuery->fetch_assoc();
    // ///////


    ini_set('display_errors', 1);
    ini_set('display_startup_errors', 1);
    error_reporting(E_ALL);
    // ========== Collect and sanitize all fields ==========
    $fields = [
        'businessname',
        'applicantname',
        'entity',
        'doi',
        'nob',
        'businesscategory',
        'businesssubcategory',
        'gstin',
        'pan',
        'registeredbsuiness',
        'operatingaddress',
        'url',
        'businessnumber',
        'alternnumber',
        'supportemail',
        'fullname',
        'designation',
        'number',
        'personalemail',
        'aadhaarnumber',
        'pannumber',
        'fullnameadn',
        'designationadn',
        'numberadn',
        'personalemailadn',
        'aadhaarnumberadn',
        'pannumberadn',
        'accountname',
        'bankname',
        'branchname',
        'accountnumber',
        'ifsccode',
        'accounttype',
        'totalvolume',
        'numberofusers',
        'sixmonthprojectionamount',
        'sixmonthprojectionuser',
        'numoftransactions',
        'disbursedamount',
        'mintransaction',
        'maxtransaction',
        'thresholdlimit',
        'status',
        'coment',
        'placevalue',
        'kycverification',
        'documentsverification',
        'bankverification',
        'kyccomment',
        'documentscomment',
        'bankcomment'
    ];

    foreach ($fields as $field) {
        $$field = clean($_POST[$field] ?? '');
    }

    // ========== Update business_applications table ==========
    $setApp = [];
    foreach ($fields as $field) {
        $val = $mysqli->real_escape_string($$field);
        $setApp[] = "$field = '$val'";
    }

    $updateApp = "UPDATE business_applications SET " . implode(', ', $setApp) . " WHERE id = '$application_id'";
    mysqli_query($mysqli, $updateApp);

    $newDataQuery = $mysqli->query("SELECT * FROM business_applications WHERE id = '$application_id'");
    $newData = $newDataQuery->fetch_assoc();

    foreach ($fields as $field) {

        $oldValue = $oldData[$field] ?? '';
        $newValue = $newData[$field] ?? '';

        if (trim((string) $oldValue) !== trim((string) $newValue)) {

            createAuditLog(
                $mysqli,
                $application_id,
                $admin_email,
                "UPDATE",
                "business_applications",
                $field,
                $oldValue,
                $newValue
            );
        }
    }

    // ===== OLD DOCUMENT DATA =====
    $oldDocQuery = $mysqli->query("
    SELECT * FROM business_documents 
    WHERE application_id = '$application_id'
");
    $oldDoc = $oldDocQuery->fetch_assoc();


    // ========== Handle file uploads and update business_documents ==========
    $uploadDir = 'uploads/';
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
        'bofile',
        'rentfile',
        'annexurebfile',
        'cancelledchequefile',
        'aadhaaradnfile',
        'personalpanadnfile',
        'signatoryphotoadnfile',
        'addressadnfile',
        'signatorysignfile',
        'signatorysignadnfile'
    ];

    $updateFileParts = [];

    foreach ($fileFields as $field) {
        if (isset($_FILES[$field]) && $_FILES[$field]['error'] === UPLOAD_ERR_OK) {
            $originalName = basename($_FILES[$field]['name']);

            // 🧼 Get file extension
            $ext = pathinfo($originalName, PATHINFO_EXTENSION);

            // Default clean name (fallback)
            $alias = $field;

            // Map field → custom alias
            switch ($field) {
                case 'aadhaarfile':
                    $alias = 'aadhaar_new';
                    break;
                case 'personalpanfile':
                    $alias = 'pan_new';
                    break;
                case 'photograph':
                    $alias = 'photo_new';
                    break;
                case 'addressfile':
                    $alias = 'address_new';
                    break;
                case 'signatorysignfile_new':
                    $alias = 'sign_new';
                    break;
                case 'coifile':
                    $alias = 'coa_new';
                    break;
                case 'moafile':
                    $alias = 'moa_new';
                    break;
                case 'aoafile':
                    $alias = 'aoa_new';
                    break;
                case 'brfile':
                    $alias = 'br_new';
                    break;
                case 'udyamfile':
                    $alias = 'udyam_new';
                    break;
                case 'gstinfile':
                    $alias = 'gstin_new';
                    break;
                case 'bofile':
                    $alias = 'bo_new';
                    break;
                case 'rentfile':
                    $alias = 'rent_new';
                    break;
                case 'annexurebfile':
                    $alias = 'annexureb_new';
                    break;
                case 'cancelledchequefile':
                    $alias = 'cancelledcheque_new';
                    break;
                case 'aadhaaradnfile':
                    $alias = 'aadhaar2_new';
                    break;
                case 'personalpanadnfile':
                    $alias = 'pan2_new';
                    break;
                case 'signatoryphotoadnfile':
                    $alias = 'photo2_new';
                    break;
                case 'addressadnfile':
                    $alias = 'address2_new';
                    break;
                case 'signatorysignadnfile':
                    $alias = 'sign2_new';
                    break;
            }

            // 🔐 Final filename = uniqueID + alias + extension
            // $fileName = $uniqueID . "_" . $alias;
            $fileName = $uniqueID . "_" . $alias . "." . $ext;
            $targetPath = $uploadDir . $fileName;

            // $cleanName = preg_replace('/[^a-zA-Z0-9.\-_]/', '_', $originalName);
            // $uniqueName = uniqid() . "_" . $cleanName;
            // $targetPath = $uploadDir . $uniqueName;

            // if (move_uploaded_file($_FILES[$field]['tmp_name'], $targetPath)) {
            //     $safePath = $mysqli->real_escape_string($targetPath);
            //     $updateFileParts[] = "$field = '$safePath'";

            // }
            if (move_uploaded_file($_FILES[$field]['tmp_name'], $targetPath)) {

                try {

                    $s3Result = $s3->putObject([
                        'Bucket' => $bucket,
                        'Key' => $_ENV['AWS_BUCKET_FOLDER'] . $fileName,
                        'SourceFile' => $targetPath,
                    ]);

                    // ✅ Always save S3 URL
                    $s3Url = $s3Result['ObjectURL'];

                    $safePath = $mysqli->real_escape_string($s3Url);
                    $updateFileParts[] = "$field = '$safePath'";

                    // delete local file
                    if (file_exists($targetPath)) {
                        unlink($targetPath);
                    }

                } catch (AwsException $e) {
                    echo "S3 Upload Failed: " . $e->getMessage();
                    exit;
                }

            }
        } else {
            $uploadedFiles[$field] = '';
        }
    }

    if (!empty($updateFileParts)) {
        $updateFilesQuery = "UPDATE business_documents SET " . implode(', ', $updateFileParts) . " WHERE application_id = '$application_id'";
        mysqli_query($mysqli, $updateFilesQuery);
    }

    // echo "<pre>";
    // print_r($_FILES);
    // echo "</pre>";

    // Redirect or display message

    if (!empty($updateFileParts)) {

        $updateFilesQuery = "UPDATE business_documents 
                         SET " . implode(', ', $updateFileParts) . " 
                         WHERE application_id = '$application_id'";

        $mysqli->query($updateFilesQuery);

        // ===== FETCH NEW DOCUMENT DATA =====
        $newDocQuery = $mysqli->query("
        SELECT * FROM business_documents 
        WHERE application_id = '$application_id'
    ");
        $newDoc = $newDocQuery->fetch_assoc();

        // ===== COMPARE DOCUMENTS =====
        foreach ($fileFields as $field) {

            $oldValue = $oldDoc[$field] ?? '';
            $newValue = $newDoc[$field] ?? '';

            if (trim((string) $oldValue) !== trim((string) $newValue)) {

                createAuditLog(
                    $mysqli,
                    $application_id,
                    $admin_email,
                    "DOCUMENT_UPDATE",
                    "business_documents",
                    $field,
                    $oldValue,
                    $newValue
                );
            }
        }
    }


    header("Location: update_confirm.php?id=$application_id");
    exit;
} else {
    echo "❌ Invalid request method.";
}
