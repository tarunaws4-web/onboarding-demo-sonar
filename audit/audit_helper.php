<?php

function createAuditLog($mysqli, $application_id, $admin_email, $action_type, $table_name, $field_name, $old_value, $new_value)
{
    $ip = $_SERVER['REMOTE_ADDR'];

    $stmt = $mysqli->prepare("INSERT INTO audit_logs 
        (application_id, admin_email, action_type, table_name, field_name, old_value, new_value, ip_address)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)");

    $stmt->bind_param(
        "ssssssss",
        $application_id,
        $admin_email,
        $action_type,
        $table_name,
        $field_name,
        $old_value,
        $new_value,
        $ip
    );

    $stmt->execute();
}