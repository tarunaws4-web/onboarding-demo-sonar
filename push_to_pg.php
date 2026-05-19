<?php

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();

require_once 'db.php';
require __DIR__ . '/vendor/autoload.php';

use Dotenv\Dotenv;

/* =========================
   LOAD ENV
========================= */

$dotenv = Dotenv::createImmutable(__DIR__);
$dotenv->load();

/* =========================
   AES-256-GCM ENCRYPTION
========================= */

function encryptPayload($payload, $secretKey)
{
    // Python:
    // key = hashlib.sha256(secret.encode()).digest()

    $key = hash('sha256', $secretKey, true);

    // Python:
    // nonce = os.urandom(12)

    $nonce = random_bytes(12);

    // Convert payload to JSON
    $plainText = json_encode($payload);

    // AESGCM Encryption
    $tag = '';

    $cipherText = openssl_encrypt(
        $plainText,
        'aes-256-gcm',
        $key,
        OPENSSL_RAW_DATA,
        $nonce,
        $tag
    );

    // Python format:
    // nonce + encrypted_data + tag

    $blob = $nonce . $cipherText . $tag;

    // base64 encode final blob
    return base64_encode($blob);
}

/* =========================
   AJAX HANDLER
========================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax'])) {

    header('Content-Type: application/json');

    $name     = trim($_POST['name'] ?? '');
    $email    = strtolower(trim($_POST['email'] ?? ''));
    $phone    = trim($_POST['phone'] ?? '');
    $password = trim($_POST['password'] ?? '');

    if (!$name || !$email || !$phone || !$password) {

        echo json_encode([
            'status'  => 'error',
            'message' => 'All fields are required'
        ]);

        exit;
    }

    /* =========================
       SPLIT FULL NAME
    ========================= */

    $parts = preg_split('/\s+/', $name, 2);

    $first_name = $parts[0] ?? '';
    $last_name  = $parts[1] ?? '';

    /* =========================
       ORIGINAL PAYLOAD
    ========================= */

    $payload = [

        "email"       => $email,
        "first_name"  => $first_name,
        "last_name"   => $last_name,
        "contact_no"  => $phone,
        "password"    => $password,
        "user_type"   => "merchant"

    ];

    /* =========================
       ENCRYPT DATA
    ========================= */

    $secretKey = $_ENV['SECRET_KEY'];

    $encryptedData = encryptPayload($payload, $secretKey);

    /* =========================
       FINAL API BODY
    ========================= */

    $apiBody = [
        "encrypted_data" => $encryptedData
    ];

    /* =========================
       AUTH TOKEN
    ========================= */

    $authToken = $_ENV['PAYLOAD_TOKEN'] ?? '';

    /* =========================
       CURL API CALL
    ========================= */

    $ch = curl_init();

    curl_setopt_array($ch, [

        CURLOPT_URL => 'http://127.0.0.1:8000/perm/user/add/',

        CURLOPT_RETURNTRANSFER => true,

        CURLOPT_POST => true,

        CURLOPT_POSTFIELDS => json_encode($apiBody),

        CURLOPT_HTTPHEADER => [

            'Authorization: Bearer ' . $authToken,
            'Content-Type: application/json',
            'Accept: application/json'

        ],

        CURLOPT_TIMEOUT => 20

    ]);

    $rawResponse = curl_exec($ch);

    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

    $curlError = curl_error($ch);

    curl_close($ch);

    /* =========================
       RETURN JSON
    ========================= */

    echo json_encode([

        'status' => ($httpCode >= 200 && $httpCode < 300)
            ? 'success'
            : 'error',

        'http_code' => $httpCode,

        'curl_error' => $curlError,

        'original_payload' => $payload,

        'encrypted_data' => $encryptedData,

        'request_body' => $apiBody,

        'response' => json_decode($rawResponse, true) ?: $rawResponse

    ]);

    exit;
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Merchant Auth Encryption</title>

<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">

<style>

*{
    margin:0;
    padding:0;
    box-sizing:border-box;
    font-family:'Inter',sans-serif;
}

body{
    min-height:100vh;
    background:linear-gradient(135deg,#eef2ff 0%,#e6e9f5 100%);
    padding:30px;
    color:#0f172a;
}

.wrap{
    max-width:1000px;
    margin:auto;
}

.card{
    background:#fff;
    border-radius:24px;
    padding:30px;
    box-shadow:0 20px 60px rgba(0,0,0,.08);
    margin-bottom:20px;
}

.hidden{
    display:none;
}

h1{
    font-size:26px;
    font-weight:800;
    margin-bottom:8px;
}

.sub{
    color:#64748b;
    margin-bottom:24px;
    font-size:14px;
}

.form-row{
    display:grid;
    grid-template-columns:1fr 1fr;
    gap:16px;
    margin-bottom:16px;
}

.field label{
    display:block;
    margin-bottom:6px;
    font-size:12px;
    font-weight:700;
    color:#64748b;
    text-transform:uppercase;
}

.field input{
    width:100%;
    padding:14px;
    border:1px solid #dbe2ea;
    border-radius:12px;
    background:#f8fafc;
    font-size:14px;
}

.field input:focus{
    outline:none;
    border-color:#2563eb;
    background:#fff;
}

.submit-btn{
    width:100%;
    border:none;
    padding:15px;
    border-radius:14px;
    background:linear-gradient(135deg,#2563eb,#1d4ed8);
    color:#fff;
    font-size:15px;
    font-weight:700;
    cursor:pointer;
    margin-top:10px;
}

.submit-btn:disabled{
    opacity:.7;
    cursor:not-allowed;
}

.spinner{
    width:14px;
    height:14px;
    border:2px solid rgba(255,255,255,.4);
    border-top-color:#fff;
    border-radius:50%;
    display:inline-block;
    animation:spin .7s linear infinite;
    vertical-align:middle;
    margin-right:8px;
}

@keyframes spin{
    to{
        transform:rotate(360deg);
    }
}

.section-title{
    font-size:12px;
    font-weight:700;
    margin-bottom:12px;
    text-transform:uppercase;
    color:#64748b;
}

.code{
    background:#0f172a;
    color:#e2e8f0;
    padding:18px;
    border-radius:14px;
    font-family:'JetBrains Mono',monospace;
    font-size:12px;
    line-height:1.7;
    white-space:pre-wrap;
    word-break:break-word;
    overflow:auto;
}

.success{
    border-left:4px solid #10b981;
}

.error{
    border-left:4px solid #ef4444;
}

.badge{
    display:inline-block;
    padding:5px 12px;
    border-radius:999px;
    font-size:11px;
    font-weight:700;
}

.badge.success{
    background:#dcfce7;
    color:#166534;
}

.badge.error{
    background:#fee2e2;
    color:#991b1b;
}

.error-box{
    background:#fef2f2;
    color:#b91c1c;
    padding:12px;
    border-left:4px solid #ef4444;
    border-radius:10px;
    margin-bottom:16px;
    display:none;
}

</style>

</head>

<body>

<div class="wrap">

    <!-- FORM -->

    <div class="card">

        <h1>🔐 Merchant Auth Encryption</h1>

        <div class="sub">
            AES-256-GCM encrypted merchant registration request
        </div>

        <div class="error-box" id="errorBox"></div>

        <form id="merchantForm">

            <div class="form-row">

                <div class="field">
                    <label>Full Name</label>
                    <input type="text" name="name" value="Suraj Pandey" required>
                </div>

                <div class="field">
                    <label>Email</label>
                    <input type="email" name="email" value="surajp4028@gmail.com" required>
                </div>

            </div>

            <div class="form-row">

                <div class="field">
                    <label>Phone</label>
                    <input type="text" name="phone" value="7982624533" required>
                </div>

                <div class="field">
                    <label>Password</label>
                    <input type="password" name="password" value="Passwordlelo@123" required>
                </div>

            </div>

            <button type="submit" class="submit-btn" id="submitBtn">
                🚀 Encrypt & Push
            </button>

        </form>

    </div>

    <!-- ENCRYPTED -->

    <div class="card hidden" id="encryptedCard">

        <div class="section-title">
            🔐 Encrypted Data
        </div>

        <div class="code" id="encryptedBlock"></div>

    </div>

    <!-- RESPONSE -->

    <div class="card hidden" id="responseCard">

        <div class="section-title">
            📥 API Response
            <span class="badge" id="statusBadge"></span>
        </div>

        <div class="code" id="responseBlock"></div>

    </div>

</div>

<script>

document.getElementById('merchantForm').addEventListener('submit', async function(e){

    e.preventDefault();

    const form = e.target;

    const btn = document.getElementById('submitBtn');

    const errorBox = document.getElementById('errorBox');

    errorBox.style.display = 'none';

    btn.disabled = true;

    btn.innerHTML = '<span class="spinner"></span>Encrypting...';

    try{

        const fd = new FormData(form);

        fd.append('ajax', '1');

        const response = await fetch(location.pathname, {
            method:'POST',
            body:fd
        });

        const json = await response.json();

        /* encrypted block */

        document.getElementById('encryptedCard').classList.remove('hidden');

        document.getElementById('encryptedBlock').innerText =
            json.encrypted_data;

        /* response */

        document.getElementById('responseCard').classList.remove('hidden');

        const ok = json.http_code >= 200 && json.http_code < 300;

        const badge = document.getElementById('statusBadge');

        badge.className = 'badge ' + (ok ? 'success' : 'error');

        badge.innerText = json.http_code + (ok ? ' OK' : ' FAIL');

        const block = document.getElementById('responseBlock');

        block.className = 'code ' + (ok ? 'success' : 'error');

        block.innerText = JSON.stringify(json, null, 2);

    }
    catch(err){

        errorBox.style.display = 'block';

        errorBox.innerText = err.message;

    }
    finally{

        btn.disabled = false;

        btn.innerHTML = '🚀 Encrypt & Push';

    }

});

</script>

</body>
</html>