<?php

include '../db.php';
include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';
include '../audit/audit_helper.php';

session_start();

header('Content-Type: application/json');


$pan            = $_POST['pan'] ?? '';
$application_id = $_SESSION['admin_update_id'] ?? '';
$admin_email    = $_SESSION['user']['email']   ?? 'unknown';

try {

    /* 🔐 encrypt */
    if (!empty($pan) && function_exists('encryptData')) {
        $pan = encryptData($pan);
    }

    /* 📌 AUDIT — fetch old value BEFORE update */
    $oldValues = getOldRowValues($mysqli, 'business_applications', 'id', $application_id, ['pannumberadn']);

    $stmt = $mysqli->prepare("UPDATE business_applications SET pannumberadn=? WHERE id=?");

    if (!$stmt) {
        throw new Exception("Prepare failed: " . $mysqli->error);
    }

    $stmt->bind_param("ss", $pan, $application_id);

    if ($stmt->execute()) {

        /* 🔥 LOG */
        logRowChanges(
            $mysqli,
            'business_applications',
            $application_id,
            $oldValues,
            ['pannumberadn' => $pan],
            $admin_email
        );

        echo json_encode(["status" => "success"]);

    } else {

        throw new Exception("Execute failed: " . $stmt->error);
    }

} catch (Throwable $e) {

    echo json_encode([
        "status"  => "error",
        "message" => $e->getMessage()
    ]);
}

exit;
