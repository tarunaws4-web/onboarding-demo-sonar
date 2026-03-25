<?php
session_start();
require_once '../db.php';

header('Content-Type: application/json');

/* 🔥 KMS */
include '../auth/kms/kms_config.php';

/* 🔐 DECRYPT FUNCTION */
function decryptValue($data)
{
    if (empty($data)) return $data;

    global $kmsClient;

    $decoded = json_decode(base64_decode($data), true);

    if (is_array($decoded) && isset($decoded['key'])) {
        try {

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

            if ($decrypted !== false && !empty($decrypted)) {
                return $decrypted;
            }

        } catch (\Throwable $e) {
            return $data; // 🔥 IMPORTANT FIX
        }
    }

    return $data;
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $emailorphone = trim($_POST['emailorphone'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($emailorphone == "" || $password == "") {
        echo json_encode([
            "status" => "error",
            "message" => "All fields required"
        ]);
        exit;
    }

    /* 🔥 FETCH ALL USERS (encrypted DB) */
    $stmt = $mysqli->prepare("
        SELECT merchant_id, application_id, username, email, phone, password 
        FROM merchant_info
    ");
    $stmt->execute();
    $result = $stmt->get_result();

    $foundUser = null;

    while ($row = $result->fetch_assoc()) {

        $decEmail = decryptValue($row['email']);
        $decPhone = decryptValue($row['phone']);

        if ($emailorphone === $decEmail || $emailorphone === $decPhone) {
            $foundUser = $row;
            break;
        }
    }

    if ($foundUser) {

        $merchant_id = $foundUser['merchant_id'];
        $application_id = $foundUser['application_id'];
        $hashed_password = $foundUser['password'];

        /* 🔐 PASSWORD CHECK */
        if (password_verify($password, $hashed_password)) {

            /* 🔥 DECRYPT BEFORE SESSION STORE */
            $decUsername = decryptValue($foundUser['username']);
            $decEmail    = decryptValue($foundUser['email']);
            $decPhone    = decryptValue($foundUser['phone']);

            $_SESSION['merchant_info'] = [
                'username' => $decUsername,
                'email' => $decEmail,
                'phone' => $decPhone,
                'merchant_id' => $merchant_id,
                'application_id' => $application_id
            ];

            echo json_encode([
                "status" => "success",
                "message" => "Login successful",
                "redirect" => "dashboard.php"
            ]);

        } else {

            echo json_encode([
                "status" => "error",
                "message" => "Incorrect password"
            ]);
        }

    } else {

        echo json_encode([
            "status" => "error",
            "message" => "Email or phone not found"
        ]);
    }

    $stmt->close();
    $mysqli->close();
}
?>