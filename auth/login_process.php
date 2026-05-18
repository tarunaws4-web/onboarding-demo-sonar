<?php
error_reporting(0); // ❗ important (JSON break na ho)

session_start();
require_once '../db.php';
include 'kms/kms_config.php';

header('Content-Type: application/json');

/* =========================
   🔐 KMS DECRYPT FUNCTION
========================= */
function decryptData($data)
{
    if (empty($data)) return '';

    global $kmsClient;

    $decoded = json_decode(base64_decode($data), true);

    // not encrypted → return same
    if (!is_array($decoded) || !isset($decoded['key'])) {
        return $data;
    }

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

        return $decrypted !== false ? $decrypted : '';

    } catch (Exception $e) {
        return '';
    }
}

/* =========================
   🔐 INPUT VALIDATION
========================= */
$email = trim($_POST['email'] ?? '');
$password = $_POST['password'] ?? '';

if (!$email || !$password) {
    echo json_encode([
        "status" => "error",
        "message" => "Email & Password required"
    ]);
    exit;
}

/* =========================
   🔍 FETCH USERS
========================= */
$query = "SELECT id, username, email, password, role FROM users";
$result = mysqli_query($mysqli, $query);

if (!$result) {
    echo json_encode([
        "status" => "error",
        "message" => "Database error"
    ]);
    exit;
}

/* =========================
   🔍 MATCH USER
========================= */
while ($row = mysqli_fetch_assoc($result)) {

    $decEmail = decryptData($row['email']);

    if ($decEmail === $email) {

        /* 🔐 PASSWORD VERIFY */
        if (!password_verify($password, $row['password'])) {
            echo json_encode([
                "status" => "error",
                "message" => "Incorrect password"
            ]);
            exit;
        }

        /* 🔥 SECURITY — prevent session fixation */
        session_regenerate_id(true);

        /* 🔥 clean residue from previous merchant session in same browser */
        unset($_SESSION['merchant_info']);
        unset($_SESSION['session_token']);
        unset($_SESSION['email_verified']);
        unset($_SESSION['phone_verified']);
        unset($_SESSION['otp_data']);

        /* 🔐 SET SESSION (DECRYPTED) */
        $_SESSION['user'] = [
            'id' => $row['id'],
            'username' => decryptData($row['username']),
            'email' => $email,
            'role' => decryptData($row['role'])
        ];

        echo json_encode([
            "status" => "success",
            "redirect" => "merchants-list.php"
        ]);
        exit;
    }
}

/* =========================
   ❌ USER NOT FOUND
========================= */
echo json_encode([
    "status" => "error",
    "message" => "Email not found"
]);