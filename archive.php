<?php
include 'db.php';
session_start();

/* F-30: harden archive.php — prepared statements, admin-only, no PII leak */
if (!isset($_SESSION['user']) || ($_SESSION['user']['role'] ?? '') !== 'admin') {
    header("Location: index.php");
    exit;
}

$id = trim($_GET['id'] ?? '');
if ($id === '') {
    header("Location: merchants-list.php");
    exit;
}

/* Step 1: Get current value via prepared statement */
$stmt = $mysqli->prepare("SELECT merchant_trash FROM business_applications WHERE id = ? LIMIT 1");
$stmt->bind_param("s", $id);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$row) {
    /* Don't echo internal state; just redirect */
    header("Location: merchants-list.php?notfound=1");
    exit;
}

$current  = $row['merchant_trash'];
$newValue = ($current === 'y') ? 'n' : 'y';

/* Step 2: Update via prepared statement */
$upd = $mysqli->prepare("UPDATE business_applications SET merchant_trash = ? WHERE id = ? LIMIT 1");
$upd->bind_param("ss", $newValue, $id);
if ($upd->execute()) {
    $upd->close();
    header("Location: merchants-list.php");
    exit;
}
$upd->close();

/* F-14: never echo the DB error */
error_log('[archive] update failed for id=' . $id . ' err=' . $mysqli->error);
header("Location: merchants-list.php?err=1");
exit;
