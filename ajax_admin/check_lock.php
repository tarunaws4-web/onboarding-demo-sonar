<?php
session_start();

echo json_encode([
    "lock_id" => $_SESSION['admin_update_id'] ?? null
]);