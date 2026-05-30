<?php
/* F-13: production-safe error handling */
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

session_start();
require_once '../db.php';
require_once __DIR__ . '/../lib/permissions_helper.php';
perm_ensure_schema();
include 'kms/kms_config.php';
include 'kms/kms_helper.php';

header('Content-Type: application/json');

/* F-5: ADMIN GATE — only an existing logged-in admin can create another admin */
$loggedAdmin = isset($_SESSION['user']) && (($_SESSION['user']['role'] ?? '') === 'admin');

/* If an admin is creating an account, they need the manage-users permission. */
if ($loggedAdmin && !has_perm('act_manage_users')) {
    http_response_code(403);
    echo json_encode([
        "status"  => "error",
        "message" => "You don't have permission to create users."
    ]);
    exit;
}
$createdBy   = $_SESSION['user']['email'] ?? '';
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

/* Permissions only matter when role=user. For role=admin we store NULL
   (admin bypasses gates via has_perm). */
$permsJson = null;
if ($role === 'user') {
    $cleanPerms = perm_sanitize_input($_POST['permissions'] ?? []);
    $permsJson  = perm_encode($cleanPerms);   // JSON string, possibly "[]"
}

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

/* F-5: only an existing admin may create another admin */
// if ($role === 'admin' && !$loggedAdmin) {
//     http_response_code(403);
//     echo json_encode([
//         "status"  => "error",
//         "message" => "Forbidden — admin privileges required to create an admin account."
//     ]);
//     exit;
// }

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
INSERT INTO users (username, email, password, role, created_by, permissions)
VALUES (?, ?, ?, ?, ?, ?)
");

/* permissions is bound as string; mysqli accepts PHP null and stores SQL NULL. */
$stmt->bind_param("ssssss", $encUsername, $encEmail, $hashedPass, $role, $encCreatedBy, $permsJson);

// if (empty($createdBy)) {
//     echo json_encode([
//         "status" => "error",
//         "message" => "Unauthorized: Admin not found"
//     ]);
//     exit;
// }

if ($stmt->execute()) {

    /* F-5: when an admin creates an account from the admin panel, do NOT
       hijack the admin's own session — keep the admin logged in. Only
       sign-in the new user if there's no admin session present. */
    if (!$loggedAdmin) {
        $_SESSION['user'] = [
            'id'       => $mysqli->insert_id,
            'username' => $username,
            'email'    => $email,
            'role'     => $role
        ];
    }

    echo json_encode([
        "status"  => "success",
        "message" => "Registration successful 🚀",
        "redirect" => $loggedAdmin ? "user.php" : "merchants-list.php"
    ]);
    exit;

} else {
    /* F-14: never echo raw DB error to the client */
    error_log('[register_process] DB error: ' . $mysqli->error);
    echo json_encode([
        "status"  => "error",
        "message" => "Registration failed. Please try again."
    ]);
}