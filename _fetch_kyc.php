<?php

$request_id = $_GET['request_id'] ?? '';
if (!$request_id) die("request_id missing");

$auth = "QUNLMjYwMzIzMTgyNjA2NzYxS1FEQjdUWU9NVklLUUM6SjlOVkc4UUxBMU5CNEI1WlFQRDhPTk1PTVFJUktSOTY";

// ================= API =================
$url = "https://ext.digio.in:444/client/kyc/v2/$request_id/response";

$ch = curl_init();
curl_setopt_array($ch, [
    CURLOPT_URL => $url,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_HTTPHEADER => [
        "Authorization: Basic $auth",
        "Content-Type: application/json"
    ],
    CURLOPT_SSL_VERIFYPEER => false
]);

$data = json_decode(curl_exec($ch), true);
curl_close($ch);

$rid = $data['actions'][0]['execution_request_id'] ?? '';
if (!$rid) die("RID missing");

// ================= XML =================
$xml_url = "https://ext.digio.in:444/client/kyc/v2/media/$rid?doc_type=AADHAAR&xml=true";

$ch = curl_init();
curl_setopt_array($ch, [
    CURLOPT_URL => $xml_url,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => ["Authorization: Basic $auth"],
    CURLOPT_SSL_VERIFYPEER => false
]);

$xml_response = curl_exec($ch);
curl_close($ch);

$xml = simplexml_load_string($xml_response);

$uidData = $xml->CertificateData->KycRes->UidData;

$name = (string)$uidData->Poi['name'];
$dob = (string)$uidData->Poi['dob'];
$gender = (string)$uidData->Poi['gender'];
$photo = (string)$uidData->Pht;

$address = implode(", ", [
    $uidData->Poa['house'],
    $uidData->Poa['street'],
    $uidData->Poa['loc'],
    $uidData->Poa['dist'],
    $uidData->Poa['state'],
    $uidData->Poa['pc']
]);

$aadhaar = "XXXX XXXX " . substr((string)$uidData['uid'], -4);

?>

<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">

<style>
body {
    font-family: Arial;
    background:#e6e6e6;
    text-align:center;
}

.wrapper {
    display:flex;
    justify-content:center;
    gap:40px;
    margin-top:40px;
}

/* CARD */
.card {
    width:360px;
    height:220px;
    background:#fff;
    border-radius:15px;
    box-shadow:0 4px 15px rgba(0,0,0,0.2);
    position:relative;
    padding:15px;
}

/* HEADER */
.header {
    text-align:center;
    font-size:12px;
    font-weight:bold;
}

/* STRIP */
.strip {
    height:8px;
    background:linear-gradient(to right,#f58220,#fff,#138808);
    margin:5px 0;
}

/* CONTENT */
.row {
    display:flex;
    align-items:center;
    gap:10px;
}

.photo {
    width:70px;
    height:90px;
    border-radius:5px;
}

/* QR */
.qr {
    width:80px;
    position:absolute;
    right:15px;
    bottom:50px;
}

/* NUMBER */
.number {
    position:absolute;
    bottom:20px;
    left:20px;
    font-weight:bold;
    font-size:16px;
}

/* FOOTER */
.footer {
    position:absolute;
    bottom:5px;
    width:100%;
    font-size:11px;
    color:#d00;
}

/* BACK */
.back-text {
    font-size:11px;
    text-align:left;
    margin-top:10px;
}

</style>

</head>

<body>

<h2>VECTOR STYLE AADHAAR CARD</h2>

<div class="wrapper">

<!-- FRONT -->
<div class="card">

<div class="header">Government of India</div>
<div class="strip"></div>

<div class="row">
<img class="photo" src="data:image/jpeg;base64,<?= $photo ?>">

<div style="text-align:left;">
<b><?= $name ?></b><br>
DOB: <?= $dob ?><br>
Male: <?= $gender ?>
</div>
</div>

<img class="qr" src="https://api.qrserver.com/v1/create-qr-code/?size=100x100&data=<?= $aadhaar ?>">

<div class="number"><?= $aadhaar ?></div>

<div class="footer">आधार — आम आदमी का अधिकार</div>

</div>

<!-- BACK -->
<div class="card">

<div class="header">Unique Identification Authority of India</div>
<div class="strip"></div>

<div class="back-text">
<b>Address:</b><br>
<?= $address ?>
</div>

<div class="number"><?= $aadhaar ?></div>

</div>

</div>

<br>

<button onclick="window.print()">🖨 Print / Save PDF</button>

</body>
</html>