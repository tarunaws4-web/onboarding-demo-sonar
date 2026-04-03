<?php 

session_start();


include __DIR__ . '/auth/kms/kms_config.php';

// error_reporting(E_ALL);
// ini_set('display_errors', 1);

if (isset($_SESSION['merchant_info']) && !empty($_SESSION['merchant_info']['email'])) {

    // ✅ MERCHANT LOGIN
    header("Location: merchants/dashboard.php");
    exit;
}
elseif(!isset($_SESSION['user'])){
    header("Location: merchants/dashboard.php");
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