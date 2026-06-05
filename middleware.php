<?php 

session_start();


include __DIR__ . '/auth/kms/kms_config.php';

// error_reporting(E_ALL);
// ini_set('display_errors', 1);

/* F-6: explicit role gating — always exit after redirect */
if (!empty($_SESSION['user']) && !empty($_SESSION['user']['role'])) {
    /* admin or staff session → let the page render */

    /* 🔑 FORCE-RESET SAFETY NET: agar kisi bhi tarah session ban gaya ho
       par must_change_password = 1 hai → session destroy + login pe wapas.
       (Normally login_process session banata hi nahi is case me.) */
    $__fpUid = (int)($_SESSION['user']['id'] ?? 0);
    if ($__fpUid > 0 && isset($mysqli)) {
        $__fpSt = @$mysqli->prepare("SELECT must_change_password FROM users WHERE id = ? LIMIT 1");
        if ($__fpSt) {
            $__fpSt->bind_param("i", $__fpUid);
            $__fpSt->execute();
            $__fpSt->bind_result($__fpFlag);
            $__fpHit = $__fpSt->fetch();
            $__fpSt->close();
            if ($__fpHit && (int)$__fpFlag === 1) {
                session_unset();
                session_destroy();
                header("Location: admin_login.php?pwreset=1");
                exit;
            }
        }
    }
} elseif (!empty($_SESSION['merchant_info']) && !empty($_SESSION['merchant_info']['email'])) {
    /* merchant session → goes to merchant dashboard */
    header("Location: merchants/dashboard.php");
    exit;
} else {
    /* no session at all → admin login */
    header("Location: admin_login.php");
    exit;
}

// echo "<pre>";
// print_r($_SESSION['user']);
// exit;

/* 🔐 AUTO SAFE DECRYPT */
function safe($val)
{
    if (is_null($val)) return '';

    if (!is_string($val)) return $val;

    global $kmsClient;

    $decoded = json_decode(base64_decode($val), true);

    // 🔥 NOT ENCRYPTED → return as it is
    if (!is_array($decoded) || !isset($decoded['key'])) {
        return $val;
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

function autoDecryptRow($row)
{
    if (!is_array($row)) return $row;

    foreach ($row as $key => $val) {
        $row[$key] = safe($val);
    }

    return $row;
}


/* 🔥 AUTO DECRYPT SESSION */
if (isset($_SESSION['user'])) {
    foreach ($_SESSION['user'] as $k => $v) {
        $_SESSION['user'][$k] = safe($v);
    }
}

?>