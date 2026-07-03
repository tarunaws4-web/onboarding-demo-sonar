<?php
/* 🚫 Prevent browser / proxy caching — fresh data every time */
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Cache-Control: post-check=0, pre-check=0', false);
header('Pragma: no-cache');
header('Expires: Sat, 01 Jan 2000 00:00:00 GMT');

/* 🔐 AUTH GUARD — pehle ye bina login ?id= se kisi bhi merchant ka audit trail
   leak kar deta tha (Postman/direct URL). Ab sirf logged-in staff. */
session_start();
if (!isset($_SESSION['user']) || !is_array($_SESSION['user'])) {
    http_response_code(403);
    echo "<div class='no-data'>Unauthorized</div>";
    exit;
}

include '../db.php';

$id = $_GET['id'] ?? '';

$stmt = $mysqli->prepare("
    SELECT * FROM audit_logs 
    WHERE application_id = ?
    ORDER BY created_at DESC
");

$stmt->bind_param("s", $id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows == 0) {
    echo "<div class='no-data'>No audit records found for this merchant.</div>";
    exit();
}

echo '
<div class="content-title">
Audit Trail – '.htmlspecialchars($id).'
</div>

<div class="table-wrapper">
<table>
<tr>
<th>Date</th>
<th>Admin</th>
<th>Action</th>
<th>Table</th>
<th>Field</th>
<th>Old Value</th>
<th>New Value</th>
</tr>
';

while ($row = $result->fetch_assoc()) {

echo "<tr>
<td>".date("d M Y h:i A", strtotime($row['created_at']))."</td>
<td>".htmlspecialchars($row['admin_email'])."</td>
<td>".htmlspecialchars($row['action_type'])."</td>
<td>".htmlspecialchars($row['table_name'])."</td>
<td>".htmlspecialchars($row['field_name'])."</td>
<td>".htmlspecialchars($row['old_value'])."</td>
<td>".htmlspecialchars($row['new_value'])."</td>
</tr>";

}

echo "</table></div>";