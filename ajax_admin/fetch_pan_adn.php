<?php

header('Content-Type: application/json');

/* 🔐 sirf logged-in staff (pehle bina auth PAN-verify proxy tha) */
session_start();
if (!isset($_SESSION['user']) || !is_array($_SESSION['user'])) { http_response_code(403); echo json_encode(['status'=>'error','message'=>'Unauthorized']); exit; }

if(!isset($_POST['pan'])){
    echo json_encode(["status"=>"error","message"=>"PAN missing"]);
    exit;
}

$pan = strtoupper(trim($_POST['pan']));

/* FORMAT */

if(!preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]{1}$/', $pan)){
    echo json_encode(["status"=>"error","message"=>"Invalid PAN"]);
    exit;
}

/* PERSONAL PAN CHECK */

if($pan[3] !== 'P'){
    echo json_encode(["status"=>"error","message"=>"Only Personal PAN allowed"]);
    exit;
}

/* DUMMY */

echo json_encode([
    "status"=>"success",
    "name"=>"RAHUL KUMAR"
]);

/* ===========================
DIGIO CODE (FUTURE)

include '../auth/digio_config.php';

$url = "https://api.digio.in/client/kyc/v2/pan";

$data = ["id_number"=>$pan];

...same curl code...

=========================== */