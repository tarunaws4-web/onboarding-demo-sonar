<?php

/* ============================================================
   AUDIT LOG HELPERS
   - createAuditLog()      → existing single-row insert
   - getOldRowValues()     → fetch old values of given columns
   - logRowChanges()       → compare old vs new, log only changed
   - auditDecrypt()        → decrypt for readable audit values
============================================================ */

/**
 * Insert a single audit log row.
 */
function createAuditLog($mysqli, $application_id, $admin_email, $action_type, $table_name, $field_name, $old_value, $new_value)
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';

    /* Store created_at explicitly in IST — the DB column default is
       CURRENT_TIMESTAMP (server UTC) which shows 5:30 behind. Compute IST
       without touching the global timezone. */
    try {
        $nowIst = (new DateTime('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d H:i:s');
    } catch (\Throwable $e) {
        $nowIst = gmdate('Y-m-d H:i:s', time() + 19800); // UTC + 5:30 fallback
    }

    $stmt = $mysqli->prepare("INSERT INTO audit_logs
        (application_id, admin_email, action_type, table_name, field_name, old_value, new_value, ip_address, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");

    if (!$stmt) return false;

    $stmt->bind_param(
        "sssssssss",
        $application_id,
        $admin_email,
        $action_type,
        $table_name,
        $field_name,
        $old_value,
        $new_value,
        $ip,
        $nowIst
    );

    $ok = $stmt->execute();
    $stmt->close();
    return $ok;
}


/**
 * Decrypt KMS-encrypted value for readable audit log entry.
 * Returns input as-is if not encrypted or decrypt fails.
 */
function auditDecrypt($data)
{
    if (empty($data)) return $data;
    if (!is_string($data)) return $data;

    global $kmsClient;
    if (!isset($kmsClient) || !$kmsClient) return $data;

    try {
        $decoded = json_decode(base64_decode($data), true);

        if (is_array($decoded) && isset($decoded['key'])) {

            $result = $kmsClient->decrypt([
                'CiphertextBlob' => base64_decode($decoded['key'])
            ]);

            $plainKey = $result['Plaintext'];

            $decrypted = openssl_decrypt(
                base64_decode($decoded['ciphertext']),
                'aes-256-gcm',
                $plainKey,
                OPENSSL_RAW_DATA,
                base64_decode($decoded['iv']),
                base64_decode($decoded['tag'])
            );

            if ($decrypted !== false) return $decrypted;
        }
    } catch (\Throwable $e) {
        /* silent fail — return original */
    }

    return $data;
}


/**
 * Fetch old values for specific columns BEFORE doing UPDATE.
 *
 * @param mysqli  $mysqli
 * @param string  $table     e.g. 'business_applications'
 * @param string  $idField   e.g. 'id', 'application_id'
 * @param string  $idValue   value to lookup
 * @param array   $columns   list of column names to fetch
 * @return array             [col => oldValue] (may be empty if row not found)
 */
function getOldRowValues($mysqli, $table, $idField, $idValue, $columns)
{
    if (empty($columns) || empty($idValue)) return [];

    /* allow-list — protect against injection in identifiers */
    $columns = array_filter($columns, function ($c) {
        return preg_match('/^[a-zA-Z0-9_]+$/', $c);
    });
    if (empty($columns)) return [];

    if (!preg_match('/^[a-zA-Z0-9_]+$/', $table))   return [];
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $idField)) return [];

    $colList = '`' . implode('`,`', $columns) . '`';
    $sql = "SELECT $colList FROM `$table` WHERE `$idField`=? LIMIT 1";

    $stmt = $mysqli->prepare($sql);
    if (!$stmt) return [];

    $stmt->bind_param("s", $idValue);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $row ?: [];
}


/**
 * Compare old vs new values, insert audit_logs row for each changed field.
 * Decrypts both sides for human-readable storage.
 *
 * @param mysqli  $mysqli
 * @param string  $table          e.g. 'business_applications'
 * @param string  $application_id audit log's application_id (for tracking)
 * @param array   $oldValues      [col => oldVal] (from getOldRowValues)
 * @param array   $newValues      [col => newVal] (what's being saved now)
 * @param string  $admin_email    who is making the change
 * @return int                    number of fields logged
 */
function logRowChanges($mysqli, $table, $application_id, $oldValues, $newValues, $admin_email)
{
    $logged = 0;

    foreach ($newValues as $col => $newVal) {

        $oldVal = $oldValues[$col] ?? null;

        $oldDec = auditDecrypt($oldVal);
        $newDec = auditDecrypt($newVal);

        /* normalize */
        $oldStr = is_null($oldDec) ? '' : trim((string)$oldDec);
        $newStr = is_null($newDec) ? '' : trim((string)$newDec);

        if ($oldStr === $newStr) continue;

        createAuditLog(
            $mysqli,
            $application_id,
            $admin_email,
            'UPDATE',
            $table,
            $col,
            $oldStr,
            $newStr
        );

        $logged++;
    }

    return $logged;
}
