<?php
// error_reporting(0);

error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
require_once '../db.php';
include 'kms/kms_config.php';
include 'kms/kms_helper.php';

header('Content-Type: application/json');

$createdBy = $_SESSION['user']['email'] ?? '';
$encCreatedBy = encryptData($createdBy);

function decryptData($data)
{
    if (empty($data)) return '';

    global $kmsClient;

    $decoded = json_decode(base64_decode($data), true);

    // agar encrypted nahi hai → return same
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
   🔐 INPUT
========================= */
$username = trim($_POST['username'] ?? '');
$email    = trim($_POST['email'] ?? '');
$password = $_POST['password'] ?? '';
$role     = $_POST['role'] ?? 'user';

if (!$username || !$email || !$password) {
    echo json_encode([
        "status" => "error",
        "message" => "All fields are required"
    ]);
    exit;
}

/* =========================
   🔐 VALIDATION
========================= */
if (!in_array($role, ['user', 'admin'])) {
    echo json_encode([
        "status" => "error",
        "message" => "Invalid role"
    ]);
    exit;
}

/* =========================
   🔐 ENCRYPT (KMS)
========================= */
$encUsername = encryptData($username);
$encEmail    = encryptData($email);
$hashedPass  = password_hash($password, PASSWORD_DEFAULT);

/* =========================
   🔍 CHECK EXISTING (loop because encrypted)
========================= */
$res = mysqli_query($mysqli, "SELECT id, email, username FROM users");

while ($row = mysqli_fetch_assoc($res)) {

    $decEmail = decryptData($row['email']);
    $decUser  = decryptData($row['username']);

    if ($decEmail === $email || $decUser === $username) {
        echo json_encode([
            "status" => "error",
            "message" => "User already exists"
        ]);
        exit;
    }
}

/* =========================
   💾 INSERT
========================= */
$stmt = $mysqli->prepare("
INSERT INTO users (username, email, password, role, created_by) 
VALUES (?, ?, ?, ?, ?)
");

$stmt->bind_param("sssss", $encUsername, $encEmail, $hashedPass, $role, $encCreatedBy);

// if (empty($createdBy)) {
//     echo json_encode([
//         "status" => "error",
//         "message" => "Unauthorized: Admin not found"
//     ]);
//     exit;
// }

if ($stmt->execute()) {

    $_SESSION['user'] = [
        'id' => $mysqli->insert_id,
        'username' => $username, // decrypted hi store karo session me
        'email' => $email,
        'role' => $role
    ];

    echo json_encode([
        "status" => "success",
        "message" => "Registration successful 🚀",
        "redirect" => "merchants-list.php"
    ]);
    exit;

} else {
    echo json_encode([
        "status" => "error",
        "message" => "DB Error"
    ]);
}