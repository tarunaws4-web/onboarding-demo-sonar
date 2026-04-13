<?php
session_start();

$kid = $_GET['kid'] ?? '';

if(isset($_SESSION['kyc'][$kid])){
    echo json_encode([
        "status" => "success",
        "data" => $_SESSION['kyc'][$kid]
    ]);
}else{
    echo json_encode(["status" => "empty"]);
}