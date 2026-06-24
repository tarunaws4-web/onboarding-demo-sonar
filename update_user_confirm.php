<?php
session_start();

// error_reporting(E_ALL);
// ini_set('display_errors', 1);

require_once 'db.php';
require_once __DIR__ . '/lib/permissions_helper.php';
perm_ensure_schema();
include 'auth/kms/kms_config.php';
include 'auth/kms/kms_helper.php';

/* =========================
   🔐 SESSION + PERMISSION CHECK
========================= */
if (!isset($_SESSION['user']) || !is_array($_SESSION['user'])) {
    die("❌ Unauthorized");
}

require_perm('act_manage_users', 'user.php');

/* =========================
   📥 INPUT
========================= */
$id          = intval($_POST['id'] ?? 0);
$username    = trim($_POST['username'] ?? '');
$email       = trim($_POST['email'] ?? '');
$role        = trim($_POST['role'] ?? '');
$newPassword = trim($_POST['password'] ?? '');   // optional — blank means no change

if (!$id || !$username || !$email || !$role) {
    die("❌ Missing data");
}

/* Permissions only stored when role=user. Admin keeps NULL (full bypass). */
$permsJson = null;
if ($role === 'user') {
    $cleanPerms = perm_sanitize_input($_POST['permissions'] ?? []);
    $permsJson  = perm_encode($cleanPerms);
}

/* free-text admin note (what this user does / why) — plaintext, additive column */
$userDesc = trim((string)($_POST['user_desc'] ?? ''));
if (strlen($userDesc) > 1000) $userDesc = substr($userDesc, 0, 1000);
try { @mysqli_query($mysqli, "ALTER TABLE users ADD COLUMN user_desc TEXT NULL"); } catch (\Throwable $e) {}

/* =========================
   🔐 ENCRYPT
========================= */
$encUsername  = encryptData($username);
$encEmail     = encryptData($email);
$encCreatedBy = encryptData($_SESSION['user']['email']);

/* =========================
   💾 UPDATE — password optional
========================= */
if ($newPassword !== '') {

    if (strlen($newPassword) < 8) {
        die("❌ Password must be at least 8 characters");
    }

    $hashedPwd = password_hash($newPassword, PASSWORD_DEFAULT);

    $stmt = $mysqli->prepare("
        UPDATE users
        SET username = ?, email = ?, role = ?, password = ?, created_by = ?, permissions = ?, user_desc = ?
        WHERE id = ?
    ");
    $stmt->bind_param("sssssssi", $encUsername, $encEmail, $role, $hashedPwd, $encCreatedBy, $permsJson, $userDesc, $id);

} else {

    $stmt = $mysqli->prepare("
        UPDATE users
        SET username = ?, email = ?, role = ?, created_by = ?, permissions = ?, user_desc = ?
        WHERE id = ?
    ");
    $stmt->bind_param("ssssssi", $encUsername, $encEmail, $role, $encCreatedBy, $permsJson, $userDesc, $id);
}

/* =========================
   🚀 EXECUTE
========================= */
if ($stmt->execute()) {

    // agar same user update hua → session bhi update (role + perms)
    if ($_SESSION['user']['id'] == $id) {
        $_SESSION['user']['username']    = $username;
        $_SESSION['user']['email']       = $email;
        $_SESSION['user']['role']        = $role;
        $_SESSION['user']['permissions'] = ($role === 'user') ? perm_decode($permsJson ?? '') : ['*'];
    }

    header("Location: user.php?updated=1");
    exit;

} else {
    echo "❌ Update failed: " . $stmt->error;
}

$stmt->close();
$mysqli->close();
?>