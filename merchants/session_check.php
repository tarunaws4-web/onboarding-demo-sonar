<?php
session_start();
include '../db.php';

/* =========================
   ✅ ADMIN ALLOW
========================= */
if (isset($_SESSION['user']) && !empty($_SESSION['user']['email'])) {
     header("Location: ../merchants-list.php");
    exit;

}

/* =========================
   ✅ MERCHANT CHECK
========================= */
if (isset($_SESSION['merchant_info']) && isset($_SESSION['session_token'])) {

    $merchant_id = $_SESSION['merchant_info']['merchant_id'];
    $token = $_SESSION['session_token'];

    $stmt = $mysqli->prepare("
        SELECT * FROM user_sessions 
        WHERE merchant_id=? AND session_token=? AND status='active'
    ");
    $stmt->bind_param("ss", $merchant_id, $token);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row) {
        session_destroy();
        header("Location: merchant_login.php");
        exit;
    }

    /* ⏱ 15 min timeout */
    if (strtotime($row['last_activity']) < time() - 900) {

        $stmt = $mysqli->prepare("
            UPDATE user_sessions SET status='logged_out' 
            WHERE session_token=?
        ");
        $stmt->bind_param("s", $token);
        $stmt->execute();
        $stmt->close();

        session_destroy();
        header("Location: merchant_login.php?timeout=1");
        exit;
    }

    /* 🔄 activity update */
    $stmt = $mysqli->prepare("
        UPDATE user_sessions SET last_activity=NOW() 
        WHERE session_token=?
    ");
    $stmt->bind_param("s", $token);
    $stmt->execute();
    $stmt->close();

    return;
}

/* =========================
   ❌ NO SESSION
========================= */
header("Location: merchant_login.php");
exit;