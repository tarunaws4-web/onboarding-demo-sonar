<?php

// ini_set('display_errors', 1);
// error_reporting(E_ALL);

/* 🔐 KMS include */
include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';

/* 🔥 YAHAN VALUE CHANGE KARO */
$data = "Vivek Kumar";

/* 🔐 ENCRYPT */
$encrypted = encryptData($data);

/* OUTPUT */
echo "<h2>Original:</h2>";
echo $data;

echo "<hr>";

echo "<h2>Encrypted:</h2>";
echo $encrypted;

?>