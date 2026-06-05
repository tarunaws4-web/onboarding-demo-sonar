<?php
/**
 * URL reachability check.
 *
 *  - HEAD first (fast); many servers block HEAD (403/405) or bot traffic,
 *    so on failure we retry with a real-browser GET (tiny range).
 *  - 2xx/3xx           → valid
 *  - 401/403/405/429   → valid (server alive, just blocking bots/HEAD)
 *  - DNS fail / no response / 404 / 5xx → error
 */

header('Content-Type: application/json');

if (empty($_POST['url'])) {
    echo json_encode(["status" => "error", "message" => "URL required"]);
    exit;
}

$url = trim($_POST['url']);

if (!filter_var($url, FILTER_VALIDATE_URL)) {
    echo json_encode(["status" => "error", "message" => "Invalid URL format"]);
    exit;
}

/* ── DNS check ── */
$host = parse_url($url, PHP_URL_HOST);
$hostFqdn = rtrim((string)$host, '.') . '.';   /* trailing dot = no local-suffix lookups (faster, no hang) */

if (!$host || (!@checkdnsrr($hostFqdn, "A") && !@checkdnsrr($hostFqdn, "AAAA") && !@checkdnsrr($hostFqdn, "CNAME"))) {
    echo json_encode(["status" => "error", "message" => "Domain does not exist"]);
    exit;
}

/* ── probe helper ── */
function _probe(string $url, bool $head): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_NOBODY          => $head,
        CURLOPT_RETURNTRANSFER  => true,
        CURLOPT_CONNECTTIMEOUT  => 5,
        CURLOPT_TIMEOUT         => 8,
        CURLOPT_FOLLOWLOCATION  => true,
        CURLOPT_MAXREDIRS       => 5,
        CURLOPT_SSL_VERIFYPEER  => true,
        CURLOPT_USERAGENT       => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36',
        CURLOPT_HTTPHEADER      => [
            'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
            'Accept-Language: en-US,en;q=0.9',
        ],
    ]);
    if (!$head) {
        /* GET but don't download the whole site */
        curl_setopt($ch, CURLOPT_RANGE, '0-2047');
    }
    curl_exec($ch);
    $err  = curl_errno($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$err, $code];
}

/* HEAD first, GET fallback */
[$err, $code] = _probe($url, true);
if ($err !== 0 || $code === 0 || $code === 405 || $code === 403 || $code === 400) {
    [$err, $code] = _probe($url, false);
}

if ($err !== 0 || $code === 0) {
    echo json_encode(["status" => "error", "message" => "Website not reachable"]);
    exit;
}

/* 2xx/3xx OK; 401/403/405/429 = alive but bot-blocked → treat as valid */
$aliveButBlocked = in_array($code, [401, 403, 405, 429], true);

if (($code >= 200 && $code < 400) || $aliveButBlocked) {
    echo json_encode(["status" => "success", "code" => $code]);
} else {
    echo json_encode(["status" => "error", "message" => "Website returned error ($code)", "code" => $code]);
}
