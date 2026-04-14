<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);
include '../db.php';
include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';

session_start();

header('Content-Type: application/json');

/* =========================
   🔐 AUTH CHECK
========================= */
$application_id = $_SESSION['admin_update_id'] ?? '';

if (empty($application_id)) {
    echo json_encode(["success" => false, "message" => "Unauthorized"]);
    exit;
}

/* =========================
   📥 GET JSON DATA
========================= */
$data = json_decode(file_get_contents("php://input"), true);

if (!$data) {
    echo json_encode(["success" => false, "message" => "Invalid data"]);
    exit;
}

/* =========================
   🧹 SANITIZE + ENCRYPT
========================= */

function enc($val) {
    return !empty($val) ? encryptData(trim($val)) : null;
}

$status                = enc($data['status'] ?? '');
$coment                = enc($data['coment'] ?? '');

$kycverification       = enc($data['kycverification'] ?? '');
$kyccomment            = enc($data['kyccomment'] ?? '');

$documentsverification = enc($data['documentsverification'] ?? '');
$documentscomment      = enc($data['documentscomment'] ?? '');

$bankverification      = enc($data['bankverification'] ?? '');
$bankcomment           = enc($data['bankcomment'] ?? '');

/* =========================
   🧠 BUILD DYNAMIC QUERY
========================= */

$fields = [];
$params = [];
$types  = "";

/* helper */
function addField(&$fields, &$params, &$types, $column, $value) {
    if (!is_null($value)) {
        $fields[] = "$column=?";
        $params[] = $value;
        $types   .= "s";
    }
}

/* add fields */
addField($fields, $params, $types, "status", $status);
addField($fields, $params, $types, "coment", $coment);

addField($fields, $params, $types, "kycverification", $kycverification);
addField($fields, $params, $types, "kyccomment", $kyccomment);

addField($fields, $params, $types, "documentsverification", $documentsverification);
addField($fields, $params, $types, "documentscomment", $documentscomment);

addField($fields, $params, $types, "bankverification", $bankverification);
addField($fields, $params, $types, "bankcomment", $bankcomment);

/* nothing to update */
if (empty($fields)) {
    echo json_encode(["success" => false, "message" => "No data to update"]);
    exit;
}

/* =========================
   🛠️ FINAL QUERY
========================= */

$query = "UPDATE business_applications SET " . implode(", ", $fields) . " WHERE id=?";
$params[] = $application_id;
$types   .= "s";

/* =========================
   🚀 EXECUTE
========================= */

$stmt = $mysqli->prepare($query);

if (!$stmt) {
    echo json_encode(["success" => false, "message" => $mysqli->error]);
    exit;
}

$stmt->bind_param($types, ...$params);

if ($stmt->execute()) {
    echo json_encode([
        "success" => true,
        "message" => "Application Updated Successfully"
    ]);
} else {
    echo json_encode([
        "success" => false,
        "message" => $stmt->error
    ]);
}

$stmt->close();