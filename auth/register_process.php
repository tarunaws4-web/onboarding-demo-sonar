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
if ($role === 'admin' && !$loggedAdmin) {
    http_response_code(403);
    echo json_encode([
        "status"  => "error",
        "message" => "Forbidden — admin privileges required to create an admin account."
    ]);
    exit;
}

/* =========================
   🔐 PASSWORD POLICY (same as merchant register)
   12+ chars · uppercase · lowercase · number · special ·
   not the email/username · not a common password
========================= */
function rp_password_policy_error(string $pwd, string $email, string $username): string
{
    if (strlen($pwd) < 12)                  return 'Password must be at least 12 characters';
    if (!preg_match('/[A-Z]/', $pwd))       return 'Password must contain an uppercase letter';
    if (!preg_match('/[a-z]/', $pwd))       return 'Password must contain a lowercase letter';
    if (!preg_match('/[0-9]/', $pwd))       return 'Password must contain a number';
    if (!preg_match('/[^A-Za-z0-9]/', $pwd))return 'Password must contain a special character';
    $low = strtolower($pwd);
    $emailLocal = strtolower(explode('@', $email)[0] ?? '');
    if ($emailLocal !== '' && strpos($low, $emailLocal) !== false) return 'Password must not contain your email';
    if ($username !== '' && strpos($low, strtolower($username)) !== false) return 'Password must not contain your name';
    $common = ['password','password123','admin','welcome','qwerty','123456','letmein','iloveyou','abc123','india123'];
    foreach ($common as $c) { if (strpos($low, $c) !== false) return 'Password is too common'; }
    return '';
}
$__pwdErr = rp_password_policy_error($password, $email, $username);
if ($__pwdErr !== '') {
    echo json_encode(["status" => "error", "message" => $__pwdErr]);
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

/* 🔑 FIRST-LOGIN FORCE-RESET: every admin-created account must change
   its password on first login (auto-add column). */
$r = @mysqli_query($mysqli, "SHOW COLUMNS FROM users LIKE 'must_change_password'");
if ($r) {
    if (mysqli_num_rows($r) === 0) {
        @mysqli_query($mysqli, "ALTER TABLE users ADD COLUMN must_change_password TINYINT(1) NOT NULL DEFAULT 0");
    }
    mysqli_free_result($r);
}

/* free-text admin note (what this user does) — plaintext, additive column */
$userDesc = trim((string)($_POST['user_desc'] ?? ''));
if (strlen($userDesc) > 1000) $userDesc = substr($userDesc, 0, 1000);
try { @mysqli_query($mysqli, "ALTER TABLE users ADD COLUMN user_desc TEXT NULL"); } catch (\Throwable $e) {}

$stmt = $mysqli->prepare("
INSERT INTO users (username, email, password, role, created_by, permissions, user_desc, must_change_password)
VALUES (?, ?, ?, ?, ?, ?, ?, 1)
");

/* permissions is bound as string; mysqli accepts PHP null and stores SQL NULL. */
$stmt->bind_param("sssssss", $encUsername, $encEmail, $hashedPass, $role, $encCreatedBy, $permsJson, $userDesc);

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