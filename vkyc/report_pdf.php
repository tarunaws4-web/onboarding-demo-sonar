<?php
/** iMoneyPay — Video KYC Verification Report (minimal / sleek, logo-branded).
 *  Shows DB values AND what the agent verified/changed live. Provided-docs list
 *  + Signatory 1&2 Aadhaar photos at 4:5. Robust single-column flow. */
require_once __DIR__ . '/_guard.php';
$actor = vkyc_actor();
if (!$actor || $actor['type'] !== 'agent') { header('Location: ../merchants-list.php'); exit; }

$appId = trim((string)($_GET['application_id'] ?? ''));
if ($appId === '') { http_response_code(400); echo 'application_id required'; exit; }

$sess = null;
if ($st = $mysqli->prepare("SELECT * FROM vkyc_sessions WHERE application_id = ? ORDER BY id DESC LIMIT 1")) {
    $st->bind_param('s', $appId); $st->execute(); $sess = $st->get_result()->fetch_assoc(); $st->close();
}
$A   = vkyc_fetch_application($mysqli, $appId);
$DOC = vkyc_fetch_documents($mysqli, $appId);
$COR = vkyc_get_corrections($mysqli, $appId);
$checklist = ($sess && !empty($sess['checklist'])) ? json_decode(vkyc_decrypt($sess['checklist']), true) : [];
if (!is_array($checklist)) $checklist = [];

function corrv(array $cor, string $sec, string $field): string {
    return isset($cor[$sec][$field]['new']) ? (string)$cor[$sec][$field]['new'] : '';
}
function vk_fetch_img(string $url): ?string {
    if ($url === '') return null;
    $ext = strtolower(pathinfo(parse_url($url, PHP_URL_PATH) ?: $url, PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg','jpeg','png'])) return null;
    if (stripos($url, 'http') === 0) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_FOLLOWLOCATION=>true, CURLOPT_SSL_VERIFYPEER=>false, CURLOPT_TIMEOUT=>30, CURLOPT_USERAGENT=>'Mozilla/5.0']);
        $bin = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        if ($code == 200 && $bin) { $tmp = sys_get_temp_dir() . '/vk_' . md5($url) . '.' . ($ext === 'png' ? 'png' : 'jpg'); file_put_contents($tmp, $bin); return $tmp; }
        return null;
    }
    $fp = __DIR__ . '/../' . ltrim($url, '/');
    return is_file($fp) ? $fp : null;
}
function vk_doc_url(array $docs, string $key): string {
    foreach ($docs as $x) { if (($x['key'] ?? '') === $key) return (string)$x['url']; }
    return '';
}
/* fit an image inside maxW x maxH keeping its real aspect ratio → [w, h] (no stretch) */
function vk_img_fit(string $file, float $maxW, float $maxH): array {
    $sz = @getimagesize($file);
    if (!$sz || empty($sz[0]) || empty($sz[1])) return [$maxW, $maxW];
    $ar = $sz[0] / $sz[1];
    $w = $maxW; $h = $w / $ar;
    if ($h > $maxH) { $h = $maxH; $w = $h * $ar; }
    return [$w, $h];
}
/* Captured VKYC screenshots → decrypted local temp PNGs for embedding.
   New captures are KMS-encrypted (S3 ciphertext); legacy ones are plain URLs. */
function vk_capture_locals(mysqli $mysqli, string $appId): array {
    $out = [];
    if ($appId === '') return $out;
    $s3 = null; $bucket = null;
    try { require __DIR__ . '/../auth/aws_config.php'; } catch (\Throwable $e) {}
    /* by APPLICATION (survives re-KYC); keep only the latest row per capture slot */
    $keep = [];
    if ($qq = $mysqli->prepare("SELECT id, path, enc_meta, s3_key, local_path FROM vkyc_captures WHERE application_id=? ORDER BY id DESC")) {
        $qq->bind_param('s', $appId); $qq->execute(); $qr = $qq->get_result();
        while ($row = $qr->fetch_assoc()) {
            $ref = (string)($row['s3_key'] ?: ($row['local_path'] ?: $row['path']));
            $seq = preg_match('/_captures_(\d+)/', $ref, $mm) ? (int)$mm[1] : (int)$row['id'];
            if (!isset($keep[$seq])) $keep[$seq] = $row;
        }
        $qq->close();
    }
    ksort($keep);
    {
        foreach ($keep as $r) {
            $meta = (string)($r['enc_meta'] ?? ''); $bin = null;
            if ($meta !== '') {
                $cipher = null; $key = (string)($r['s3_key'] ?? '');
                if ($key !== '' && isset($s3, $bucket)) {
                    try { $res = $s3->getObject(['Bucket' => $bucket, 'Key' => $key]); $cipher = (string)$res['Body']; } catch (\Throwable $e) {}
                }
                if ($cipher === null && !empty($r['local_path']) && is_file($r['local_path'])) { $cipher = (string)@file_get_contents($r['local_path']); }
                if ($cipher !== null && $cipher !== '') { $bin = vkyc_blob_decrypt($cipher, $meta); }
            } else {
                $p = (string)($r['path'] ?? '');
                if (stripos($p, 'http') === 0) {
                    $ch = curl_init($p); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_FOLLOWLOCATION=>true, CURLOPT_SSL_VERIFYPEER=>false, CURLOPT_TIMEOUT=>30, CURLOPT_USERAGENT=>'Mozilla/5.0']);
                    $b = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch); if ($code == 200 && $b) $bin = $b;
                } elseif ($p !== '') { $fp = __DIR__ . '/../' . ltrim($p, '/'); if (is_file($fp)) $bin = @file_get_contents($fp); }
            }
            if ($bin !== null && strlen($bin) > 100) {
                $tmp = sys_get_temp_dir() . '/vkcap_' . (int)$r['id'] . '.png';
                file_put_contents($tmp, $bin); $out[] = $tmp;
            }
        }
    }
    return $out;
}
/* decrypt the saved live face-match snapshot → local temp PNG */
function vk_facelive_local(mysqli $mysqli, array $sess): ?string {
    $meta = (string)($sess['face_live_meta'] ?? '');
    if ($meta === '') return null;
    $s3 = null; $bucket = null;
    try { require __DIR__ . '/../auth/aws_config.php'; } catch (\Throwable $e) {}
    $cipher = null; $key = (string)($sess['face_live_key'] ?? ''); $local = (string)($sess['face_live_local'] ?? '');
    if ($key !== '' && isset($s3, $bucket)) { try { $r = $s3->getObject(['Bucket' => $bucket, 'Key' => $key]); $cipher = (string)$r['Body']; } catch (\Throwable $e) {} }
    if ($cipher === null && $local !== '' && is_file($local)) { $cipher = (string)@file_get_contents($local); }
    if ($cipher === null || $cipher === '') return null;
    $bin = vkyc_blob_decrypt($cipher, $meta);
    if ($bin === null || strlen($bin) < 100) return null;
    $tmp = sys_get_temp_dir() . '/vkface_' . md5($key . $local) . '.png';
    file_put_contents($tmp, $bin); return $tmp;
}
function dtf($t){ return $t ? date('d M Y, h:i A', strtotime((string)$t)) : '-'; }
function durf($s){ if($s===null||$s==='') return '-'; $s=(int)$s; $m=intdiv($s,60); return ($m?$m.'m ':'').($s%60).'s'; }

$GLOBALS['VK_LOGO'] = __DIR__ . '/../assets/images/imoneypaylogo.jpg';

require_once __DIR__ . '/../fpdf/fpdf.php';

class VKPDF extends FPDF {
    public $ink = [33, 41, 56];      // primary text
    public $muted = [92, 100, 114]; // labels (print-safe darker grey)
    public $accent = [11, 77, 162];  // brand blue
    public $green = [22, 128, 61];
    public $line = [228, 232, 238];

    function Header() {
        $logo = $GLOBALS['VK_LOGO'] ?? '';
        if ($logo && is_file($logo)) { @$this->Image($logo, 14, 11, 0, 8.5); }
        $this->SetXY(120, 11); $this->SetFont('Helvetica', 'B', 8); $this->SetTextColor(95, 103, 118);
        $this->Cell(76, 4.5, 'VIDEO KYC  -  VERIFICATION REPORT', 0, 2, 'R');
        $this->SetFont('Helvetica', '', 7.5); $this->SetTextColor(110, 118, 132);
        $this->Cell(76, 4, $this->c('Generated ' . date('d M Y, h:i A')), 0, 0, 'R');
        $this->SetDrawColor(230, 233, 239); $this->SetLineWidth(0.3); $this->Line(14, 23, 196, 23);
        $this->SetY(29);
    }
    function Footer() {
        $this->SetY(-13); $this->SetDrawColor(233, 236, 241); $this->SetLineWidth(0.3); $this->Line(14, $this->GetY(), 196, $this->GetY());
        $this->SetY(-10.5); $this->SetFont('Helvetica', '', 7.5); $this->SetTextColor(115, 123, 137);
        $this->Cell(0, 5, $this->c('iMoneyPay  -  Confidential KYC record'), 0, 0, 'L');
        $this->Cell(0, 5, 'Page ' . $this->PageNo() . ' / {nb}', 0, 0, 'R');
    }
    function _Arc($x1, $y1, $x2, $y2, $x3, $y3) {
        $h = $this->h;
        $this->_out(sprintf('%.2F %.2F %.2F %.2F %.2F %.2F c', $x1*$this->k, ($h-$y1)*$this->k, $x2*$this->k, ($h-$y2)*$this->k, $x3*$this->k, ($h-$y3)*$this->k));
    }
    function RoundedRect($x, $y, $w, $h, $r, $style = 'F') {
        $k = $this->k; $hp = $this->h;
        $op = ($style === 'F') ? 'f' : (($style === 'FD' || $style === 'DF') ? 'B' : 'S');
        $m = 4/3 * (sqrt(2) - 1);
        $this->_out(sprintf('%.2F %.2F m', ($x+$r)*$k, ($hp-$y)*$k));
        $xc = $x+$w-$r; $yc = $y+$r; $this->_out(sprintf('%.2F %.2F l', $xc*$k, ($hp-$y)*$k));
        $this->_Arc($xc+$r*$m, $yc-$r, $xc+$r, $yc-$r*$m, $xc+$r, $yc);
        $xc = $x+$w-$r; $yc = $y+$h-$r; $this->_out(sprintf('%.2F %.2F l', ($x+$w)*$k, ($hp-$yc)*$k));
        $this->_Arc($xc+$r, $yc+$r*$m, $xc+$r*$m, $yc+$r, $xc, $yc+$r);
        $xc = $x+$r; $yc = $y+$h-$r; $this->_out(sprintf('%.2F %.2F l', $xc*$k, ($hp-($y+$h))*$k));
        $this->_Arc($xc-$r*$m, $yc+$r, $xc-$r, $yc+$r*$m, $xc-$r, $yc);
        $xc = $x+$r; $yc = $y+$r; $this->_out(sprintf('%.2F %.2F l', $x*$k, ($hp-$yc)*$k));
        $this->_Arc($xc-$r, $yc-$r*$m, $xc-$r*$m, $yc-$r, $xc, $yc-$r);
        $this->_out($op);
    }
    function pillRight($y, $text, $bg, $fg) {
        $this->SetFont('Helvetica', 'B', 9.5); $w = $this->GetStringWidth($text) + 12; $h = 9;
        $x = 196 - $w;
        $this->SetFillColor($bg[0], $bg[1], $bg[2]); $this->RoundedRect($x, $y, $w, $h, 2.4, 'F');
        $this->SetXY($x, $y + 0.4); $this->SetTextColor($fg[0], $fg[1], $fg[2]); $this->Cell($w, $h - 0.6, $text, 0, 0, 'C');
    }
    function sectionTitle($t) {
        if ($this->GetY() > 256) $this->AddPage();
        $this->Ln(3.5); $this->SetX(14);
        $this->SetFont('Helvetica', 'B', 9); $this->SetTextColor($this->accent[0], $this->accent[1], $this->accent[2]);
        $this->Cell(0, 5, $this->c(strtoupper($t)), 0, 1, 'L');
        $this->SetDrawColor($this->line[0], $this->line[1], $this->line[2]); $this->SetLineWidth(0.3);
        $this->Line(14, $this->GetY() + 0.4, 196, $this->GetY() + 0.4); $this->Ln(2.6);
    }
    /* key / value (+ optional "verified on call" line in green) */
    function kv($k, $v, $noted = '') {
        $x = 14; $y = $this->GetY();
        $this->SetXY($x, $y); $this->SetFont('Helvetica', '', 8.5); $this->SetTextColor($this->muted[0], $this->muted[1], $this->muted[2]);
        $this->Cell(46, 5, $this->c($k), 0, 0, 'L');
        $this->SetXY($x + 46, $y); $this->SetFont('Helvetica', 'B', 9); $this->SetTextColor($this->ink[0], $this->ink[1], $this->ink[2]);
        $this->MultiCell(136, 5, $this->c($v !== '' ? $v : '-'), 0, 'L');
        if ($noted !== '') {
            $this->SetX($x + 46); $this->SetFont('Helvetica', 'B', 8.5); $this->SetTextColor($this->green[0], $this->green[1], $this->green[2]);
            $this->MultiCell(136, 4.6, $this->c('Verified on call:  ' . $noted), 0, 'L');
        }
        $this->Ln(1.4);
    }
    function checkItem($x, $y, $label, $ok) {
        if ($ok) { $bg = [220, 252, 231]; $fg = [21, 115, 54]; $t = 'YES'; } else { $bg = [236, 238, 242]; $fg = [96, 104, 118]; $t = 'NO'; }
        $this->SetFillColor($bg[0], $bg[1], $bg[2]); $this->RoundedRect($x, $y, 11, 5.2, 1.4, 'F');
        $this->SetXY($x, $y + 0.2); $this->SetFont('Helvetica', 'B', 7); $this->SetTextColor($fg[0], $fg[1], $fg[2]); $this->Cell(11, 4.8, $t, 0, 0, 'C');
        $this->SetXY($x + 13, $y); $this->SetFont('Helvetica', '', 8.5); $this->SetTextColor(55, 64, 80); $this->Cell(75, 5.2, $this->c($label), 0, 0, 'L');
    }
    function c($s) { return iconv('UTF-8', 'ISO-8859-1//TRANSLIT', (string)$s); }
}

$pdf = new VKPDF(); $pdf->AliasNbPages(); $pdf->SetAutoPageBreak(true, 16); $pdf->SetMargins(14, 14, 14); $pdf->AddPage();

/* ---- title + status pill ---- */
$pdf->SetXY(14, 33); $pdf->SetFont('Helvetica', 'B', 20); $pdf->SetTextColor(20, 27, 42);
$pdf->Cell(0, 9, 'Verification Report', 0, 1, 'L');
$pdf->SetX(14); $pdf->SetFont('Helvetica', '', 9.5); $pdf->SetTextColor(85, 93, 108);
$pdf->Cell(0, 5.5, $pdf->c('Application #' . $appId . '   |   ' . ($A['business']['businessname'] ?: '-')), 0, 1, 'L');

$dec = strtolower((string)($sess['decision'] ?? ''));
if ($dec === 'approve') { $bg = [220,252,231]; $fg = [21,128,61]; $bt = 'APPROVED'; }
elseif ($dec === 'reject') { $bg = [254,226,226]; $fg = [185,28,28]; $bt = 'REJECTED'; }
else { $st0 = strtolower((string)($sess['status'] ?? '')); $bg = [254,243,199]; $fg = [146,93,14]; $bt = strtoupper($st0 ?: 'PENDING'); }
$pdf->pillRight(33, $bt, $bg, $fg);
$pdf->SetXY(14, 47);

/* ---- sections ---- */
$pdf->sectionTitle('Applicant & Business');
$pdf->kv('Business', $A['business']['businessname']);
$pdf->kv('Contact name', $A['merchant']['username'] ?: $A['sig1']['name']);
$pdf->kv('Email', $A['merchant']['email']);
$pdf->kv('Phone', $A['merchant']['phone']);
$pdf->kv('Application ID', $appId);
$pdf->kv('KYC status', $A['business']['kyc']);

$pdf->sectionTitle('Business identity   (records  /  verified on call)');
$pdf->kv('Business PAN', $A['business']['pan'], corrv($COR, 'business', 'pan'));
$pdf->kv('GSTIN', $A['business']['gstin'], corrv($COR, 'business', 'gstin'));

foreach (['sig1' => 'Signatory 1', 'sig2' => 'Signatory 2'] as $sk => $slabel) {
    $S = $A[$sk];
    $empty = ($S['name'] === '' && $S['pan'] === '' && $S['aadhaar'] === '' && corrv($COR, $sk, 'name') === '');
    $pdf->sectionTitle($slabel . '   (records  /  verified on call)');
    if ($empty) { $pdf->SetX(14); $pdf->SetFont('Helvetica', 'I', 8.5); $pdf->SetTextColor(105, 113, 127); $pdf->Cell(0, 5, 'Not provided.', 0, 1); continue; }
    $pdf->kv('Name', $S['name'], corrv($COR, $sk, 'name'));
    $pdf->kv('Date of birth', $S['dob'], corrv($COR, $sk, 'dob'));
    $pdf->kv('Address', $S['address'], corrv($COR, $sk, 'address'));
    $pdf->kv('PAN', $S['pan'], corrv($COR, $sk, 'pan'));
    $pdf->kv('Aadhaar', $S['aadhaar'], corrv($COR, $sk, 'aadhaar'));
}

$pdf->sectionTitle('Bank account');
$pdf->kv('Account name', $A['bank']['accountname']);
$pdf->kv('Account number', $A['bank']['accountnumber']);
$pdf->kv('Bank / Branch', trim(($A['bank']['bankname'] ?: '-') . ($A['bank']['branchname'] ? '  /  ' . $A['bank']['branchname'] : '')));
$pdf->kv('IFSC', $A['bank']['ifsccode']);
$pdf->kv('Account type', $A['bank']['accounttype']);
$pdf->kv('Verification', $A['bank']['status']);

$pdf->sectionTitle('Final submission & location');
$pdf->kv('Submitted', $A['final']['submitted'] ? ('Yes  -  ' . dtf($A['final']['submitted_at'])) : 'Not submitted');
$pdf->kv('Status', $A['final']['status']);
$pdf->kv('Documents', $A['final']['docverify']);
$pdf->kv('Place value', $A['final']['place'], corrv($COR, 'location', 'place'));
$__mlat = (string)($sess['merchant_lat'] ?? ''); $__mlng = (string)($sess['merchant_lng'] ?? ''); $__maddr = (string)($sess['merchant_addr'] ?? '');
if ($__mlat !== '' && $__mlng !== '') {
    if ($__maddr !== '') $pdf->kv('Join address', $__maddr);
    $pdf->kv('Join coordinates', $__mlat . ', ' . $__mlng . '   (maps.google.com/?q=' . $__mlat . ',' . $__mlng . ')');
} else {
    $pdf->kv('Join location', 'Not shared');
}

/* ---- checklist ---- */
/* ---- Auto face match (result + live face vs matched signatory photo) ---- */
$__fsig = (string)($sess['face_sig'] ?? ''); $__fsc = (string)($sess['face_score'] ?? '');
if ($__fsig !== '') {
    $pdf->sectionTitle('Auto face match');
    $fv = ($__fsig === 'sig1' || $__fsig === 'sig2')
        ? ('MATCHED  -  ' . ($__fsig === 'sig1' ? 'Signatory 1' : 'Signatory 2') . ($__fsc !== '' ? '   (' . $__fsc . '%)' : ''))
        : ('NO MATCH' . ($__fsc !== '' ? '   (' . $__fsc . '%)' : ''));
    $pdf->SetX(14); $pdf->SetFont('Helvetica', 'B', 10);
    if ($__fsig === 'sig1' || $__fsig === 'sig2') $pdf->SetTextColor(21,128,61); else $pdf->SetTextColor(185,28,28);
    $pdf->Cell(0, 6, $pdf->c($fv), 0, 1, 'L'); $pdf->SetTextColor(0); $pdf->Ln(1.5);

    $liveImg = vk_facelive_local($mysqli, $sess);
    $refKeys = ($__fsig === 'sig1') ? ['photograph','aadhaarfile'] : (($__fsig === 'sig2') ? ['signatoryphotoadnfile','aadhaaradnfile'] : []);
    $refImg = null; foreach ($refKeys as $rk) { $ri = vk_fetch_img(vk_doc_url($DOC, $rk)); if ($ri) { $refImg = $ri; break; } }

    $pairs = [];
    if ($liveImg) $pairs[] = ['img' => $liveImg, 'label' => 'Live face (on call)'];
    if ($refImg)  $pairs[] = ['img' => $refImg, 'label' => ($__fsig === 'sig1' ? 'Signatory 1 photo' : 'Signatory 2 photo')];
    if ($pairs) {
        $colW = 72; $maxH = 58; $gap = 12; $y = $pdf->GetY() + 1;
        if ($y + $maxH + 7 > 286) { $pdf->AddPage(); $y = $pdf->GetY(); }
        /* row height = tallest fitted image, so labels sit at one baseline */
        $fits = []; $rowH = 0; foreach ($pairs as $ph) { $f = vk_img_fit($ph['img'], $colW, $maxH); $fits[] = $f; $rowH = max($rowH, $f[1]); }
        foreach ($pairs as $k => $ph) {
            list($iw, $ih) = $fits[$k];
            $cellX = 14 + $k * ($colW + $gap); $ix = $cellX + ($colW - $iw) / 2;
            @$pdf->Image($ph['img'], $ix, $y, $iw, $ih); $pdf->SetDrawColor(210); $pdf->Rect($ix, $y, $iw, $ih);
            $pdf->SetXY($cellX, $y + $rowH + 1.5); $pdf->SetFont('Helvetica', '', 7.5); $pdf->SetTextColor(90, 98, 112); $pdf->Cell($colW, 4, $pdf->c($ph['label']), 0, 0, 'C');
        }
        $pdf->SetY($y + $rowH + 8);
    }
}

/* ---- ID OCR cross-check ---- */
$__ocr = (!empty($sess['ocr_data'])) ? json_decode(vkyc_decrypt((string)$sess['ocr_data']), true) : null;
if (is_array($__ocr) && (!empty($__ocr['pan']) || !empty($__ocr['bpan']) || !empty($__ocr['aadhaar']))) {
    $pdf->sectionTitle('ID OCR & cross-check');
    $mk = function ($val, $matched) { if ($val === '' || $val === null) return ''; return $matched ? '   [MATCH]' : '   [MISMATCH]'; };
    if (!empty($__ocr['pan'])) { $p = $__ocr['pan']; $pdf->kv('PAN (OCR)', (($p['pan'] ?? '') !== '' ? $p['pan'] : '-') . $mk($p['pan'] ?? '', !empty($p['pan_match']))); }
    if (!empty($__ocr['bpan'])) { $p = $__ocr['bpan']; $pdf->kv('Business PAN (OCR)', (($p['pan'] ?? '') !== '' ? $p['pan'] : '-') . $mk($p['pan'] ?? '', !empty($p['pan_match']))); }
    if (!empty($__ocr['aadhaar'])) { $a = $__ocr['aadhaar']; $av = (($a['aadhaar4'] ?? '') !== '') ? ('xxxx' . $a['aadhaar4']) : '-'; $pdf->kv('Aadhaar last-4 (OCR)', $av . $mk($a['aadhaar4'] ?? '', !empty($a['aadhaar_match']))); }
}

$pdf->sectionTitle('Verification checklist');
$cl = $checklist;
$pdf->kv('Document shown', ($cl['doc_type'] ?? '') !== '' ? $cl['doc_type'] : 'Not selected');
$pdf->kv('Name on ID (as seen)', ($cl['doc_name'] ?? '') !== '' ? $cl['doc_name'] : 'Not entered');
$pdf->kv('ID / number (as seen)', ($cl['doc_number'] ?? '') !== '' ? $cl['doc_number'] : 'Not entered');
$pdf->Ln(0.5);
if ($pdf->GetY() > 250) $pdf->AddPage();
$cy = $pdf->GetY();
$pdf->checkItem(14, $cy, 'Face matches document photo', !empty($cl['face_match']));
$pdf->checkItem(108, $cy, 'Person is live & responsive', !empty($cl['live_person']));
$cy += 7;
$pdf->checkItem(14, $cy, 'PAN matches our records', !empty($cl['pan_match']));
$pdf->checkItem(108, $cy, 'Documents clear & valid', !empty($cl['docs_clear']));
$pdf->SetY($cy + 8);
$pdf->kv('Address / extra notes', ($cl['extra'] ?? '') !== '' ? $cl['extra'] : 'None');
if (!empty($sess['decision_note'])) $pdf->kv('Agent note', (string)$sess['decision_note']);

/* ---- session & audit ---- */
$pdf->sectionTitle('Session & audit');
$pdf->kv('Started', dtf($sess['created_at'] ?? null));
$pdf->kv('Accepted', dtf($sess['accepted_at'] ?? null));
$pdf->kv('Ended', dtf($sess['ended_at'] ?? null));
$pdf->kv('Duration', durf($sess['duration_sec'] ?? null));
$pdf->kv('Started by', (string)($sess['started_by'] ?? '-'));
$pdf->kv('Decided by', (string)($sess['decided_by'] ?? '-'));

/* ---- provided documents (list only) ---- */
$pdf->sectionTitle('Provided documents (' . count($DOC) . ')');
if ($DOC) {
    foreach ($DOC as $x) {
        if ($pdf->GetY() > 262) $pdf->AddPage();
        $pdf->SetX(16); $pdf->SetFont('Helvetica', 'B', 8.5); $pdf->SetTextColor(11, 77, 162); $pdf->Cell(4, 5, chr(149), 0, 0, 'L');
        $pdf->SetFont('Helvetica', '', 8.7); $pdf->SetTextColor(45, 54, 70);
        $pdf->Cell(0, 5, $pdf->c($x['label'] . '   ·   ' . strtoupper($x['ext'] ?: $x['type'])), 0, 1, 'L');
    }
} else { $pdf->SetX(14); $pdf->SetFont('Helvetica', 'I', 8.5); $pdf->SetTextColor(105, 113, 127); $pdf->Cell(0, 5, 'No documents found.', 0, 1); }

/* ---- Captured screenshots (decrypted) ---- */
$caps = vk_capture_locals($mysqli, $appId);
if ($caps) {
    $pdf->sectionTitle('Captured screenshots (' . count($caps) . ')');
    $colW = 88; $maxH = 82; $gap = 10; $perRow = 2;   /* big & clear, aspect preserved */
    for ($i = 0; $i < count($caps); $i += $perRow) {
        $rowImgs = array_slice($caps, $i, $perRow);
        $fits = []; $rowH = 0; foreach ($rowImgs as $f) { $fit = vk_img_fit($f, $colW, $maxH); $fits[] = $fit; $rowH = max($rowH, $fit[1]); }
        if ($pdf->GetY() + $rowH > 286) $pdf->AddPage();
        $y = $pdf->GetY() + 1;
        foreach ($rowImgs as $k => $f) {
            list($iw, $ih) = $fits[$k];
            $cellX = 14 + $k * ($colW + $gap);
            $ix = $cellX + ($colW - $iw) / 2;            /* center inside the cell */
            @$pdf->Image($f, $ix, $y, $iw, $ih); $pdf->SetDrawColor(220); $pdf->Rect($ix, $y, $iw, $ih);
        }
        $pdf->SetY($y + $rowH + $gap);
    }
}

/* ---- Signatory 1 & 2 — photo + Aadhaar (4:5, images only; PDFs can't embed) ---- */
$photos = [];
foreach ([
    'photograph'            => 'Signatory 1 photo',
    'aadhaarfile'           => 'Signatory 1 Aadhaar',
    'signatoryphotoadnfile' => 'Signatory 2 photo',
    'aadhaaradnfile'        => 'Signatory 2 Aadhaar',
] as $key => $lbl) {
    $img = vk_fetch_img(vk_doc_url($DOC, $key));
    if ($img) $photos[] = ['img' => $img, 'label' => $lbl];
}
if ($photos) {
    $pdf->sectionTitle('Signatory photos & Aadhaar');
    $colW = 58; $maxH = 70; $gap = 10; $perRow = 3;   /* bigger, aspect preserved */
    for ($i = 0; $i < count($photos); $i += $perRow) {
        $rowImgs = array_slice($photos, $i, $perRow);
        $fits = []; $rowH = 0; foreach ($rowImgs as $ph) { $fit = vk_img_fit($ph['img'], $colW, $maxH); $fits[] = $fit; $rowH = max($rowH, $fit[1]); }
        if ($pdf->GetY() + $rowH + 7 > 286) $pdf->AddPage();
        $y = $pdf->GetY() + 1;
        foreach ($rowImgs as $k => $ph) {
            list($iw, $ih) = $fits[$k];
            $cellX = 14 + $k * ($colW + $gap);
            $ix = $cellX + ($colW - $iw) / 2;
            @$pdf->Image($ph['img'], $ix, $y, $iw, $ih); $pdf->SetDrawColor(220); $pdf->Rect($ix, $y, $iw, $ih);
            $pdf->SetXY($cellX, $y + $rowH + 1); $pdf->SetFont('Helvetica', '', 7); $pdf->SetTextColor(90, 98, 112); $pdf->Cell($colW, 4, $pdf->c($ph['label']), 0, 0, 'C');
        }
        $pdf->SetY($y + $rowH + 7);
    }
}

$fnameBiz = preg_replace('/[^A-Za-z0-9]+/', '_', ($A['sig1']['name'] !== '' ? $A['sig1']['name'] : $A['business']['businessname']));
$fname = 'iMoneyPay_VKYC_Report_' . $appId . ($fnameBiz ? ('_' . $fnameBiz) : '') . '.pdf';
$pdf->Output('D', $fname);
