<?php
session_start();

// error_reporting(E_ALL);
// ini_set('display_errors', 1);

require_once 'db.php';
include 'auth/kms/kms_config.php';
include 'auth/kms/kms_helper.php';

/* =========================
   🔐 SESSION CHECK
========================= */
if (!isset($_SESSION['user']) || !is_array($_SESSION['user'])) {
    die("❌ Unauthorized");
}

if ($_SESSION['user']['role'] !== 'admin') {
    die("❌ Admin only");
}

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
        SET username = ?, email = ?, role = ?, password = ?, created_by = ?
        WHERE id = ?
    ");
    $stmt->bind_param("sssssi", $encUsername, $encEmail, $role, $hashedPwd, $encCreatedBy, $id);

} else {

    $stmt = $mysqli->prepare("
        UPDATE users
        SET username = ?, email = ?, role = ?, created_by = ?
        WHERE id = ?
    ");
    $stmt->bind_param("ssssi", $encUsername, $encEmail, $role, $encCreatedBy, $id);
}

/* =========================
   🚀 EXECUTE
========================= */
if ($stmt->execute()) {

    // agar same user update hua → session bhi update
    if ($_SESSION['user']['id'] == $id) {
        $_SESSION['user']['username'] = $username;
        $_SESSION['user']['email']    = $email;
        $_SESSION['user']['role']     = $role;
    }

    header("Location: user.php?updated=1");
    exit;

} else {
    echo "❌ Update failed: " . $stmt->error;
}

$stmt->close();
$mysqli->close();
?>