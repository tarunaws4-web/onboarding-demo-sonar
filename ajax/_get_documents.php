<?php
include '../db.php';

$application_id = $_GET['application_id'] ?? '';

$q = mysqli_query($mysqli,
    "SELECT * FROM business_documents WHERE application_id='$application_id' LIMIT 1"
);

$row = mysqli_fetch_assoc($q);

header('Content-Type: application/json');
echo json_encode($row ?: []);