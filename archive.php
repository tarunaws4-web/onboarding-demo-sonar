<?php
include 'db.php';
session_start();

/* F-30: harden archive.php — prepared statements, login + perm-gated, no PII leak */
if (!isset($_SESSION['user'])) {
    header("Location: index.php");
    exit;
}
require_once __DIR__ . '/lib/permissions_helper.php';
perm_ensure_schema();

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

/* 🔐 Direction-aware permission gate:
     - moving INTO trash (y)      → act_delete_merchant
     - restoring FROM trash (n)   → act_restore_trash */
$needPerm = ($newValue === 'y') ? 'act_delete_merchant' : 'act_restore_trash';
require_perm($needPerm, 'merchants-list.php');

/* Track who archived the application + when */
require_once __DIR__ . '/lib/secondary_bank_helper.php';
sb_ensure_columns($mysqli);
$archActor = strtolower(trim((string)($_SESSION['user']['email'] ?? 'unknown')));
try {
    if ($newValue === 'y') {
        $ud = $mysqli->prepare("UPDATE business_applications SET deleted_by = ?, deleted_at = NOW() WHERE id = ? LIMIT 1");
    } else {
        /* on restore: clear stamps */
        $ud = $mysqli->prepare("UPDATE business_applications SET deleted_by = NULL, deleted_at = NULL WHERE id = ? LIMIT 1");
    }
    if ($ud) {
        if ($newValue === 'y') $ud->bind_param("ss", $archActor, $id);
        else                   $ud->bind_param("s",  $id);
        $ud->execute();
        $ud->close();
    }
} catch (\Throwable $e) { error_log('[archive deleted_by] ' . $e->getMessage()); }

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
