<?php
curl_setopt_array($curl, [
    CURLOPT_URL => 'https://api.zeptomail.in/v1.1/email/template',
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CUSTOMREQUEST => 'POST',
    CURLOPT_POSTFIELDS => json_encode($data),
    CURLOPT_HTTPHEADER => [
        'Accept: application/json',
        'Content-Type: application/json',
        'Authorization: Zoho-enczapikey PHtE6r0OS+nt3TN78hgCtvG8QJT1PNwm++piKgEVtY0TWaQAS01Q/t8tlT+++E8oXKVFRqXNwIM5t7mU5+qCIjm5MG0fVGqyqK3sx/VYSPOZsbq6x00ctlkZcEfZU4Hod9Bt0yTfstrSNA=='
    ]
]);

$response = curl_exec($curl);

?>