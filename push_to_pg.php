<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
session_start();
require_once 'db.php';
include 'auth/kms/kms_config.php';
include 'auth/kms/kms_helper.php';

/* =========================
   🚀 AJAX HANDLER
========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax'])) {

    header('Content-Type: application/json');

    $name     = trim($_POST['name'] ?? '');
    $email    = strtolower(trim($_POST['email'] ?? ''));
    $phone    = trim($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!$name || !$email || !$phone || !$password) {
        echo json_encode(['status' => 'error', 'message' => 'All fields are required']);
        exit;
    }

    /* split fullname */
    $parts      = preg_split('/\s+/', $name, 2);
    $first_name = $parts[0] ?? '';
    $last_name  = $parts[1] ?? '';

    /* 🔐 encrypt everything */
    $payload = [
        "email"      => encryptData($email),
        "first_name" => encryptData($first_name),
        "last_name"  => encryptData($last_name),
        "contact_no" => encryptData($phone),
        "password"   => encryptData($password),
        "user_type"  => "merchant"
    ];

    $authToken = "eyJhbGciOiJSUzI1NiIsInR5cCI6IkpXVCJ9.eyJ0b2tlbl90eXBlIjoiYWNjZXNzIiwiZXhwIjoxNzc4NDMxNjkyLCJpYXQiOjE3Nzg0MzA3OTIsImp0aSI6ImU2ZjE4NTMzNjM4NDQyNTJiZmNhZTFmNTVmNWVkMTM0IiwicmVmcmVzaF9qdGkiOiI3NmZkMWRlNTQwNzc0ZWRlOTJmYzY4ZGE0YWIwOWY0NiIsInVzZXJfaWQiOiJjNTQ2ZTc2NS00MGViLTQ3MjUtODBiMC03N2E1ZTI3MjZkNjkiLCJzdWIiOiJjNTQ2ZTc2NS00MGViLTQ3MjUtODBiMC03N2E1ZTI3MjZkNjkiLCJyb2xlIjoiYWRtaW4iLCJwZXJtaXNzaW9ucyI6WyJhdXRoOmFkbWluOmNyZWF0ZTphZG1pbiIsInBheWluOmNyZWF0ZTphY3F1aXJlcjphZG1pbiIsInBheWluOmNyZWF0ZTphY3F1aXJlcjpzdXBlciIsInBheWluOmNyZWF0ZTpjaGFyZ2VzOmFkbWluIiwicGF5aW46Y3JlYXRlOmN1cnJlbmN5OnN1cGVyIiwicGF5aW46Y3JlYXRlOm1lcmNoYW50OmFkbWluIiwicGF5aW46Y3JlYXRlOnRyYW5zYWN0aW9uOmFkbWluIiwicGF5aW46Y3JlYXRlOndhbGxldDphZG1pbiIsInBheWluOm1hbmFnZTpyb3V0aW5nOmFkbWluIiwicGF5aW46dG9wdXA6d2FsbGV0OmFkbWluIiwicGF5aW46dXBkYXRlOmFjcXVpcmVyOmFkbWluIiwicGF5aW46dXBkYXRlOmNoYXJnZXM6YWRtaW4iLCJwYXlpbjp1cGRhdGU6Y3VycmVuY3k6YWRtaW4iLCJwYXlpbjp1cGRhdGU6bWVyY2hhbnQ6YWRtaW4iLCJwYXlpbjp1cGRhdGU6dHJhbnNhY3Rpb246YWRtaW4iLCJwYXlpbjp2aWV3OmFjY291bnRzOmFkbWluIiwicGF5aW46dmlldzphY3F1aXJlcjphZG1pbiIsInBheWluOnZpZXc6YmFuazphZG1pbiIsInBheWluOnZpZXc6YmFua19hY2NvdW50OmFkbWluIiwicGF5aW46dmlldzpjaGFyZ2U6YWRtaW4iLCJwYXlpbjp2aWV3OmNoYXJnZXM6YWRtaW4iLCJwYXlpbjp2aWV3OmN1cnJlbmN5OmFkbWluIiwicGF5aW46dmlldzptZXJjaGFudDphZG1pbiIsInBheWluOnZpZXc6b3RoZXI6YWRtaW4iLCJwYXlpbjp2aWV3OnJvdXRpbmc6YWRtaW4iLCJwYXlpbjp2aWV3OnRyYW5zYWN0aW9uOmFkbWluIiwicGF5aW46dmlldzp0cmFuc2FjdGlvbnM6YWRtaW4iLCJwYXlpbjp2aWV3OndhbGxldDphZG1pbiIsInBheW91dDpiYW5rOmFjY291bnQ6YWN0aXZhdGU6YWRtaW4iLCJwYXlvdXQ6YmFuazphY2NvdW50OmNyZWF0ZTphZG1pbiIsInBheW91dDpiYW5rOmFjY291bnQ6ZGVsZXRlOmFkbWluIiwicGF5b3V0OmJhbms6YWNjb3VudDp1cGRhdGU6YWRtaW4iLCJwYXlvdXQ6YmFuazphY2NvdW50OnZpZXc6YWRtaW4iLCJwYXlvdXQ6YmFuazp2aWV3OmFkbWluIiwicGF5b3V0OmJlbmVmaWNpYXJ5OnZpZXc6YWRtaW4iLCJwYXlvdXQ6Y2FsbGJhY2s6ZXhwb3J0OmFkbWluIiwicGF5b3V0OmNhbGxiYWNrOnZpZXc6YWRtaW4iLCJwYXlvdXQ6Y2hhcmdlOnVwZGF0ZTphZG1pbiIsInBheW91dDpjaGFyZ2U6dmlldzphZG1pbiIsInBheW91dDpjdXJyZW5jeTp1cGRhdGU6YWRtaW4iLCJwYXlvdXQ6Y3VycmVuY3k6dmlldzphZG1pbiIsInBheW91dDptZXJjaGFudDpjcmVhdGU6YWRtaW4iLCJwYXlvdXQ6bWVyY2hhbnQ6c3RhdHM6YWRtaW4iLCJwYXlvdXQ6bWVyY2hhbnQ6dXBkYXRlOmFkbWluIiwicGF5b3V0Om1lcmNoYW50OnZpZXc6YWRtaW4iLCJwYXlvdXQ6cmVjb25jaWxpYXRpb246dmlldzphZG1pbiIsInBheW91dDpyb3V0aW5nOmRlbGV0ZTphZG1pbiIsInBheW91dDpyb3V0aW5nOm1hbmFnZTphZG1pbiIsInBheW91dDpyb3V0aW5nOnZpZXc6YWRtaW4iLCJwYXlvdXQ6dHJhbnNhY3Rpb246ZXhwb3J0OmFkbWluIiwicGF5b3V0OnRyYW5zYWN0aW9uOnN0YXRzOmFkbWluIiwicGF5b3V0OnRyYW5zYWN0aW9uOnZpZXc6YWRtaW4iLCJwYXlvdXQ6d2FsbGV0OnRvcHVwOmFkbWluIiwicGF5b3V0OndhbGxldDp2aWV3OmFkbWluIl0sImVtcElkIjoiTUE5NTU0In0.LlJWaKQFHQIgVwqcrhUJnVrkzzBlrBOvKsL-XHt3E6_0zyuGBJaFaFEh0dPTCI-4R7Po6JlaGoWlEvNYUsSqgaWggRRbFxBT7J8XgtNAPUciXduiLURkEsTxOb2btcuAwfAT4hj06PEGQA0bfvJTbWz8STUbaVS4YPxqKR83VGJn3uQWYpGFDAgNJvDgi-ldyGnnBCR_BOZzuvz0W9iNR1bkWPt8hYOyhKCZiFV8N5iIMNAtI3ePuBHwgYLsRHUbSUquVs89ehwCnt8LGqYfFfhUTGlaCZYLoyzPJ4K1XwMvvQ_1fI7ea-EHYQB-7j9uA68SWSpN0V-C_O3jbcj7dg";

    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL            => 'https://uatauth.imoneypg.com/perm/user/add/',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($payload),
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . $authToken,
            'Content-Type: application/json',
            'Accept: application/json'
        ],
        CURLOPT_TIMEOUT => 20
    ]);

    $raw      = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr  = curl_error($ch);
    curl_close($ch);

    echo json_encode([
        'status'    => ($httpCode >= 200 && $httpCode < 300) ? 'success' : 'error',
        'http_code' => $httpCode,
        'curl_err'  => $curlErr,
        'payload'   => $payload,
        'body'      => json_decode($raw, true) ?: $raw
    ]);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Auth API — Encrypted Push</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
<style>
* { margin:0; padding:0; box-sizing:border-box; font-family:'Inter',sans-serif; }
body {
    min-height:100vh;
    background: linear-gradient(135deg, #eef2ff 0%, #e6e9f5 100%);
    padding:30px;
    color:#0e1726;
}
.wrap { max-width:900px; margin:0 auto; }

.card {
    background:#fff;
    border-radius:22px;
    padding:30px 34px;
    box-shadow:0 20px 60px rgba(15,23,42,.08);
    margin-bottom:20px;
}
.card.hidden { display:none; }

h1 { font-size:24px; font-weight:800; margin-bottom:6px; }
.sub { color:#64748b; font-size:14px; margin-bottom:24px; line-height:1.5; }
code { background:#f1f5f9; padding:2px 6px; border-radius:4px; font-size:12px; }

.form-row { display:grid; grid-template-columns:1fr 1fr; gap:14px; margin-bottom:14px; }

.field label {
    display:block; font-size:11px; font-weight:700;
    color:#94a3b8; text-transform:uppercase; letter-spacing:1px;
    margin-bottom:6px;
}
.field input {
    width:100%; padding:12px 14px;
    border:1px solid #e2e8f0; border-radius:10px;
    font-size:14px; background:#f8fafc; transition:.2s;
}
.field input:focus {
    outline:none; border-color:#3b82f6;
    background:#fff; box-shadow:0 0 0 3px rgba(59,130,246,.12);
}

.submit {
    width:100%; padding:14px 24px;
    border:none; border-radius:12px;
    background:linear-gradient(135deg, #3b82f6, #1d4ed8);
    color:#fff; font-size:15px; font-weight:600;
    cursor:pointer; transition:.25s; margin-top:8px;
    box-shadow:0 12px 28px rgba(59,130,246,.35);
}
.submit:hover:not(:disabled) { transform:translateY(-1px); box-shadow:0 16px 36px rgba(59,130,246,.45); }
.submit:disabled { background:#cbd5e1; box-shadow:none; cursor:not-allowed; }

.spinner {
    display:inline-block; width:14px; height:14px;
    border:2px solid rgba(255,255,255,.4); border-top-color:#fff;
    border-radius:50%; animation:spin 0.7s linear infinite;
    vertical-align:middle; margin-right:8px;
}
@keyframes spin { to { transform:rotate(360deg); } }

.section-title {
    display:flex; align-items:center; gap:8px;
    font-size:11px; font-weight:700; color:#64748b;
    text-transform:uppercase; letter-spacing:1px;
    margin-bottom:10px;
}

.code-block {
    background:#0f172a; color:#e2e8f0;
    padding:16px 18px; border-radius:12px;
    font-family:'JetBrains Mono',monospace;
    font-size:12px; line-height:1.6;
    white-space:pre-wrap; word-break:break-all;
    max-height:420px; overflow-y:auto;
}
.code-block.success { border-left:4px solid #10b981; }
.code-block.error   { border-left:4px solid #ef4444; }

.badge {
    display:inline-block; padding:4px 12px;
    border-radius:100px; font-size:11px; font-weight:700;
}
.badge.ok   { background:#dcfce7; color:#15803d; }
.badge.fail { background:#fee2e2; color:#b91c1c; }

.err-box {
    background:#fef2f2; border-left:4px solid #ef4444;
    color:#b91c1c; padding:12px 14px;
    border-radius:8px; font-size:13px; margin-bottom:14px;
}
</style>
</head>
<body>

<div class="wrap">

    <!-- ============ FORM ============ -->
    <div class="card">
        <h1>🔐 Auth API — Encrypted Push</h1>
        <div class="sub">
enter details        </div>

        <div id="errBox" class="err-box" style="display:none"></div>

        <form id="authForm" autocomplete="off">

            <div class="form-row">
                <div class="field">
                    <label>Full Name</label>
                    <input type="text" name="name" placeholder="Ansh Kumar" value="suraj pandey" required>
                </div>
                <div class="field">
                    <label>Email</label>
                    <input type="email" name="email" placeholder="user@example.com" value="surajp4028@gmail.com" required>
                </div>
            </div>

            <div class="form-row">
                <div class="field">
                    <label>Phone</label>
                    <input type="text" name="phone" placeholder="9891245342" value="7982624533" required>
                </div>
                <div class="field">
                    <label>Password</label>
                    <input type="password" name="password" placeholder="" required>
                </div>
            </div>

            <button type="submit" class="submit" id="submitBtn">🚀 Encrypt & Push</button>
        </form>
    </div>

    <!-- ============ ENCRYPTED PAYLOAD ============ -->
    <div class="card hidden" id="payloadCard">
        <div class="section-title">📦 Encrypted Payload Sent</div>
        <div class="code-block" id="payloadBlock"></div>
    </div>

    <!-- ============ RESPONSE ============ -->
    <div class="card hidden" id="responseCard">
        <div class="section-title">
            📥 Server Response
            <span class="badge" id="responseBadge"></span>
        </div>
        <div id="curlErrBox" class="err-box" style="display:none"></div>
        <div class="code-block" id="responseBlock"></div>
    </div>

</div>

<script>
document.getElementById('authForm').addEventListener('submit', async (e) => {
    e.preventDefault();

    const form    = e.target;
    const btn     = document.getElementById('submitBtn');
    const errBox  = document.getElementById('errBox');

    /* reset */
    errBox.style.display = 'none';
    document.getElementById('payloadCard').classList.add('hidden');
    document.getElementById('responseCard').classList.add('hidden');
    document.getElementById('curlErrBox').style.display = 'none';

    /* loading state */
    btn.disabled  = true;
    btn.innerHTML = '<span class="spinner"></span>Sending...';

    try {
        const fd = new FormData(form);
        fd.append('ajax', '1');

        const res  = await fetch(location.pathname, { method: 'POST', body: fd });
        const json = await res.json();

        if (json.status === 'error' && json.message && !json.payload) {
            errBox.style.display = 'block';
            errBox.innerText = '⚠️ ' + json.message;
            return;
        }

        /* show payload */
        document.getElementById('payloadCard').classList.remove('hidden');
        document.getElementById('payloadBlock').innerText = JSON.stringify(json.payload, null, 2);

        /* show response */
        document.getElementById('responseCard').classList.remove('hidden');

        const badge = document.getElementById('responseBadge');
        const ok = json.http_code >= 200 && json.http_code < 300;
        badge.className = 'badge ' + (ok ? 'ok' : 'fail');
        badge.innerText = json.http_code + ' ' + (ok ? 'OK' : 'FAIL');

        if (json.curl_err) {
            const cb = document.getElementById('curlErrBox');
            cb.style.display = 'block';
            cb.innerText = 'cURL Error: ' + json.curl_err;
        }

        const block = document.getElementById('responseBlock');
        block.className = 'code-block ' + (ok ? 'success' : 'error');
        block.innerText = typeof json.body === 'object'
            ? JSON.stringify(json.body, null, 2)
            : json.body;

    } catch (err) {
        errBox.style.display = 'block';
        errBox.innerText = '⚠️ Network error: ' + err.message;
    } finally {
        btn.disabled  = false;
        btn.innerHTML = '🚀 Encrypt & Push';
    }
});
</script>

</body>
</html>