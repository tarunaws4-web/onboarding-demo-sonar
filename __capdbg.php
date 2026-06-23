<?php
/* TEMP — dump vkyc_captures to debug re-KYC capture display.
   Open: localhost/uat-onboarding/__capdbg.php   (or ?app=IMONEY123). Delete after. */
ini_set('display_errors','1'); error_reporting(E_ALL);
header('Content-Type: text/plain');
require __DIR__ . '/db.php';
if (function_exists('mysqli_report')) @mysqli_report(MYSQLI_REPORT_OFF);
$app = trim((string)($_GET['app'] ?? ''));

$sql = "SELECT id, application_id, room_id, s3_key, local_path, path, enc_meta, created_at FROM vkyc_captures " . ($app !== '' ? "WHERE application_id='" . $mysqli->real_escape_string($app) . "' " : "") . "ORDER BY application_id, id DESC LIMIT 200";
$r = @mysqli_query($mysqli, $sql);
if (!$r) { echo "ERR: " . mysqli_error($mysqli); exit; }
echo "id | app | room | seq(parsed) | filename | meta? | s3? local? | created\n";
echo str_repeat('-', 90) . "\n";
$byApp = [];
while ($x = mysqli_fetch_assoc($r)) {
    $ref = (string)($x['s3_key'] ?: ($x['local_path'] ?: $x['path']));
    $seq = preg_match('/_captures_(\d+)/', $ref, $m) ? (int)$m[1] : 0;
    $fn  = basename($ref);
    echo $x['id'] . " | " . $x['application_id'] . " | " . substr((string)$x['room_id'], 0, 10) . " | seq=" . $seq
       . " | " . $fn . " | meta=" . (!empty($x['enc_meta']) ? 'Y' : 'N')
       . " | s3=" . (!empty($x['s3_key']) ? 'Y' : '-') . " loc=" . (!empty($x['local_path']) ? 'Y' : '-')
       . " | " . $x['created_at'] . "\n";
    $byApp[$x['application_id']][] = ['id' => (int)$x['id'], 'seq' => $seq];
}
echo "\n=== what the eye-panel dedupe keeps (latest row per seq) ===\n";
foreach ($byApp as $a => $rows) {
    $seen = []; $keep = [];
    foreach ($rows as $rr) { if (isset($seen[$rr['seq']])) continue; $seen[$rr['seq']] = 1; $keep[$rr['seq']] = $rr['id']; }
    ksort($keep);
    echo "$a -> " . count($keep) . " shown: ";
    foreach ($keep as $s => $id) echo "seq$s(id$id) ";
    echo "\n";
}
