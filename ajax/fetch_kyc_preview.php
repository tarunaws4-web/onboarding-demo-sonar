<?php

header('Content-Type: application/json');
// error_reporting(E_ALL);
// ini_set('display_errors', 1);

session_start();
include "../db.php";

/* 🔥 ADD KMS */
include '../auth/kms/kms_config.php';

// require __DIR__ . '/../aws/aws-autoloader.php';
include '../auth/aws_config.php';

use Aws\S3\S3Client;
use Aws\Exception\AwsException;

/* 🔐 NEW KMS DECRYPT FUNCTION */
function decryptData($data)
{
    if (empty($data))
        return $data;

    global $kmsClient;

    try {

        $decoded = json_decode(base64_decode($data), true);

        if (is_array($decoded) && isset($decoded['key'])) {

            $result = $kmsClient->decrypt([
                'CiphertextBlob' => base64_decode($decoded['key'])
            ]);

            $plainKey = $result['Plaintext'];

            $decrypted = openssl_decrypt(
                base64_decode($decoded['ciphertext']),
                'aes-256-gcm',
                $plainKey,
                OPENSSL_RAW_DATA,
                base64_decode($decoded['iv']),
                base64_decode($decoded['tag'])
            );

            if ($decrypted !== false)
                return $decrypted;
        }

    } catch (\Aws\Exception\AwsException $e) {
        error_log("KMS ERROR: " . $e->getMessage());
    } catch (\Throwable $e) {
        error_log("GENERAL ERROR: " . $e->getMessage());
    }

    // fallback (IMPORTANT)
    return $data;
}

/* check id */
if (!isset($_POST['id'])) {
    echo json_encode(["status" => "error", "message" => "Application ID missing"]);
    exit;
}

$id = $_SESSION['merchant_info']['application_id'];

/* F-31: prepared statements — SQLi defence on KYC tables */
$qStmt = $mysqli->prepare("SELECT * FROM business_applications WHERE id = ? LIMIT 1");
$qStmt->bind_param("s", $id);
$qStmt->execute();
$app = $qStmt->get_result()->fetch_assoc();
$qStmt->close();

if (!$app) {
    echo json_encode(["status" => "error", "message" => "Application not found"]);
    exit;
}

/* DOCUMENT DATA */
$dStmt = $mysqli->prepare("SELECT * FROM business_documents WHERE application_id = ? LIMIT 1");
$dStmt->bind_param("s", $id);
$dStmt->execute();
$d = $dStmt->get_result();

if (!$d) {
    echo json_encode([
        "status" => "error",
        "message" => "DOC QUERY ERROR: " . mysqli_error($mysqli)
    ]);
    exit;
}

$doc = mysqli_fetch_assoc($d) ?? [];

/* =========================
   🔥 FILE URL FUNCTION
========================= */
function fileUrl($key)
{

    if (!$key)
        return "";

    $key = decryptData($key);

    if (!$key)
        return "";

    if (strpos($key, "http") === 0) {
        return $key;
    }

    global $s3, $bucket;

    try {

        $cmd = $s3->getCommand('GetObject', [
            'Bucket' => $bucket,
            'Key' => $key
        ]);

        $request = $s3->createPresignedRequest($cmd, '+10 minutes');

        return (string) $request->getUri();

    } catch (Exception $e) {
        return "";
    }
}

/* FINAL DATA */

$data = [

    /* business */

    "businessname" => decryptData($app['businessname']),
    "entity" => decryptData($app['entity']),
    "doi" => decryptData($app['doi']),
    "nob" => decryptData($app['nob']),
    "businesscategory" => decryptData($app['businesscategory']),
    "businesssubcategory" => decryptData($app['businesssubcategory']),
    "gstin" => decryptData($app['gstin']),
    "pan" => decryptData($app['pan']),
    // "business_pan_name" => decryptData($app['business_pan_name']). ' - ' .decryptData($app['pan_status']),
    "business_pan_name" => decryptData($app['business_pan_name']),
    "registeredbsuiness" => decryptData($app['registeredbsuiness']),
    "operatingaddress" => decryptData($app['operatingaddress']),
    "url" => decryptData($app['url']),

    "applicantname" => (
        !empty($app['gender_auth1'])
        ? '' . (
            decryptData($app['gender_auth1']) == 'M' ? 'Mr' :
            (decryptData($app['gender_auth1']) == 'F' ? 'Ms' : 'Other')
        ) . '. '
        : ''
    ).decryptData($app['fullname']),

    "businessnumber" => decryptData($app['businessnumber']),
    "supportemail" => decryptData($app['supportemail']),
    "appurl1" => decryptData($app['appurl1']),
    "appurl2" => decryptData($app['appurl2']),
    "otherurl" => decryptData($app['otherurl']),

    /* signatory */

    "fullname" => (
        !empty($app['gender_auth1'])
        ? '' . (
            decryptData($app['gender_auth1']) == 'M' ? 'Mr' :
            (decryptData($app['gender_auth1']) == 'F' ? 'Ms' : 'Other')
        ) . '. '
        : ''
    ).decryptData($app['fullname']),

   "designation" => !empty(decryptData($app['designation']))
    ? decryptData($app['designation'])
    : (
        strtolower(trim(decryptData($app['entity']))) == 'proprietorship'
            ? 'Proprietor'
            : ''
      ),
    "number" => decryptData($app['number']),
    "personalemail" => decryptData($app['personalemail']),
    "aadhaarnumber" => decryptData($app['aadhaarnumber']),
    "dob_auth1" => decryptData($app['dob_auth1']),
    "pannumber" => decryptData($app['pannumber']),
    "address_auth1" => decryptData($app['address_auth1']),
    "kyc_status_auth1" => decryptData($app['kyc_status_auth1']),
    "email_verified" => $app['email_verified'],
    "phone_verified" => $app['phone_verified'],


    /* signatory 2 */

    "fullnameadn" => (
        !empty($app['gender_auth2'])
        ? '' . (
            decryptData($app['gender_auth2']) == 'M' ? 'Mr' :
            (decryptData($app['gender_auth2']) == 'F' ? 'Ms' : 'Other')
        ) . '. '
        : ''
    ).decryptData($app['fullnameadn']),

    "designationadn" => decryptData($app['designationadn']),
    "numberadn" => decryptData($app['numberadn']),
    "personalemailadn" => decryptData($app['personalemailadn']),
    "aadhaarnumberadn" => decryptData($app['aadhaarnumberadn']),
    "dob_auth2" => decryptData($app['dob_auth2']),
    "pannumberadn" => decryptData($app['pannumberadn']),
     "address_auth2" => decryptData($app['address_auth2']),
     "kyc_status_auth2" => decryptData($app['kyc_status_auth2']),


    /* bank */

    "accountname" => decryptData($app['accountname']),
    "bankname" => decryptData($app['bankname']),
    "branchname" => decryptData($app['branchname']),
    "accountnumber" => decryptData($app['accountnumber']),
    "ifsccode" => decryptData($app['ifsccode']),
    "accounttype" => decryptData($app['accounttype']),

    /* annexure */

    "totalvolume" => decryptData($app['totalvolume']),
    "numberofusers" => decryptData($app['numberofusers']),
    "sixmonthprojectionamount" => decryptData($app['sixmonthprojectionamount']),
    "sixmonthprojectionuser" => decryptData($app['sixmonthprojectionuser']),
    "numoftransactions" => decryptData($app['numoftransactions']),
    "disbursedamount" => decryptData($app['disbursedamount']),
    "mintransaction" => decryptData($app['mintransaction']),
    "maxtransaction" => decryptData($app['maxtransaction']),
    "thresholdlimit" => decryptData($app['thresholdlimit']),
    "place" => decryptData($app['placevalue']),

    /* documents */

    "aadhaarfile" => fileUrl($doc['aadhaarfile']),
    "personalpanfile" => fileUrl($doc['personalpanfile']),
    "photograph" => fileUrl($doc['photograph']),
    "signatorysignfile" => fileUrl($doc['signatorysignfile']),
    "addressfile" => fileUrl($doc['addressfile']),
    "cancelledchequefile" => fileUrl($doc['cancelledchequefile']),

    "aadhaaradnfile" => fileUrl($doc['aadhaaradnfile']),
    "personalpanadnfile" => fileUrl($doc['personalpanadnfile']),
    "signatoryphotoadnfile" => fileUrl($doc['signatoryphotoadnfile']),
    "signatorysignadnfile" => fileUrl($doc['signatorysignadnfile']),
    "addressadnfile" => fileUrl($doc['addressadnfile']),

    "coifile" => fileUrl($doc['coifile']),
    "moafile" => fileUrl($doc['moafile']),
    "aoafile" => fileUrl($doc['aoafile']),
    "brfile" => fileUrl($doc['brfile']),
    "udyamfile" => fileUrl($doc['udyamfile']),
    "gstinfile" => fileUrl($doc['gstinfile']),
    "businesspanfile" => fileUrl($doc['businesspanfile']),
    "bofile" => fileUrl($doc['bofile']),
    "rentfile" => fileUrl($doc['rentfile']),
    "annexurebfile" => fileUrl($doc['annexurebfile']),
    "trustdeedfile" => fileUrl($doc['trustdeedfile'])

];

echo json_encode([
    "status" => "success",
    "data" => $data
]);