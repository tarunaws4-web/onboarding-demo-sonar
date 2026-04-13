<?php
session_start();
header('Content-Type: application/json');

if(isset($_SESSION['merchant_info']) && !empty($_SESSION['merchant_info'])){
    
    echo json_encode([
        "status" => "active"
    ]);

} else {

    echo json_encode([
        "status" => "expired"
    ]);
}