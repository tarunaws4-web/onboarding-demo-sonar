<?php
/** Beautiful downloadable Video-KYC report PDF (merchant info + checklist + screenshots). */
require_once __DIR__ . '/_guard.php';
$actor = vkyc_actor();
if (!$actor || $actor['type'] !== 'agent') { header('Location: ../merchants-list.php'); exit; }

$appId = trim((string)($_GET['application_id'] ?? ''));
if ($appId === '') { http_response_code(400); echo 'application_id required'; exit; }

/* session (latest) */
$sess = null;
if ($st = $mysqli->prepare("SELECT * FROM vkyc_sessions WHERE application_id = ? ORDER BY id DESC LIMIT 1")) {
    $st->bind_param('s', $appId); $st->execute(); $sess = $st->get_result()->fetch_assoc(); $st->close();
}
if (!$sess) { http_response_code(404); echo 'No VKYC session for ' . htmlspecialchars($appId); exit; }
$room = $sess['room_id'];

/* merchant info (decrypted) */
$info = ['business'=>'—','name'=>'—','email'=>'—','phone'=>'—','pan'=>'—','gstin'=>'—','kyc'=>'—'];
if ($q = $mysqli->prepare("SELECT ba.businessname, ba.fullname, ba.pan, ba.gstin, ba.kycverification, mi.username, mi.email, mi.phone
                             FROM business_applications ba LEFT JOIN merchant_info mi ON mi.application_id=ba.id WHERE ba.id=? LIMIT 1")) {
    $q->bind_param('s', $appId); $q->execute(); $r = $q->get_result()->fetch_assoc(); $q->close();
    if ($r) {
        $info['business'] = vkyc_decrypt($r['businessname'] ?? '') ?: '—';
        $info['name']     = (vkyc_decrypt($r['fullname'] ?? '') ?: vkyc_decrypt($r['username'] ?? '')) ?: '—';
        $info['email']    = vkyc_decrypt($r['email'] ?? '') ?: '—';
        $info['phone']    = vkyc_decrypt($r['phone'] ?? '') ?: '—';
        $info['pan']      = vkyc_decrypt($r['pan'] ?? '') ?: '—';
        $info['gstin']    = vkyc_decrypt($r['gstin'] ?? '') ?: '—';
        $info['kyc']      = (string)($r['kycverification'] ?? '—');
    }
}
$checklist = (!empty($sess['checklist'])) ? json_decode(vkyc_decrypt($sess['checklist']), true) : [];

/* captures → local temp file paths for embedding */
$shots = [];
if ($c = $mysqli->prepare("SELECT path FROM vkyc_captures WHERE room_id=? ORDER BY id ASC")) {
    $c->bind_param('s', $room); $c->execute(); $rs = $c->get_result();
    while ($row = $rs->fetch_assoc()) {
        $p = (string)$row['path']; $local = null;
//         echo "<pre>";
// echo "PATH = ".$p."\n";
        if (stripos($p, 'http') === 0) {
            // $bin = @file_get_contents($p);
            // if ($bin !== false) { $tmp = sys_get_temp_dir() . '/vk_' . md5($p) . '.png'; @file_put_contents($tmp, $bin); $local = $tmp; }

            $ch = curl_init($p);

curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_SSL_VERIFYPEER => false,
    CURLOPT_TIMEOUT => 30,
    CURLOPT_USERAGENT => 'Mozilla/5.0',
    CURLOPT_HTTPHEADER => [
        'Accept: image/png,image/*,*/*'
    ]
]);

$bin = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

curl_close($ch);

if ($httpCode == 200 && $bin) {
    $tmp = sys_get_temp_dir() . '/vk_' . md5($p) . '.png';
    file_put_contents($tmp, $bin);
    $local = $tmp;
}

        } else {
            $fp = __DIR__ . '/../' . $p; if (is_file($fp)) $local = $fp;
        }
//         echo "HTTP=".$httpCode."<br>";
// echo "LOCAL=".$local."<br>";
        if ($local) $shots[] = $local;
    }
    $c->close();
}


// echo "<pre>";
// print_r($shots);
// exit;


function dtf($t){ return $t ? date('d M Y, h:i A', strtotime((string)$t)) : '—'; }
function durf($s){ if($s===null||$s==='') return '—'; $s=(int)$s; $m=intdiv($s,60); return ($m?$m.'m ':'').($s%60).'s'; }

require_once __DIR__ . '/../fpdf/fpdf.php';

class VKPDF extends FPDF {
    function Header() {
        $this->SetFillColor(11,18,32); $this->Rect(0,0,210,26,'F');
        $this->SetXY(12,8); $this->SetTextColor(255); $this->SetFont('Arial','B',15);
        $this->Cell(0,8,'Merchant Video KYC Report',0,1,'L');
        $this->SetXY(12,16); $this->SetFont('Arial','',9); $this->SetTextColor(180,190,210);
        $this->Cell(0,5,'iMoneyPG - Confidential verification record',0,1,'L');
        $this->Ln(14);
    }
    function Footer() {
        $this->SetY(-12); $this->SetFont('Arial','',8); $this->SetTextColor(150);
        $this->Cell(0,8,'Generated '.date('d M Y, h:i A').'  -  Page '.$this->PageNo(),0,0,'C');
    }
    function sec($t){ $this->Ln(3); $this->SetFont('Arial','B',10); $this->SetTextColor(37,99,235); $this->Cell(0,7,$t,0,1,'L');
        $this->SetDrawColor(225,230,240); $this->Line($this->GetX(),$this->GetY(),198,$this->GetY()); $this->Ln(1); }
    function kv($k,$v){ $this->SetFont('Arial','',10); $this->SetTextColor(110,120,140); $this->Cell(48,7,$k,0,0,'L');
        $this->SetTextColor(20,28,45); $this->SetFont('Arial','B',10); $this->MultiCell(0,7,$this->c($v),0,'L'); }
    function chk($label,$ok){
        $this->SetFont('Arial','B',12); $this->SetTextColor($ok?22:205,$ok?163:170,$ok?74:182);
        $this->Cell(6,7,chr(149),0,0,'L');
        $this->SetTextColor(40,50,70); $this->SetFont('Arial','',10); $this->Cell(118,7,$label,0,0,'L');
        $this->SetFont('Arial','B',10); if($ok){$this->SetTextColor(22,163,74);}else{$this->SetTextColor(150,160,172);}
        $this->Cell(0,7,$ok?'Yes':'No',0,1,'R'); }
    function c($s){ return iconv('UTF-8','ISO-8859-1//TRANSLIT',(string)$s); }
}

$pdf = new VKPDF(); $pdf->AliasNbPages(); $pdf->SetMargins(12,12,12); $pdf->AddPage();

/* status banner — one clean filled bar */
$dec = strtolower((string)($sess['decision'] ?? ''));
if ($dec==='approve'){ $pdf->SetFillColor(220,252,231); $pdf->SetTextColor(21,128,61); $bt='APPROVED'; }
elseif ($dec==='reject'){ $pdf->SetFillColor(254,226,226); $pdf->SetTextColor(185,28,28); $bt='REJECTED'; }
else { $pdf->SetFillColor(238,242,247); $pdf->SetTextColor(90,104,128); $bt=strtoupper((string)($sess['status']??'-')); }
$pdf->SetFont('Arial','B',11);
$pdf->Cell(120,12,'  Application #'.$pdf->c($appId),0,0,'L',true);
$pdf->Cell(0,12,$bt.'  ',0,1,'R',true);
$pdf->SetTextColor(0); $pdf->Ln(3);

$pdf->sec('Merchant & Application');
$pdf->kv('Business', $info['business']); $pdf->kv('Name', $info['name']);
$pdf->kv('Email', $info['email']); $pdf->kv('Phone', $info['phone']);
$pdf->kv('PAN', $info['pan']); $pdf->kv('GSTIN', $info['gstin']);
$pdf->kv('Application ID', $appId); $pdf->kv('KYC status', $info['kyc']);

$pdf->sec('Session');
$pdf->kv('Started', dtf($sess['created_at'])); $pdf->kv('Accepted', dtf($sess['accepted_at']));
$pdf->kv('Ended', dtf($sess['ended_at'])); $pdf->kv('Duration', durf($sess['duration_sec'] ?? null));

$pdf->sec('Verification checklist');
if (!is_array($checklist)) $checklist = [];
/* full panel field set — always shown, even if the agent left it blank */
$cl = $checklist;
$pdf->kv('Document shown',          ($cl['doc_type']   ?? '') !== '' ? $cl['doc_type']   : '-- not selected --');
$pdf->kv('Name on ID (as seen)',    ($cl['doc_name']   ?? '') !== '' ? $cl['doc_name']   : '-- not entered --');
$pdf->kv('Name in records',         ($cl['db_name']    ?? $info['name']));
$pdf->kv('ID / number (as seen)',   ($cl['doc_number'] ?? '') !== '' ? $cl['doc_number'] : '-- not entered --');
$pdf->kv('PAN in records',          ($cl['db_pan']     ?? $info['pan']));
$pdf->Ln(1);
$pdf->chk('Face matches the document photo', !empty($cl['face_match']));
$pdf->chk('Person is live & responsive',     !empty($cl['live_person']));
$pdf->chk('PAN matches our records',         !empty($cl['pan_match']));
$pdf->chk('Documents clear & valid',         !empty($cl['docs_clear']));
$pdf->Ln(1);
$pdf->kv('Address / extra notes',   ($cl['extra'] ?? '') !== '' ? $cl['extra'] : '-- none --');
/* any additional/custom checklist keys added later → auto-listed */
$known = ['doc_type','doc_name','db_name','doc_number','db_pan','db_gstin','face_match','live_person','pan_match','docs_clear','extra'];
foreach ($checklist as $k => $v) {
    if (in_array($k, $known, true)) continue;
    $lbl = ucwords(str_replace('_',' ', $k));
    if (is_bool($v)) $pdf->chk($lbl, $v); else { $vv = trim((string)$v); $pdf->kv($lbl, $vv !== '' ? $vv : '--'); }
}
if (!$checklist) { $pdf->Ln(1); $pdf->SetFont('Arial','I',9); $pdf->SetTextColor(150); $pdf->Cell(0,6,'(No decision was recorded for this session — checklist left blank.)',0,1); $pdf->SetTextColor(0); }

if (!empty($sess['decision_note'])) { $pdf->sec('Agent note'); $pdf->SetFont('Arial','',10); $pdf->SetTextColor(60); $pdf->MultiCell(0,6,$pdf->c($sess['decision_note']),0,'L'); }

$pdf->sec('Audit');
$pdf->kv('Started by', $sess['started_by'] ?? '—'); $pdf->kv('Decided by', $sess['decided_by'] ?? '—');

/* screenshots */
if ($shots) {
    $pdf->sec('Captured screenshots ('.count($shots).')');
    $x=12; $y=$pdf->GetY()+1; $w=58; $h=44; $gap=4; $col=0;
    foreach ($shots as $img) {
        if ($y+$h > 275) { $pdf->AddPage(); $y=$pdf->GetY(); $x=12; $col=0; }
        @$pdf->Image($img, $x, $y, $w, $h);
        $pdf->SetDrawColor(220); $pdf->Rect($x,$y,$w,$h);
        $col++; if ($col>=3){ $col=0; $x=12; $y+=$h+$gap; } else { $x+=$w+$gap; }
    }
}

$fnameBiz = preg_replace('/[^A-Za-z0-9]+/','_', $info['name']!=='—'?$info['name']:$info['business']);
$fname = 'Merchant_VKYC_Report_'.$appId.($fnameBiz?('_'.$fnameBiz):'').'.pdf';
$pdf->Output('D', $fname);
