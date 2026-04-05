<?php

include '../db.php';
include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';

session_start();

header('Content-Type: application/json');

/* 🔥 DEBUG (temporary) */
// ini_set('display_errors', 1);
// error_reporting(E_ALL);

$pan = $_POST['pan'] ?? '';
$application_id = $_SESSION['merchant_info']['application_id'] ?? '';

try {

    /* 🔐 SAFE ENCRYPT */
    if (!empty($pan) && function_exists('encryptValue')) {
        $pan = encryptValue($pan);
    }

    $stmt = $mysqli->prepare("UPDATE business_applications SET pannumberadn=? WHERE id=?");

    if (!$stmt) {
        throw new Exception("Prepare failed: " . $mysqli->error);
    }

    $stmt->bind_param("ss", $pan, $application_id);

    if ($stmt->execute()) {

        echo json_encode([
            "status" => "success"
        ]);

    } else {

        throw new Exception("Execute failed: " . $stmt->error);
    }

} catch (Throwable $e) {

    echo json_encode([
        "status" => "error",
        "message" => $e->getMessage()
    ]);
}

exit;