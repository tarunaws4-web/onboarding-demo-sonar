<?php
/**
 * ============================================================================
 *  Export Merchants Data → JSON for client-side XLSX (SheetJS)
 *
 *  Sheet 1: business_applications  LEFT JOIN business_documents (by application_id)
 *  Sheet 2: merchant_info
 *
 *  Returns ALL columns from both joined tables, KMS-decrypted via safe().
 *  Admin only. Returns audit log entry per call.
 * ============================================================================
 */

session_start();
header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate');

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth/kms/kms_config.php';
require_once __DIR__ . '/../auth/kms/kms_helper.php';
require_once __DIR__ . '/../audit/audit_helper.php';

/* 🔐 ADMIN ONLY */
if (!isset($_SESSION['user']) || ($_SESSION['user']['role'] ?? '') !== 'admin') {
    echo json_encode(['status' => 'error', 'message' => 'Admin only']);
    exit;
}

$adminEmail = $_SESSION['user']['email'] ?? 'unknown';

/* ============ KMS-aware safe decrypt with caching (mirrors merchants-list.php) ============ */
function safe_export($val)
{
    static $kmsCache   = [];
    static $valueCache = [];

    if (is_null($val))    return '';
    if (!is_string($val)) return $val;

    if (isset($valueCache[$val])) return $valueCache[$val];

    global $kmsClient;

    $decoded = json_decode(base64_decode($val), true);
    if (!is_array($decoded) || !isset($decoded['key'])) {
        $valueCache[$val] = $val;
        return $val;
    }

    try {
        $keyHash = $decoded['key'];
        if (isset($kmsCache[$keyHash])) {
            $plainKey = $kmsCache[$keyHash];
        } else {
            $result = $kmsClient->decrypt([
                'CiphertextBlob' => base64_decode($decoded['key'])
            ]);
            $plainKey = $result['Plaintext'];
            $kmsCache[$keyHash] = $plainKey;
        }

        $decrypted = openssl_decrypt(
            base64_decode($decoded['ciphertext']),
            'aes-256-gcm',
            $plainKey,
            OPENSSL_RAW_DATA,
            base64_decode($decoded['iv']),
            base64_decode($decoded['tag'])
        );

        $final = $decrypted !== false ? $decrypted : '';
        $valueCache[$val] = $final;
        return $final;
    } catch (\Throwable $e) {
        return '';
    }
}

/* ============ Build a row that's safe to decrypt: try decrypt every string;
   if it's not a valid envelope, safe_export returns the original ============ */
function decryptWholeRow($row) {
    if (!is_array($row)) return $row;
    $out = [];
    foreach ($row as $k => $v) {
        if (is_string($v) && $v !== '') {
            $out[$k] = safe_export($v);
        } else {
            $out[$k] = $v;
        }
    }
    return $out;
}

/* ============ Pretty header label: snake_case → Title Case ============ */
function prettyLabel($col) {
    $col = str_replace('_', ' ', $col);
    return ucwords($col);
}

/* ============ Detect available columns for a table ============ */
/* F-33: whitelist the tables this helper will run against.
   Even though all calls are hard-coded today, this prevents future
   user-input pivots from becoming RCE-via-SQL. */
function tableColumns(mysqli $db, string $table): array {
    static $ALLOWED = ['business_applications', 'business_documents', 'merchant_info', 'gst_return_json'];
    if (!in_array($table, $ALLOWED, true)) {
        error_log('[export tableColumns] rejected table: ' . $table);
        return [];
    }
    $cols = [];
    $res = mysqli_query($db, "SHOW COLUMNS FROM `$table`");
    if ($res) {
        while ($r = mysqli_fetch_assoc($res)) {
            $cols[] = $r['Field'];
        }
    }
    return $cols;
}

try {

    /* ====================================================================
       Sheet 1: business_applications  +  business_documents (LEFT JOIN)
       ==================================================================== */
    $appCols = tableColumns($mysqli, 'business_applications');
    $docCols = tableColumns($mysqli, 'business_documents');

    // Build SELECT with aliasing to avoid collisions
    $selectParts = [];
    $sheet1Headers = [];

    foreach ($appCols as $c) {
        $selectParts[] = "ba.`$c` AS `app_$c`";
        $sheet1Headers[] = 'App: ' . prettyLabel($c);
    }
    foreach ($docCols as $c) {
        // skip duplicate primary id label if same name as ba.id
        $selectParts[] = "bd.`$c` AS `doc_$c`";
        $sheet1Headers[] = 'Doc: ' . prettyLabel($c);
    }

    $sql1 = "SELECT " . implode(', ', $selectParts) . "
             FROM business_applications ba
             LEFT JOIN business_documents bd
               ON bd.application_id = ba.id
             ORDER BY ba.id DESC";

    $sheet1Rows = [];
    if ($res = mysqli_query($mysqli, $sql1)) {
        while ($r = mysqli_fetch_assoc($res)) {
            $r = decryptWholeRow($r);

            // Map keys → pretty labels in same order as headers
            $orderedRow = [];
            $i = 0;
            foreach ($appCols as $c) {
                $orderedRow[$sheet1Headers[$i++]] = $r['app_' . $c] ?? '';
            }
            foreach ($docCols as $c) {
                $orderedRow[$sheet1Headers[$i++]] = $r['doc_' . $c] ?? '';
            }
            $sheet1Rows[] = $orderedRow;
        }
    } else {
        throw new \RuntimeException('Sheet1 query failed: ' . mysqli_error($mysqli));
    }

    /* ====================================================================
       Sheet 2: merchant_info  (all columns)
       ==================================================================== */
    $merCols = tableColumns($mysqli, 'merchant_info');
    $sheet2Headers = array_map('prettyLabel', $merCols);

    $sheet2Rows = [];
    if ($res = mysqli_query($mysqli, "SELECT * FROM merchant_info ORDER BY merchant_id DESC")) {
        while ($r = mysqli_fetch_assoc($res)) {
            $r = decryptWholeRow($r);
            $orderedRow = [];
            foreach ($merCols as $c) {
                $orderedRow[prettyLabel($c)] = $r[$c] ?? '';
            }
            $sheet2Rows[] = $orderedRow;
        }
    } else {
        throw new \RuntimeException('Sheet2 query failed: ' . mysqli_error($mysqli));
    }

    /* ====================================================================
       Audit log — export action
       ==================================================================== */
    try {
        createAuditLog(
            $mysqli,
            'EXPORT_' . date('Ymd_His'),
            $adminEmail,
            'EXPORT_MERCHANTS_XLSX',
            'business_applications',
            '__bulk__',
            json_encode([
                'sheet1_count' => count($sheet1Rows),
                'sheet2_count' => count($sheet2Rows),
            ], JSON_UNESCAPED_UNICODE),
            ''
        );
    } catch (\Throwable $e) {
        error_log('[EXPORT-XLSX audit] ' . $e->getMessage());
    }

    echo json_encode([
        'status'         => 'success',
        'sheet1_headers' => $sheet1Headers,
        'sheet1'         => $sheet1Rows,
        'sheet2_headers' => $sheet2Headers,
        'sheet2'         => $sheet2Rows,
        'meta'           => [
            'sheet1_count' => count($sheet1Rows),
            'sheet2_count' => count($sheet2Rows),
            'exported_by'  => $adminEmail,
            'exported_at'  => date('c'),
        ],
    ], JSON_UNESCAPED_UNICODE);

} catch (\Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'status'  => 'error',
        'message' => 'Export failed: ' . $e->getMessage(),
    ]);
}
