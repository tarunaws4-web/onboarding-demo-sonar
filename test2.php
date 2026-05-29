<?php

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();

require_once 'db.php';
require_once 'auth/kms/kms_config.php';
require_once 'auth/kms/kms_helper.php';

echo "<pre>";
echo "SERVER IP = " . $_SERVER['SERVER_ADDR'] . "\n";
echo "OUTBOUND URL = " . $_ENV['IMONEYPG_CALLBACK_URL'] . "\n";
echo "</pre>";

echo "<pre>";



/* =====================================================
   DEBUG MERCHANT
===================================================== */

$merchant_id = "87883";

/* =====================================================
   DECRYPT
===================================================== */

function safe_push_debug($val)
{
    global $kmsClient;

    if (empty($val)) {
        return '';
    }

    $decoded = json_decode(base64_decode($val), true);

    if (!is_array($decoded) || !isset($decoded['key'])) {
        return $val;
    }

    try {

        $result = $kmsClient->decrypt([
            'CiphertextBlob' => base64_decode($decoded['key'])
        ]);

        $plainKey = $result['Plaintext'];

        return openssl_decrypt(
            base64_decode($decoded['ciphertext']),
            'aes-256-gcm',
            $plainKey,
            OPENSSL_RAW_DATA,
            base64_decode($decoded['iv']),
            base64_decode($decoded['tag'])
        );

    } catch(Throwable $e) {

        return "DECRYPT ERROR : ".$e->getMessage();
    }
}

/* =====================================================
   ENCRYPT FULL PAYLOAD
===================================================== */

function encryptFullPayloadPush($payload)
{
    global $kmsClient, $KMS_KEY_ID;

    $jsonPayload = json_encode(
        $payload,
        JSON_UNESCAPED_SLASHES |
        JSON_UNESCAPED_UNICODE
    );

    $result = $kmsClient->generateDataKey([
        'KeyId'   => $KMS_KEY_ID,
        'KeySpec' => 'AES_256'
    ]);

    $plainKey     = $result['Plaintext'];
    $encryptedKey = $result['CiphertextBlob'];

    $iv  = random_bytes(12);
    $tag = '';

    $ciphertext = openssl_encrypt(
        $jsonPayload,
        'aes-256-gcm',
        $plainKey,
        OPENSSL_RAW_DATA,
        $iv,
        $tag
    );

    return base64_encode(json_encode([
        'ciphertext' => base64_encode($ciphertext),
        'iv'         => base64_encode($iv),
        'tag'        => base64_encode($tag),
        'key'        => base64_encode($encryptedKey)
    ]));
}

/* =====================================================
   FETCH MERCHANT
===================================================== */

$stmt = $mysqli->prepare("
SELECT
merchant_id,
username,
email,
phone,
password,
application_id
FROM merchant_info
WHERE merchant_id=?
LIMIT 1
");

$stmt->bind_param("s",$merchant_id);
$stmt->execute();

$row = $stmt->get_result()->fetch_assoc();

echo "\n================ RAW DB =================\n";
print_r($row);

if(!$row){
    die("Merchant not found");
}

/* =====================================================
   DECRYPT VALUES
===================================================== */

$name     = safe_push_debug($row['username']);
$email    = safe_push_debug($row['email']);
$phone    = safe_push_debug($row['phone']);
$password = safe_push_debug($row['password']);

echo "\n================ DECRYPTED =================\n";

print_r([
    'name'=>$name,
    'email'=>$email,
    'phone'=>$phone,
    'password'=>$password
]);

/* =====================================================
   PAYLOAD
===================================================== */

$parts = preg_split('/\s+/', trim($name), 2);

$first_name = $parts[0] ?? '';
$last_name  = $parts[1] ?? '';

if(empty($last_name)){
    $last_name = $first_name;
}

$payload = [

    "email"      => strtolower($email),
    "first_name" => $first_name,
    "last_name"  => $last_name,
    "contact_no" => $phone,
    "password"   => $password,
    "user_type"  => "merchant"
];

echo "\n================ FINAL PAYLOAD =================\n";
print_r($payload);

/* =====================================================
   ENCRYPT AGAIN
===================================================== */

$encryptedPayload = encryptFullPayloadPush($payload);

echo "\n================ ENCRYPTED PAYLOAD =================\n";
echo $encryptedPayload;
echo "\n";

/* =====================================================
   API BODY
===================================================== */

$apiBody = [
    'encrypted_data' => $encryptedPayload
];

echo "\n================ API BODY =================\n";
print_r($apiBody);

/* =====================================================
   ENV
===================================================== */

echo "\n================ ENV =================\n";

echo "URL : ".($_ENV['IMONEYPG_CALLBACK_URL'] ?? 'EMPTY')."\n";
echo "TOKEN : ".($_ENV['PAYLOAD_TOKEN'] ?? 'EMPTY')."\n";

/* =====================================================
   CURL
===================================================== */

$curl = curl_init();

curl_setopt_array($curl,[

    CURLOPT_URL => $_ENV['IMONEYPG_CALLBACK_URL'],

    CURLOPT_RETURNTRANSFER => true,

    CURLOPT_POST => true,

    CURLOPT_POSTFIELDS => json_encode($apiBody),

    CURLOPT_HTTPHEADER => [

        'Content-Type: application/json',
        'Accept: application/json'

        // uncomment if required
        // 'Authorization: Bearer '.$_ENV['PAYLOAD_TOKEN']

    ],

    CURLOPT_HEADER => true,

    CURLOPT_VERBOSE => true,

    CURLOPT_TIMEOUT => 30
]);

$response = curl_exec($curl);

$error = curl_error($curl);

$errno = curl_errno($curl);

$info = curl_getinfo($curl);

$headerSize = $info['header_size'];

$headers = substr($response,0,$headerSize);

$body = substr($response,$headerSize);

curl_close($curl);

/* =====================================================
   RESULT
===================================================== */

echo "\n================ CURL INFO =================\n";
print_r($info);

echo "\n================ CURL ERROR =================\n";
echo $error."\n";

echo "\n================ CURL ERRNO =================\n";
echo $errno."\n";

echo "\n================ RESPONSE HEADERS =================\n";
echo $headers."\n";

echo "\n================ RESPONSE BODY =================\n";
echo $body."\n";

echo "\n================ JSON DECODE =================\n";
print_r(json_decode($body,true));

echo "</pre>";