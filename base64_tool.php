<?php
/* ============================================================
   🔐 Base64 Auth Encoder — DigiShield / Digio
   URL: http://localhost/uat-onboarding/base64_tool.php
============================================================ */

$encoded = '';
$decoded = '';
$mode    = $_POST['mode'] ?? 'encode';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if ($mode === 'encode') {
        $clientId     = trim($_POST['client_id']     ?? '');
        $clientSecret = trim($_POST['client_secret'] ?? '');
        if ($clientId !== '' && $clientSecret !== '') {
            $encoded = base64_encode($clientId . ':' . $clientSecret);
        }
    } else {
        $blob = trim($_POST['blob'] ?? '');
        if ($blob !== '') {
            $decoded = base64_decode($blob);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Base64 Auth Tool</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=JetBrains+Mono:wght@500&display=swap" rel="stylesheet">
<style>
* { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Inter', sans-serif; }

body {
    min-height: 100vh;
    background: linear-gradient(135deg, #eef2ff, #e6e9f5);
    padding: 40px 20px;
    color: #0f172a;
}
.wrap { max-width: 680px; margin: 0 auto; }

.card {
    background: #fff;
    border-radius: 22px;
    padding: 30px;
    box-shadow: 0 20px 50px rgba(0,0,0,0.08);
    margin-bottom: 20px;
}

h1 {
    font-size: 24px;
    font-weight: 800;
    margin-bottom: 6px;
    letter-spacing: -0.3px;
}
.sub {
    color: #64748b;
    font-size: 13px;
    margin-bottom: 22px;
}

.tabs {
    display: flex;
    gap: 6px;
    margin-bottom: 22px;
    background: #f1f5f9;
    padding: 4px;
    border-radius: 12px;
}
.tab {
    flex: 1;
    padding: 9px 14px;
    border-radius: 9px;
    background: transparent;
    border: none;
    color: #64748b;
    font-weight: 600;
    font-size: 13px;
    cursor: pointer;
    transition: 0.2s;
}
.tab.active { background: #fff; color: #0f172a; box-shadow: 0 2px 8px rgba(0,0,0,0.05); }

.field { margin-bottom: 16px; }
label {
    display: block;
    font-size: 12px;
    font-weight: 700;
    color: #475569;
    text-transform: uppercase;
    letter-spacing: 0.4px;
    margin-bottom: 6px;
}
input, textarea {
    width: 100%;
    padding: 12px 14px;
    border: 1px solid #dbe2ea;
    border-radius: 10px;
    background: #f8fafc;
    font-size: 14px;
    font-family: 'JetBrains Mono', monospace;
}
input:focus, textarea:focus {
    outline: none;
    border-color: #2563eb;
    background: #fff;
    box-shadow: 0 0 0 3px rgba(37,99,235,0.10);
}
textarea { min-height: 80px; resize: vertical; }

.btn {
    width: 100%;
    padding: 13px;
    border: none;
    border-radius: 12px;
    background: linear-gradient(135deg, #2563eb, #1d4ed8);
    color: #fff;
    font-size: 14px;
    font-weight: 700;
    cursor: pointer;
    margin-top: 6px;
    box-shadow: 0 6px 16px rgba(37,99,235,0.25);
    transition: 0.2s;
}
.btn:hover { transform: translateY(-1px); box-shadow: 0 10px 22px rgba(37,99,235,0.35); }

.result {
    background: #0f172a;
    color: #e2e8f0;
    padding: 18px 50px 18px 18px;
    border-radius: 12px;
    font-family: 'JetBrains Mono', monospace;
    font-size: 13px;
    word-break: break-all;
    line-height: 1.6;
    position: relative;
    margin-top: 8px;
}
.copy-btn {
    position: absolute;
    top: 10px;
    right: 10px;
    background: rgba(255,255,255,0.10);
    border: none;
    color: #fff;
    padding: 6px 12px;
    border-radius: 8px;
    font-size: 11px;
    font-weight: 700;
    cursor: pointer;
    transition: 0.2s;
}
.copy-btn:hover { background: rgba(255,255,255,0.2); }
.copy-btn.copied { background: #16a34a; }

.section-label {
    font-size: 11px;
    font-weight: 700;
    color: #16a34a;
    text-transform: uppercase;
    letter-spacing: 0.6px;
    margin-bottom: 6px;
    margin-top: 18px;
}
.warn {
    margin-top: 18px;
    padding: 11px 14px;
    background: #fef3c7;
    border-left: 3px solid #f59e0b;
    border-radius: 0 8px 8px 0;
    font-size: 12px;
    color: #78350f;
}
</style>
</head>
<body>

<div class="wrap">
<div class="card">

    <h1>🔐 Base64 Auth Encoder</h1>
    <div class="sub">DigiShield / Digio HTTP Basic Auth helper — encode & decode <code>clientId:clientSecret</code></div>

    <div class="tabs">
        <button type="button" class="tab <?= $mode === 'encode' ? 'active' : '' ?>" onclick="switchTab('encode')">Encode</button>
        <button type="button" class="tab <?= $mode === 'decode' ? 'active' : '' ?>" onclick="switchTab('decode')">Decode</button>
    </div>

    <!-- ENCODE FORM -->
    <form method="post" id="encodeForm" style="display: <?= $mode === 'encode' ? 'block' : 'none' ?>">
        <input type="hidden" name="mode" value="encode">

        <div class="field">
            <label>Client ID</label>
            <input type="text" name="client_id" placeholder="AIXXXXXXXXX"
                   value="<?= htmlspecialchars($_POST['client_id'] ?? '') ?>" autocomplete="off" required>
        </div>

        <div class="field">
            <label>Client Secret</label>
            <input type="text" name="client_secret" placeholder="dskdsisdjisdjidisjdjis"
                   value="<?= htmlspecialchars($_POST['client_secret'] ?? '') ?>" autocomplete="off" required>
        </div>

        <button type="submit" class="btn">Encode to Base64</button>

        <?php if ($encoded): ?>
            <div class="section-label">✓ Encoded Base64</div>
            <div class="result" id="encResult">
                <?= htmlspecialchars($encoded) ?>
                <button type="button" class="copy-btn" onclick="copyText('<?= htmlspecialchars($encoded) ?>', this)">Copy</button>
            </div>

            <div class="section-label">↳ Authorization Header (ready to paste)</div>
            <?php $hdr = 'Basic ' . $encoded; ?>
            <div class="result">
                <?= htmlspecialchars($hdr) ?>
                <button type="button" class="copy-btn" onclick="copyText('<?= htmlspecialchars($hdr) ?>', this)">Copy</button>
            </div>

            <div class="section-label">↳ For .env file</div>
            <div class="result">
                DIGISHIELD_AUTH=<?= htmlspecialchars($encoded) ?>
                <button type="button" class="copy-btn" onclick="copyText('DIGISHIELD_AUTH=<?= htmlspecialchars($encoded) ?>', this)">Copy</button>
            </div>
        <?php endif; ?>
    </form>

    <!-- DECODE FORM -->
    <form method="post" id="decodeForm" style="display: <?= $mode === 'decode' ? 'block' : 'none' ?>">
        <input type="hidden" name="mode" value="decode">

        <div class="field">
            <label>Base64 String (paste here)</label>
            <textarea name="blob" placeholder="QUlYWFhYWFhYWDpkc2tkc2lzZGppc2RqaWRpc2pkamlz"
                      autocomplete="off"><?= htmlspecialchars($_POST['blob'] ?? '') ?></textarea>
        </div>

        <button type="submit" class="btn">Decode</button>

        <?php if ($decoded !== ''): ?>
            <div class="section-label">✓ Decoded</div>
            <div class="result">
                <?= htmlspecialchars($decoded) ?>
                <button type="button" class="copy-btn" onclick="copyText('<?= htmlspecialchars($decoded) ?>', this)">Copy</button>
            </div>
        <?php endif; ?>
    </form>

    <div class="warn">
        ⚠️ Real production credentials encode karke kahin upload mat karna. Sirf local use.
    </div>
</div>
</div>

<script>
function switchTab(mode) {
    document.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
    event.target.classList.add('active');
    document.getElementById('encodeForm').style.display = mode === 'encode' ? 'block' : 'none';
    document.getElementById('decodeForm').style.display = mode === 'decode' ? 'block' : 'none';
}
function copyText(text, btn) {
    navigator.clipboard.writeText(text).then(() => {
        const original = btn.innerText;
        btn.innerText = '✓ Copied';
        btn.classList.add('copied');
        setTimeout(() => {
            btn.innerText = original;
            btn.classList.remove('copied');
        }, 1500);
    });
}
</script>

</body>
</html>
