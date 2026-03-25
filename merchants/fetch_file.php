<?php 
if (!isset($_GET['url'])) exit;

$url = $_GET['url'];

header("Content-Type: application/octet-stream");
echo file_get_contents($url);
