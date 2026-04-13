<?php

header('Content-Type: application/json');

if (empty($_POST['url'])) {
    echo json_encode(["status" => "error"]);
    exit;
}

$url = trim($_POST['url']);

if (!filter_var($url, FILTER_VALIDATE_URL)) {
    echo json_encode([
        "status" => "error",
        "message" => "Invalid URL format"
    ]);
    exit;
}

// 🔥 STRICT DNS CHECK
$host = parse_url($url, PHP_URL_HOST);

if (!checkdnsrr($host, "A") && !checkdnsrr($host, "AAAA")) {
    echo json_encode([
        "status" => "error"
        // "message" => "Invalid domain"
    ]);
    exit;
}

// 🔥 CURL
$ch = curl_init($url);

curl_setopt_array($ch, [
    CURLOPT_NOBODY => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 5,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_FAILONERROR => true
]);

curl_exec($ch);

if (curl_errno($ch)) {
    echo json_encode([
        "status" => "error"
        // "message" => "Unreachable URL"
    ]);
    curl_close($ch);
    exit;
}

$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

curl_close($ch);

// 🔥 ONLY 2XX
if ($httpCode >= 200 && $httpCode < 300) {
    echo json_encode(["status" => "success"]);
} else {
    echo json_encode([
        "status" => "error"
        // "message" => "Invalid response ($httpCode)"
    ]);
}