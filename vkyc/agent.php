<?php
require_once __DIR__ . '/_guard.php';
$actor = vkyc_actor();
if (!$actor || $actor['type'] !== 'agent') vkyc_deny();

$room = trim((string)($_GET['room'] ?? ''));
$sess = vkyc_session($mysqli, $room);
if (!$sess) { header('Location: ../merchants-list.php'); exit; }
$appId = (string)$sess['application_id'];

$info = ['business'=>'','name'=>'','email'=>'','phone'=>'','pan'=>'','gstin'=>'','kyc'=>''];
if ($st = $mysqli->prepare("SELECT ba.businessname, ba.fullname, ba.pan, ba.gstin, ba.kycverification, mi.username, mi.email, mi.phone
                              FROM business_applications ba LEFT JOIN merchant_info mi ON mi.application_id = ba.id
                             WHERE ba.id = ? LIMIT 1")) {
    $st->bind_param('s', $appId); $st->execute();
    $r = $st->get_result()->fetch_assoc(); $st->close();
    if ($r) {
        $info['business'] = vkyc_decrypt($r['businessname'] ?? '');
        $info['name']     = vkyc_decrypt($r['fullname'] ?? '') ?: vkyc_decrypt($r['username'] ?? '');
        $info['email']    = vkyc_decrypt($r['email'] ?? '');
        $info['phone']    = vkyc_decrypt($r['phone'] ?? '');
        $info['pan']      = vkyc_decrypt($r['pan'] ?? '');
        $info['gstin']    = vkyc_decrypt($r['gstin'] ?? '');
        $info['kyc']      = (string)($r['kycverification'] ?? '');
    }
}
function ev($v){ return htmlspecialchars((string)$v, ENT_QUOTES); }

/* full application data + corrections + documents for the live side panel */
$VK     = vkyc_fetch_application($mysqli, $appId);
$VKDOCS = vkyc_fetch_documents($mysqli, $appId);
$VKCOR  = vkyc_get_corrections($mysqli, $appId);

/* reference photos for auto face-match → embedded as data URIs (same-origin, no CORS).
   sig1 = photograph (fallback Aadhaar), sig2 = signatory-2 photo (fallback Aadhaar). */
function vk_docurl_by(array $docs, string $key) { foreach ($docs as $d) { if (($d['key'] ?? '') === $key) return (string)$d['url']; } return ''; }
function vk_face_datauri(string $url): string {
    if ($url === '') return '';
    $ext = strtolower(pathinfo(parse_url($url, PHP_URL_PATH) ?: $url, PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg','jpeg','png'])) return '';   /* face-api needs an image, not PDF */
    $bin = false;
    if (stripos($url, 'http') === 0) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_FOLLOWLOCATION=>true, CURLOPT_SSL_VERIFYPEER=>false, CURLOPT_TIMEOUT=>15, CURLOPT_USERAGENT=>'Mozilla/5.0']);
        $r = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        if ($code == 200 && $r) $bin = $r;
    } else { $fp = __DIR__ . '/../' . ltrim($url, '/'); if (is_file($fp)) $bin = @file_get_contents($fp); }
    if ($bin === false || $bin === '') return '';
    $mime = ($ext === 'png') ? 'image/png' : 'image/jpeg';
    return 'data:' . $mime . ';base64,' . base64_encode($bin);
}
$faceRef1 = vk_face_datauri(vk_docurl_by($VKDOCS, 'photograph')); if ($faceRef1 === '') $faceRef1 = vk_face_datauri(vk_docurl_by($VKDOCS, 'aadhaarfile'));
$faceRef2 = vk_face_datauri(vk_docurl_by($VKDOCS, 'signatoryphotoadnfile')); if ($faceRef2 === '') $faceRef2 = vk_face_datauri(vk_docurl_by($VKDOCS, 'aadhaaradnfile'));

/* recording auto-stop limit (minutes) from Settings — default 10 */
$VK_REC_LIMIT_MIN = function_exists('setting') ? max(1, (int)setting('vkyc_rec_limit_min', '10')) : 10;
/* auto-end the call if it never connects within this many minutes — default 2 */
$VK_CONNECT_LIMIT_MIN = function_exists('setting') ? max(1, (int)setting('vkyc_connect_timeout_min', '2')) : 2;
/* editable correction field (DB value + input for the correct value) */
function vkcf($section, $field, $label, $dbVal, $cor) {
    $pre = isset($cor[$section][$field]['new']) ? (string)$cor[$section][$field]['new'] : '';
    $h  = '<div class="vk-cf"><label>' . ev($label) . '</label>';
    $h .= '<div class="dbv">DB: ' . ev($dbVal !== '' ? $dbVal : '—') . '</div>';
    $h .= '<input type="text" placeholder="Enter correct ' . ev(strtolower($label)) . '" data-section="' . ev($section) . '" data-field="' . ev($field) . '" data-db="' . ev($dbVal) . '" value="' . ev($pre) . '">';
    $h .= '</div>';
    return $h;
}
?>
<!DOCTYPE html><html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Video KYC — Agent</title>
<link href="https://cdn.jsdelivr.net/npm/boxicons@2.1.4/css/boxicons.min.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/@vladmandic/face-api/dist/face-api.js"></script>
<script src="https://cdn.jsdelivr.net/npm/tesseract.js@5/dist/tesseract.min.js"></script>
<style>
  *{box-sizing:border-box} body{margin:0;font-family:-apple-system,BlinkMacSystemFont,'Inter',sans-serif;background:#070c16;color:#e7ecf3;height:100vh;overflow:hidden;}
  .wrap{display:grid;grid-template-columns:1fr 372px;height:100vh;}
  /* stage */
  .stage{position:relative;background:#05080f;overflow:hidden;}
  #remote{width:100%;height:100%;object-fit:contain;background:#05080f;}
  #local{position:absolute;right:18px;top:18px;width:172px;height:118px;object-fit:cover;border-radius:14px;border:2px solid rgba(255,255,255,.18);box-shadow:0 12px 30px rgba(0,0,0,.55);background:#111;}
  .topbar{position:absolute;top:0;left:0;right:0;padding:16px 20px;background:linear-gradient(180deg,rgba(0,0,0,.6),transparent);display:flex;align-items:center;gap:10px;z-index:3;}
  .topbar .dot{width:9px;height:9px;border-radius:50%;background:#f59e0b;box-shadow:0 0 0 4px rgba(245,158,11,.18);} .topbar .dot.live{background:#22c55e;box-shadow:0 0 0 4px rgba(34,197,94,.18);animation:vkPulse 1.8s ease-in-out infinite;}
  @keyframes vkPulse{0%,100%{box-shadow:0 0 0 3px rgba(34,197,94,.35);}50%{box-shadow:0 0 0 9px rgba(34,197,94,0);}}
  .lockbar{position:absolute;top:58px;left:20px;right:20px;z-index:5;display:none;align-items:center;gap:9px;background:rgba(220,38,38,.92);color:#fff;font-size:12.5px;font-weight:700;padding:8px 13px;border-radius:11px;box-shadow:0 10px 30px rgba(0,0,0,.4);}
  .lockbar.show{display:flex;} .cbtn.round.locked{background:#b91c1c;}
  .topbar b{font-size:15px;font-weight:700;} .topbar .s{font-size:12px;color:#aeb9c9;}
  .recpill{margin-left:auto;display:none;align-items:center;gap:7px;background:rgba(220,38,38,.92);padding:5px 13px;border-radius:99px;font-size:12px;font-weight:800;}
  .recpill.on{display:inline-flex;} .recpill .rd{width:9px;height:9px;border-radius:50%;background:#fff;animation:rb 1s infinite;} @keyframes rb{50%{opacity:.25}}
  /* control dock */
  .dock{position:absolute;left:50%;bottom:24px;transform:translateX(-50%);display:flex;align-items:center;gap:12px;background:rgba(12,18,30,.72);backdrop-filter:blur(16px);border:1px solid rgba(255,255,255,.1);padding:11px 14px;border-radius:60px;z-index:4;box-shadow:0 18px 50px rgba(0,0,0,.5);}
  .cbtn{height:50px;border-radius:30px;border:none;cursor:pointer;display:inline-flex;align-items:center;gap:8px;font-size:13.5px;font-weight:700;color:#fff;padding:0 18px;transition:.15s;background:rgba(255,255,255,.1);}
  .cbtn:hover{background:rgba(255,255,255,.2);}
  .cbtn.round{width:50px;padding:0;justify-content:center;font-size:21px;}
  .cbtn.off{background:#475569;}
  .cbtn.cap{background:linear-gradient(135deg,#0ea5e9,#0284c7);} .cbtn.cap:hover{filter:brightness(1.08);}
  .cbtn.rec{background:linear-gradient(135deg,#ef4444,#dc2626);} .cbtn.rec.recording{background:#1f2937;border:1px solid #ef4444;color:#fca5a5;}
  .cbtn.end{background:linear-gradient(135deg,#ef4444,#b91c1c);}
  /* side */
  .side{background:#0c1424;border-left:1px solid #1a2741;display:flex;flex-direction:column;height:100vh;}
  .side .scroll{flex:1;overflow-y:auto;padding:16px 18px 90px;}
  .statwrap{display:flex;gap:8px;margin-bottom:14px;}
  .stat{flex:1;display:flex;align-items:center;gap:8px;background:#0a1322;border:1px solid #1a2741;border-radius:11px;padding:9px 11px;font-size:11.5px;font-weight:600;}
  .stat .ico{width:8px;height:8px;border-radius:50%;background:#64748b;flex:0 0 auto;}
  .stat.ok .ico{background:#22c55e;} .stat.warn .ico{background:#f59e0b;} .stat.busy .ico{background:#0ea5e9;animation:rb 1s infinite;} .stat.err .ico{background:#ef4444;}
  .stat .tx{color:#cdd6e4;}
  h3.sec{font-size:11.5px;text-transform:uppercase;letter-spacing:.6px;color:#7e8aa0;margin:18px 0 10px;display:flex;align-items:center;gap:7px;}
  h3.sec:first-child{margin-top:0;}
  .kv{display:flex;justify-content:space-between;gap:10px;padding:7px 0;border-bottom:1px solid #14203a;font-size:12.5px;}
  .kv .k{color:#7e8aa0;} .kv .v{font-weight:600;text-align:right;word-break:break-word;}
  /* captures */
  .caps{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;}
  .cap-tile{position:relative;aspect-ratio:1;border-radius:10px;overflow:hidden;border:1px solid #1a2741;background:#0a1322;cursor:pointer;}
  .cap-tile img{width:100%;height:100%;object-fit:cover;}
  .cap-tile .ov{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;font-size:20px;}
  .cap-tile .ov.busy{background:rgba(2,6,23,.55);color:#fff;} .cap-tile .ov.ok{background:rgba(22,163,74,.0);color:#22c55e;top:auto;bottom:4px;right:4px;inset:auto;} .cap-tile .ov.err{background:rgba(220,38,38,.4);color:#fff;}
  .caps-empty{grid-column:1/-1;color:#64748b;font-size:12px;padding:8px 0;}
  /* face-match card */
  .vk-face{background:#0a1322;border:1px solid #1f3357;border-radius:12px;padding:11px 12px;margin:6px 0;}
  .vk-face-top{display:flex;gap:10px;align-items:center;}
  .vk-face-ic{width:34px;height:34px;flex:0 0 auto;border-radius:9px;background:#1e293b;color:#94a3b8;display:grid;place-items:center;font-size:19px;}
  .vk-face.ok .vk-face-ic{background:linear-gradient(135deg,#16a34a,#15803d);color:#fff;} .vk-face.no .vk-face-ic{background:linear-gradient(135deg,#ef4444,#b91c1c);color:#fff;} .vk-face.busy .vk-face-ic{background:#1e3a5f;color:#5eead4;}
  .vk-face-t{font-size:9.5px;font-weight:800;text-transform:uppercase;letter-spacing:.5px;color:#7e8aa0;}
  .vk-face-v{font-size:12.5px;font-weight:700;margin-top:2px;color:#e7ecf3;}
  .vk-face.ok .vk-face-v{color:#4ade80;} .vk-face.no .vk-face-v{color:#fca5a5;}
  .vk-face-imgs{display:flex;gap:8px;margin-top:10px;}
  .vk-fi{flex:1;text-align:center;} .vk-fi img{width:100%;height:84px;object-fit:cover;border-radius:8px;border:1px solid #233351;background:#111;}
  .vk-fi span{display:block;font-size:9.5px;color:#7e8aa0;font-weight:700;margin-top:3px;}
  .vk-face-save{font-size:10.5px;font-weight:700;margin-top:7px;}
  /* OCR card */
  .vk-ocr{background:#0a1322;border:1px solid #1f3357;border-radius:12px;padding:11px 12px;margin:6px 0;}
  .vk-ocr-t{font-size:11px;font-weight:800;text-transform:uppercase;letter-spacing:.5px;color:#7e8aa0;display:flex;align-items:center;gap:6px;}
  .vk-ocr-src{font-size:11px;color:#7e8aa0;margin-top:8px;display:flex;align-items:center;gap:6px;}
  .vk-ocr-src button{background:#0e1b30;border:1px solid #233351;color:#cdd6e4;border-radius:7px;padding:4px 10px;font-size:11px;font-weight:700;cursor:pointer;}
  .vk-ocr-src button.on{background:#0ea5e9;border-color:#0ea5e9;color:#fff;}
  .vk-ocr-btns{display:flex;gap:6px;margin-top:9px;flex-wrap:wrap;}
  .vk-ocr-btns button{flex:1;min-width:74px;background:linear-gradient(135deg,#1d4ed8,#1e40af);border:none;color:#fff;border-radius:8px;padding:8px 6px;font-size:11.5px;font-weight:700;cursor:pointer;}
  .vk-ocr-btns button:disabled{opacity:.5;cursor:not-allowed;}
  .vk-ocr-out{margin-top:10px;}
  .vk-ocr-msg{font-size:11.5px;color:#8b97ab;} .vk-ocr-msg.err{color:#fca5a5;}
  .vk-ocr-row{display:flex;align-items:center;gap:6px;font-size:12px;padding:5px 0;border-bottom:1px solid #14203a;flex-wrap:wrap;}
  .vk-ocr-row span{color:#7e8aa0;min-width:78px;} .vk-ocr-row b{color:#e7ecf3;font-weight:800;} .vk-ocr-row i{font-style:normal;font-size:10.5px;font-weight:700;color:#94a3b8;}
  .vk-ocr-row i.mok{color:#4ade80;} .vk-ocr-row i.mno{color:#fca5a5;}
  .vk-ocr-raw{margin-top:7px;} .vk-ocr-raw summary{font-size:10.5px;color:#7e8aa0;cursor:pointer;} .vk-ocr-raw pre{white-space:pre-wrap;font-size:10px;color:#9fb0c7;background:#0e1b30;border-radius:7px;padding:7px;margin-top:5px;max-height:90px;overflow:auto;}
  /* merchant join-location card */
  .vk-loc{display:flex;gap:10px;align-items:flex-start;background:#0a1322;border:1px solid #1f3357;border-radius:12px;padding:11px 12px;margin:4px 0 6px;}
  .vk-loc-ic{width:32px;height:32px;flex:0 0 auto;border-radius:9px;background:linear-gradient(135deg,#0ea5e9,#2563eb);color:#fff;display:grid;place-items:center;font-size:17px;}
  .vk-loc-t{font-size:9.5px;font-weight:800;text-transform:uppercase;letter-spacing:.5px;color:#7e8aa0;}
  .vk-loc-v{font-size:12px;margin-top:2px;line-height:1.4;word-break:break-word;}
  /* live correction fields + data rows */
  .vk-cf{margin:9px 0;} .vk-cf label{display:block;font-size:10px;color:#7e8aa0;font-weight:700;text-transform:uppercase;letter-spacing:.4px;margin-bottom:3px;}
  .vk-cf .dbv{font-size:11.5px;color:#cdd6e4;font-weight:600;margin-bottom:5px;word-break:break-word;}
  .vk-cf input{width:100%;background:#0a1322;border:1px solid #233351;border-radius:8px;color:#e7ecf3;font-size:12.5px;padding:8px 10px;font-family:inherit;outline:none;}
  .vk-cf input:focus{border-color:#0ea5e9;box-shadow:0 0 0 3px rgba(14,165,233,.16);}
  .vk-save{width:100%;border:none;border-radius:9px;padding:10px;font-weight:800;font-size:12.5px;cursor:pointer;background:linear-gradient(135deg,#0ea5e9,#0284c7);color:#fff;margin-top:6px;}
  .vk-save:disabled{opacity:.5;cursor:not-allowed;} .vk-savemsg{font-size:11px;font-weight:700;margin-top:6px;min-height:13px;} .vk-savemsg.ok{color:#4ade80;} .vk-savemsg.err{color:#fca5a5;}
  .vk-docs{display:grid;grid-template-columns:repeat(3,1fr);gap:7px;margin-top:4px;}
  .vk-doc{position:relative;aspect-ratio:1;border-radius:9px;overflow:hidden;border:1px solid #1a2741;background:#0a1322;cursor:pointer;display:flex;align-items:center;justify-content:center;}
  .vk-doc img{width:100%;height:100%;object-fit:cover;} .vk-doc .pic{font-size:22px;color:#ef4444;} .vk-doc .dl{position:absolute;left:0;right:0;bottom:0;background:rgba(2,6,23,.78);color:#cdd6e4;font-size:8px;font-weight:700;padding:2px 3px;line-height:1.2;}
  .vk-docs-empty{grid-column:1/-1;color:#64748b;font-size:12px;}
  /* checklist */
  .fi{margin:11px 0;} .fi label{display:block;font-size:10.5px;color:#7e8aa0;font-weight:700;text-transform:uppercase;letter-spacing:.4px;margin-bottom:5px;}
  .fi input[type=text],.fi select,.fi textarea{width:100%;background:#0a1322;border:1px solid #233351;border-radius:9px;color:#e7ecf3;font-size:13px;padding:9px 11px;font-family:inherit;outline:none;}
  .fi input:focus,.fi select:focus,.fi textarea:focus{border-color:#0ea5e9;box-shadow:0 0 0 3px rgba(14,165,233,.16);}
  .fi .hint{font-size:10.5px;color:#5eead4;margin-top:4px;}
  .checks{display:grid;gap:8px;margin:12px 0;}
  .checks label{display:flex;align-items:center;gap:9px;font-size:12.5px;color:#cdd6e4;cursor:pointer;background:#0a1322;border:1px solid #1a2741;border-radius:9px;padding:9px 11px;}
  .checks input{width:17px;height:17px;accent-color:#16a34a;}
  /* sticky decision footer */
  .decide{flex:0 0 auto;border-top:1px solid #1a2741;background:#0c1424;padding:14px 18px;}
  .decide textarea{width:100%;background:#0a1322;border:1px solid #233351;border-radius:9px;color:#e7ecf3;font-size:12.5px;padding:9px;min-height:46px;font-family:inherit;margin-bottom:10px;}
  .drow{display:flex;gap:9px;}
  .btn{flex:1;border:none;border-radius:10px;padding:12px;font-weight:800;font-size:13.5px;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;gap:6px;}
  .btn-ok{background:linear-gradient(135deg,#16a34a,#15803d);color:#fff;} .btn-no{background:linear-gradient(135deg,#ef4444,#dc2626);color:#fff;} .btn:disabled{opacity:.5;cursor:not-allowed;}
  .decMsg{font-size:12px;margin-top:9px;font-weight:600;min-height:14px;} .decMsg.ok{color:#4ade80;} .decMsg.err{color:#fca5a5;}
  /* in-call chat */
  .vchat{position:absolute;left:18px;bottom:96px;width:300px;max-width:40vw;background:rgba(10,16,30,.86);backdrop-filter:blur(12px);border:1px solid #233351;border-radius:14px;display:none;flex-direction:column;overflow:hidden;z-index:4;}
  .vchat.show{display:flex;} .vchat .body{max-height:200px;overflow-y:auto;padding:11px;display:flex;flex-direction:column;gap:6px;}
  .vchat .m{font-size:12.5px;padding:7px 11px;border-radius:12px;max-width:86%;}
  .vchat .m.me{align-self:flex-end;background:#1d4ed8;color:#fff;} .vchat .m.them{align-self:flex-start;background:#1f2a44;color:#e7ecf3;}
  .vchat .in{display:flex;border-top:1px solid #233351;} .vchat .in input{flex:1;background:transparent;border:none;color:#fff;font-size:13px;padding:10px 12px;outline:none;} .vchat .in button{border:none;background:#1d4ed8;color:#fff;padding:0 15px;cursor:pointer;}
  #lb{position:fixed;inset:0;background:rgba(0,0,0,.92);z-index:9999;display:none;align-items:center;justify-content:center;padding:24px;cursor:zoom-out;} #lb.show{display:flex;} #lb img{max-width:94vw;max-height:94vh;border-radius:10px;}
  /* end-of-call modal — light / glassy */
  #vkEnd{position:fixed;inset:0;background:rgba(15,23,42,.28);backdrop-filter:blur(10px) saturate(140%);-webkit-backdrop-filter:blur(10px) saturate(140%);z-index:12000;display:none;align-items:center;justify-content:center;padding:20px;}
  #vkEnd.show{display:flex;animation:vkeFade .3s ease;}
  @keyframes vkeFade{from{opacity:0}to{opacity:1}}
  .vke-card{width:420px;max-width:94vw;background:#ffffff;border:1px solid rgba(15,23,42,.06);border-radius:24px;padding:32px 26px 24px;text-align:center;box-shadow:0 30px 90px rgba(15,23,42,.28);animation:vkePop .42s cubic-bezier(.2,.8,.25,1);}
  @keyframes vkePop{0%{transform:scale(.92) translateY(12px);opacity:0}100%{transform:scale(1) translateY(0);opacity:1}}
  .vke-ic{position:relative;width:80px;height:80px;margin:0 auto 16px;border-radius:50%;background:linear-gradient(135deg,#22c55e,#16a34a);display:grid;place-items:center;color:#fff;font-size:44px;box-shadow:0 14px 34px rgba(22,163,74,.35);}
  .vke-ic.busy{background:linear-gradient(135deg,#38bdf8,#2563eb);box-shadow:0 14px 34px rgba(37,99,235,.32);} .vke-ic.err{background:linear-gradient(135deg,#f87171,#dc2626);box-shadow:0 14px 34px rgba(220,38,38,.32);}
  .vke-ic i{position:relative;z-index:2;animation:vkePopIn .5s .12s both cubic-bezier(.2,.8,.25,1);}
  @keyframes vkePopIn{0%{transform:scale(0);opacity:0}100%{transform:scale(1);opacity:1}}
  .vke-ring{position:absolute;inset:-7px;border-radius:50%;border:3px solid rgba(37,99,235,.25);opacity:0;animation:vkeRing 1.7s ease-out infinite;}
  @keyframes vkeRing{0%{transform:scale(.82);opacity:.55}100%{transform:scale(1.5);opacity:0}}
  .vke-ic.busy .vke-ring{animation:vkeSpin 1s linear infinite;border-color:rgba(37,99,235,.25);border-top-color:#2563eb;opacity:1;}
  @keyframes vkeSpin{to{transform:rotate(360deg)}}
  .vke-title{font-size:20px;font-weight:800;color:#0f172a;letter-spacing:-.3px;}
  .vke-sub{font-size:13px;color:#64748b;margin-top:5px;}
  .vke-steps{display:flex;gap:14px;justify-content:center;margin:20px 0 12px;}
  .vke-step{font-size:11.5px;font-weight:700;color:#94a3b8;display:flex;align-items:center;gap:6px;}
  .vke-step .vke-dot{width:9px;height:9px;border-radius:50%;background:#dbe1ea;}
  .vke-step.done{color:#15803d;} .vke-step.done .vke-dot{background:#22c55e;box-shadow:0 0 0 3px rgba(34,197,94,.18);}
  .vke-step.busy{color:#2563eb;} .vke-step.busy .vke-dot{background:#2563eb;animation:vkeBlink 1s infinite;}
  @keyframes vkeBlink{50%{opacity:.3}}
  .vke-bar{height:9px;border-radius:99px;background:#eef1f6;overflow:hidden;margin:6px 0 12px;}
  .vke-bar-fill{height:100%;width:0;border-radius:99px;background:linear-gradient(90deg,#38bdf8,#22c55e);transition:width .4s ease;}
  .vke-status{font-size:12.5px;color:#475569;min-height:16px;font-weight:600;}
  .vke-note{margin-top:14px;font-size:11.5px;color:#94a3b8;font-weight:600;}
  #shareModal{position:fixed;inset:0;background:rgba(2,6,15,.72);backdrop-filter:blur(5px);z-index:10000;display:none;align-items:center;justify-content:center;padding:20px;}
  #shareModal.show{display:flex;}
  .sm-card{width:480px;max-width:94vw;background:#0c1424;border:1px solid #233351;border-radius:16px;padding:20px 22px;box-shadow:0 30px 80px rgba(0,0,0,.6);}
  .sm-hd{display:flex;align-items:center;gap:9px;font-size:16px;font-weight:800;color:#e7ecf3;}
  .sm-hd i{font-size:20px;color:#0ea5e9;} .sm-x{margin-left:auto;background:rgba(255,255,255,.08);border:none;color:#aeb9c9;width:30px;height:30px;border-radius:50%;font-size:18px;cursor:pointer;}
  .sm-sub{font-size:12.5px;color:#8b97ab;margin:9px 0 14px;line-height:1.45;}
  .sm-row{display:flex;gap:8px;}
  .sm-row input{flex:1;background:#0a1322;border:1px solid #233351;border-radius:10px;color:#e7ecf3;font-size:12.5px;padding:11px 12px;outline:none;}
  .sm-row button{border:none;border-radius:10px;background:linear-gradient(135deg,#0ea5e9,#0284c7);color:#fff;font-weight:800;font-size:13px;padding:0 18px;cursor:pointer;}
  .sm-msg{font-size:12px;font-weight:700;color:#4ade80;min-height:15px;margin-top:9px;}
  .sm-actions{margin-top:6px;} .sm-wa{display:inline-flex;align-items:center;gap:7px;background:#1f3a2a;border:1px solid #25543a;color:#4ade80;text-decoration:none;font-weight:700;font-size:13px;padding:9px 14px;border-radius:10px;} .sm-wa i{font-size:18px;}
  @media(max-width:980px){.wrap{grid-template-columns:1fr;} .side{height:auto;}}
</style></head><body>
<div class="wrap">
  <div class="stage">
    <video id="remote" autoplay playsinline></video>
    <video id="local" autoplay playsinline muted></video>
    <div class="topbar"><span class="dot" id="dot"></span><b>Video KYC</b><span class="s" id="state">Waiting for merchant…</span>
      <span class="recpill" id="recPill"><span class="rd"></span> REC <span id="recTime">0:00</span></span></div>
    <div class="lockbar" id="lockBar"><i class='bx bxs-lock'></i> <span id="lockTx">Locked</span></div>
    <div class="vchat" id="vchat"><div class="body" id="vchatBody"></div>
      <div class="in"><input id="vchatInput" placeholder="Message merchant…"><button id="vchatSend"><i class='bx bx-send'></i></button></div></div>
    <div class="dock">
      <button class="cbtn cap" id="capBtn"><i class='bx bx-camera'></i> Capture</button>
      <button class="cbtn rec" id="recBtn"><i class='bx bx-circle'></i> Record</button>
      <button class="cbtn round" id="chatBtn" title="Chat"><i class='bx bx-message-rounded'></i></button>
      <button class="cbtn round" id="micBtn" title="Mute"><i class='bx bxs-microphone'></i></button>
      <button class="cbtn round" id="camBtn" title="Camera"><i class='bx bxs-video'></i></button>
      <button class="cbtn round" id="shareBtn" title="Copy merchant join link"><i class='bx bx-share-alt'></i></button>
      <button class="cbtn round" id="lockBtn" title="Lock session"><i class='bx bx-lock-open-alt'></i></button>
      <button class="cbtn end" id="endBtn"><i class='bx bx-phone-off'></i> End</button>
    </div>
  </div>

  <div class="side">
    <div class="scroll">
      <div class="statwrap">
        <div class="stat" id="connStat"><span class="ico"></span><span class="tx">Connecting…</span></div>
        <div class="stat" id="recStat"><span class="ico"></span><span class="tx">Not recording</span></div>
      </div>

      <div class="vk-loc" id="vkLocCard"><div class="vk-loc-ic"><i class='bx bx-map'></i></div><div class="vk-loc-b"><div class="vk-loc-t">Merchant join location</div><div class="vk-loc-v" id="vkMloc">Waiting for merchant…</div></div></div>

      <h3 class="sec"><i class='bx bx-images'></i> Captures <span id="capCount" style="color:#5eead4;font-weight:700;"></span></h3>
      <div class="caps" id="caps"><div class="caps-empty">No screenshots yet — click <b>Capture</b> during the call.</div></div>

      <div class="vk-face" id="vkFaceCard"><div class="vk-face-top"><div class="vk-face-ic" id="vkFaceIc"><i class='bx bx-face'></i></div><div class="vk-face-b"><div class="vk-face-t">Face match</div><div class="vk-face-v" id="vkFaceV">Loading face model…</div></div></div><div class="vk-face-imgs" id="vkFaceImgs" style="display:none;"></div><div class="vk-face-save" id="vkFaceSave" style="display:none;"></div></div>

      <div class="vk-ocr">
        <div class="vk-ocr-t"><i class='bx bx-scan'></i> ID OCR &amp; cross-check</div>
        <div class="vk-ocr-src">Source: <button type="button" data-src="uploaded" class="on">Uploaded</button><button type="button" data-src="live">Live cam</button></div>
        <div class="vk-ocr-btns">
          <button type="button" data-ocr="pan">PAN</button>
          <button type="button" data-ocr="bpan">Business PAN</button>
          <button type="button" data-ocr="aadhaar">Aadhaar</button>
        </div>
        <div class="vk-ocr-out" id="vkOcrOut"><div class="vk-ocr-msg">Pick a source &amp; tap a document to scan.</div></div>
      </div>

      <h3 class="sec"><i class='bx bx-id-card'></i> Merchant &amp; Application</h3>
      <div class="kv"><span class="k">Application</span><span class="v">#<?= ev($appId) ?></span></div>
      <div class="kv"><span class="k">Business</span><span class="v"><?= ev($info['business'] ?: '—') ?></span></div>
      <div class="kv"><span class="k">Name</span><span class="v"><?= ev($info['name'] ?: '—') ?></span></div>
      <div class="kv"><span class="k">Email</span><span class="v"><?= ev($info['email'] ?: '—') ?></span></div>
      <div class="kv"><span class="k">Phone</span><span class="v"><?= ev($info['phone'] ?: '—') ?></span></div>
      <div class="kv"><span class="k">PAN</span><span class="v"><?= ev($info['pan'] ?: '—') ?></span></div>
      <div class="kv"><span class="k">GSTIN</span><span class="v"><?= ev($info['gstin'] ?: '—') ?></span></div>
      <div class="kv"><span class="k">KYC</span><span class="v" id="kycVal"><?= ev($info['kyc'] ?: '—') ?></span></div>

      <h3 class="sec"><i class='bx bx-buildings'></i> Business info</h3>
      <div class="kv"><span class="k">Business</span><span class="v"><?= ev($VK['business']['businessname'] ?: '—') ?></span></div>
      <?= vkcf('business','pan','PAN',$VK['business']['pan'],$VKCOR) ?>
      <?= vkcf('business','gstin','GSTIN',$VK['business']['gstin'],$VKCOR) ?>

      <h3 class="sec"><i class='bx bx-user'></i> Signatory 1</h3>
      <?= vkcf('sig1','name','Name',$VK['sig1']['name'],$VKCOR) ?>
      <?= vkcf('sig1','dob','DOB',$VK['sig1']['dob'],$VKCOR) ?>
      <?= vkcf('sig1','address','Address',$VK['sig1']['address'],$VKCOR) ?>
      <?= vkcf('sig1','pan','PAN',$VK['sig1']['pan'],$VKCOR) ?>
      <?= vkcf('sig1','aadhaar','Aadhaar number',$VK['sig1']['aadhaar'],$VKCOR) ?>

      <h3 class="sec"><i class='bx bx-user-plus'></i> Signatory 2</h3>
      <?= vkcf('sig2','name','Name',$VK['sig2']['name'],$VKCOR) ?>
      <?= vkcf('sig2','dob','DOB',$VK['sig2']['dob'],$VKCOR) ?>
      <?= vkcf('sig2','address','Address',$VK['sig2']['address'],$VKCOR) ?>
      <?= vkcf('sig2','pan','PAN',$VK['sig2']['pan'],$VKCOR) ?>
      <?= vkcf('sig2','aadhaar','Aadhaar number',$VK['sig2']['aadhaar'],$VKCOR) ?>

      <h3 class="sec"><i class='bx bx-bank'></i> Bank account</h3>
      <div class="kv"><span class="k">Account name</span><span class="v"><?= ev($VK['bank']['accountname'] ?: '—') ?></span></div>
      <div class="kv"><span class="k">Account no.</span><span class="v"><?= ev($VK['bank']['accountnumber'] ?: '—') ?></span></div>
      <div class="kv"><span class="k">Bank / Branch</span><span class="v"><?= ev(trim(($VK['bank']['bankname'] ?: '—').($VK['bank']['branchname'] ? ' · '.$VK['bank']['branchname'] : ''))) ?></span></div>
      <div class="kv"><span class="k">IFSC</span><span class="v"><?= ev($VK['bank']['ifsccode'] ?: '—') ?></span></div>
      <div class="kv"><span class="k">Type</span><span class="v"><?= ev($VK['bank']['accounttype'] ?: '—') ?></span></div>
      <div class="kv"><span class="k">Bank status</span><span class="v" style="color:#4ade80"><?= ev($VK['bank']['status'] ?: '—') ?></span></div>

      <h3 class="sec"><i class='bx bx-check-shield'></i> Final submission</h3>
      <div class="kv"><span class="k">Submitted</span><span class="v"><?= $VK['final']['submitted'] ? 'Yes' : 'No' ?></span></div>
      <div class="kv"><span class="k">Status</span><span class="v"><?= ev($VK['final']['status'] ?: '—') ?></span></div>
      <div class="kv"><span class="k">Documents</span><span class="v"><?= ev($VK['final']['docverify'] ?: '—') ?></span></div>
      <?= vkcf('location','place','Place value',$VK['final']['place'],$VKCOR) ?>

      <div class="vk-savemsg" id="vkSaveMsg" style="color:#7e8aa0;font-weight:600;">Edits auto-save · stored separately</div>

      <h3 class="sec"><i class='bx bx-folder'></i> Provided documents <span style="color:#5eead4;font-weight:700;"><?= count($VKDOCS) ? '('.count($VKDOCS).')' : '' ?></span></h3>
      <div class="vk-docs" id="vkDocs">
        <?php if ($VKDOCS): foreach ($VKDOCS as $doc): ?>
          <div class="vk-doc" data-u="<?= ev($doc['url']) ?>" data-t="<?= ev($doc['type']) ?>">
            <?php if ($doc['type']==='image'): ?><img src="<?= ev($doc['url']) ?>" onerror="this.style.display='none'"><?php elseif ($doc['type']==='pdf'): ?><i class='bx bxs-file-pdf pic'></i><?php else: ?><i class='bx bxs-file pic' style="color:#94a3b8"></i><?php endif; ?>
            <div class="dl"><?= ev($doc['label']) ?></div>
          </div>
        <?php endforeach; else: ?><div class="vk-docs-empty">No documents found.</div><?php endif; ?>
      </div>

      <h3 class="sec"><i class='bx bx-list-check'></i> Verification checklist</h3>
      <div class="fi"><label>ID document shown</label>
        <select id="ckDocType"><option value="">-- select --</option><option>Aadhaar Card</option><option>PAN Card</option><option>Passport</option><option>Driving License</option><option>Voter ID</option></select></div>
      <div class="fi"><label>Name on document (as seen)</label><input type="text" id="ckDocName" placeholder="Type the name shown on the ID"><div class="hint">In records: <?= ev($info['name'] ?: '—') ?></div></div>
      <div class="fi"><label>ID / document number (as seen)</label><input type="text" id="ckDocNo" placeholder="e.g. Aadhaar last 4 / PAN"><div class="hint">PAN in records: <?= ev($info['pan'] ?: '—') ?></div></div>
      <div class="checks">
        <label><input type="checkbox" id="ckFace"> Face matches the document photo</label>
        <label><input type="checkbox" id="ckLive"> Person is live &amp; responsive</label>
        <label><input type="checkbox" id="ckPan"> PAN matches our records</label>
        <label><input type="checkbox" id="ckDocsClear"> Documents clear &amp; valid</label>
      </div>
      <div class="fi"><label>Address / extra notes</label><input type="text" id="ckExtra" placeholder="Optional"></div>
    </div>
    <div class="decide">
      <textarea id="note" placeholder="Verification note (optional)"></textarea>
      <div class="drow"><button class="btn btn-ok" id="approveBtn"><i class='bx bx-check'></i> Approve</button><button class="btn btn-no" id="rejectBtn"><i class='bx bx-x'></i> Reject</button></div>
      <div class="decMsg" id="decMsg"></div>
    </div>
  </div>
</div>
<div id="lb"><img src="" alt=""></div>
<div id="shareModal"><div class="sm-card">
  <div class="sm-hd"><i class='bx bx-share-alt'></i> Share with merchant<button class="sm-x" id="smClose">&times;</button></div>
  <div class="sm-sub">Send this link to the merchant. They open it and the video starts — no login needed.</div>
  <div class="sm-row"><input type="text" id="smUrl" readonly><button id="smCopy">Copy</button></div>
  <div class="sm-msg" id="smMsg"></div>
  <div class="sm-actions"><a id="smWa" target="_blank" rel="noopener" class="sm-wa"><i class='bx bxl-whatsapp'></i> WhatsApp</a></div>
</div></div>

<div id="vkEnd"><div class="vke-card">
  <div class="vke-ic" id="vkeIc"><div class="vke-ring"></div><i class='bx bx-check' id="vkeIcon"></i></div>
  <div class="vke-title" id="vkeTitle">Video KYC completed</div>
  <div class="vke-sub" id="vkeSub">Finalizing the session…</div>
  <div class="vke-steps">
    <div class="vke-step" id="vkeStepLocal"><span class="vke-dot"></span> Saved on server</div>
    <div class="vke-step" id="vkeStepCloud"><span class="vke-dot"></span> Uploaded to cloud</div>
  </div>
  <div class="vke-bar"><div class="vke-bar-fill" id="vkeBar"></div></div>
  <div class="vke-status" id="vkeStatus">Preparing recording…</div>
  <div class="vke-note" id="vkeNote">Please wait — do not close this window.</div>
</div></div>
<script src="assets/vkyc.js"></script>
<script>
  var ROOM = <?= json_encode($room) ?>, micOn=true, camOn=true, recording=false, recT=null, recSec=0, capN=0, ended=false;
  var REC_LIMIT_SEC = <?= (int)$VK_REC_LIMIT_MIN ?> * 60;   /* auto-stop & save recording at this limit */
  var CONNECT_LIMIT_SEC = <?= (int)$VK_CONNECT_LIMIT_MIN ?> * 60;   /* auto-end if never connected within this */
  function api(url,data){ var fd=new FormData(); fd.append('room',ROOM); Object.keys(data||{}).forEach(k=>fd.append(k,data[k])); return fetch(url,{method:'POST',body:fd,credentials:'same-origin'}).then(r=>r.json()); }
  function setStat(el,cls,tx){ el.className='stat '+cls; el.querySelector('.tx').textContent=tx; }
  var connStat=document.getElementById('connStat'), recStat=document.getElementById('recStat');

  function addChat(o){ var b=document.getElementById('vchatBody'); var d=document.createElement('div'); d.className='m '+(o.mine?'me':'them'); d.textContent=o.text; b.appendChild(d); b.scrollTop=b.scrollHeight; if(!o.mine) document.getElementById('vchat').classList.add('show'); }

  var ctrl = startVKYC({
    room:ROOM, role:'agent', isInitiator:false,
    localVideo:document.getElementById('local'), remoteVideo:document.getElementById('remote'),
    onChat:addChat,
    onState:function(st,msg){
      var s=document.getElementById('state'), dot=document.getElementById('dot');
      if(st==='connected'){ s.textContent='Live — connected'; dot.classList.add('live'); setStat(connStat,'ok','Connected'); window.vkLive=true;
        if(connectWatch){ clearTimeout(connectWatch); connectWatch=null; }   /* connected in time → cancel the no-connect auto-end */
        setTimeout(function(){ if(!recording && !ended) startRec(); }, 1000); }   /* auto-record the whole call */
      else if(st==='waiting'){ s.textContent='Waiting for merchant…'; setStat(connStat,'warn','Waiting…'); }
      else if(st==='error'){ s.textContent=msg||'Camera/mic blocked'; setStat(connStat,'err','Camera/mic blocked'); }
      else if(st==='reconnecting'){ s.textContent='Reconnecting…'; dot.classList.remove('live'); setStat(connStat,'warn','Reconnecting…'); }
      else if(st==='ended'){ onEnded(msg); }
    }
  });

  /* ---- no-connect auto-end: if the merchant never joins / media never connects
     within CONNECT_LIMIT_SEC, end the VKYC automatically (status=ended + bye). ---- */
  var connectWatch = (CONNECT_LIMIT_SEC>0) ? setTimeout(function(){
    connectWatch=null;
    if(ended || window.vkLive) return;   /* already connected or ended → nothing to do */
    document.getElementById('state').textContent='No answer — ending call';
    setStat(connStat,'err','No answer — auto-ended');
    api('status.php',{action:'end'}).catch(function(){});
    onEnded('noanswer');
  }, CONNECT_LIMIT_SEC*1000) : null;

  /* ---- capture ---- */
  function doCapture(){
    var img=ctrl.capture(); if(!img){ flashStat(recStat,'err','No video frame yet'); return; }
    var caps=document.getElementById('caps'); var e=caps.querySelector('.caps-empty'); if(e) e.remove();
    var tile=document.createElement('div'); tile.className='cap-tile';
    tile.innerHTML='<img src="'+img+'"><div class="ov busy"><i class="bx bx-loader-alt bx-spin"></i></div>'; caps.prepend(tile);
    api('capture.php',{image:img}).then(function(j){
      var ov=tile.querySelector('.ov');
      if(j&&j.ok){ tile.querySelector('img').src=j.url; ov.className='ov ok'; ov.innerHTML='<i class="bx bxs-check-circle"></i>'; tile.dataset.u=j.url; tile.onclick=function(){ var lb=document.getElementById('lb'); lb.querySelector('img').src=j.url; lb.classList.add('show'); }; capN++; document.getElementById('capCount').textContent='('+capN+' saved)';
        if(j.storage!=='s3'){ tile.title='Saved locally — S3 failed: '+(j.s3_error||'unknown'); flashStat(recStat,'warn','Capture saved local — S3: '+(j.s3_error||'?')); } }
      else { var msg=(j&&j.message)||'Save failed'; ov.className='ov err'; ov.innerHTML='<i class="bx bx-error-circle"></i>'; tile.title=msg; flashStat(recStat,'err','Capture failed: '+msg); }
    }).catch(function(){ var ov=tile.querySelector('.ov'); ov.className='ov err'; ov.innerHTML='<i class="bx bx-error-circle"></i>'; tile.title='Network error'; flashStat(recStat,'err','Capture: network error'); });
  }
  window.vkDoCapture=doCapture;   /* also triggered by OCR scans */
  document.getElementById('capBtn').onclick=doCapture;

  /* ---- record ---- */
  function fmtT(s){ var m=Math.floor(s/60); return m+':'+('0'+(s%60)).slice(-2); }
  function startRec(){
    if(recording||ended) return false;
    var b=document.getElementById('recBtn');
    if(ctrl.startRecording()){ recording=true; recSec=0; b.classList.add('recording'); b.innerHTML="<i class='bx bx-stop'></i> Stop";
      document.getElementById('recPill').classList.add('on'); setStat(recStat,'err','● Recording 0:00');
      recT=setInterval(function(){ recSec++; document.getElementById('recTime').textContent=fmtT(recSec); recStat.querySelector('.tx').textContent='● Recording '+fmtT(recSec);
        if(REC_LIMIT_SEC && recSec>=REC_LIMIT_SEC){ flashStat(recStat,'warn','Recording limit reached — saving'); stopRecording(); }
      },1000);
      return true;
    }
    return false;
  }
  document.getElementById('recBtn').onclick=function(){ if(!recording){ if(!startRec()) flashStat(recStat,'err','Connect the call first'); } else { stopRecording(); } };
  var pendingRecBlob=null;   /* kept so a failed upload (502/size/network) can be retried without losing it */
  function stopRecording(){
    if(!recording) return; recording=false; clearInterval(recT);
    var b=document.getElementById('recBtn'); b.classList.remove('recording'); b.disabled=true; b.innerHTML="<i class='bx bx-loader-alt bx-spin'></i> Saving";
    document.getElementById('recPill').classList.remove('on'); setStat(recStat,'busy','Saving recording…');
    ctrl.stopRecording().then(function(blob){
      b.disabled=false; b.innerHTML="<i class='bx bx-circle'></i> Record";
      if(!blob){ setStat(recStat,'err','Recording failed'); if(ended) vkEndDone(false,'No recording was captured'); return; }
      pendingRecBlob=blob; uploadRec();
    });
  }
  function recFailUI(msg){
    window.vkRecBusy=false; recInFlight=false;
    setStat(recStat,'err',msg+' — click to retry'); recStat.style.cursor='pointer'; recStat.title='Recording kept — click to retry upload';
    recStat.onclick=function(){ if(pendingRecBlob) uploadRec(); };
  }
  var REC_CHUNK = 512*1024;   /* 512KB chunks → safely under proxy body limits (no 502) */
  var recInFlight=false;      /* hard guard: never run two uploads of the same recording at once */
  function uploadRec(){
    if(!pendingRecBlob) return;
    if(recInFlight) return;    /* an upload is already running — ignore the duplicate trigger */
    recInFlight=true;
    window.vkRecBusy=true;
    var blob=pendingRecBlob, mb=(blob.size/1048576).toFixed(1);
    var total=Math.max(1, Math.ceil(blob.size/REC_CHUNK)), idx=0;
    recStat.onclick=null; recStat.style.cursor='';
    setStat(recStat,'busy','Saving recording… 0% ('+mb+' MB)');
    function finishSync(){
      /* recording is safe locally; now push to cloud separately (can't 502 the upload) */
      setStat(recStat,'busy','Saved locally — syncing to cloud…');
      if(ended) vkEndProg(82,'Uploading to cloud…','localdone');
      fetch('reupload.php?room='+encodeURIComponent(ROOM),{credentials:'same-origin'}).then(r=>r.json()).then(function(j){
        recInFlight=false;
        if(j&&j.ok&&j.recording){ setStat(recStat,'ok','Recording saved ✓ (cloud) — returning…'); if(ended) vkEndDone(true,'Recording saved to cloud ✓'); }
        else { setStat(recStat,'warn','Saved locally ✓ — cloud sync pending'); if(ended) vkEndDone(false,'Saved locally ✓ — cloud upload failed (will sync later)'); }
      }).catch(function(){ recInFlight=false; setStat(recStat,'warn','Saved locally ✓ — cloud sync pending'); if(ended) vkEndDone(false,'Saved locally ✓ — cloud upload failed (will sync later)'); });
    }
    function sendChunk(){
      var start=idx*REC_CHUNK, end=Math.min(start+REC_CHUNK, blob.size);
      var fd=new FormData(); fd.append('room',ROOM); fd.append('idx',idx); fd.append('total',total); fd.append('chunk', blob.slice(start,end), 'rec.part');
      var xhr=new XMLHttpRequest(); xhr.open('POST','save_recording.php',true); xhr.withCredentials=true;
      xhr.onload=function(){ var j={}; try{j=JSON.parse(xhr.responseText);}catch(e){}
        if(j&&j.ok){
          if(j.partial){ idx++; var p=Math.round(idx/total*100); setStat(recStat,'busy','Saving recording… '+p+'% ('+mb+' MB)'); if(ended) vkEndProg(Math.round(p*0.7),'Saving recording on server… '+p+'% ('+mb+' MB)','local'); sendChunk(); }
          else { pendingRecBlob=null; window.vkRecBusy=false; if(ended) vkEndProg(72,'Saved on server — uploading to cloud…','localdone'); finishSync(); }
        } else { recFailUI('Upload failed: '+((j&&j.message)||('HTTP '+xhr.status))); if(ended) vkEndDone(false,'Upload failed: '+((j&&j.message)||('HTTP '+xhr.status))); }
      };
      xhr.onerror=function(){ recFailUI('Upload failed (network) at '+Math.round(idx/total*100)+'%'); };
      xhr.send(fd);
    }
    sendChunk();
  }
  function flashStat(el,cls,tx){ var o=el.className, ot=el.querySelector('.tx').textContent; setStat(el,cls,tx); setTimeout(()=>{ el.className=o; el.querySelector('.tx').textContent=ot; },2000); }

  document.getElementById('chatBtn').onclick=function(){ document.getElementById('vchat').classList.toggle('show'); };
  document.getElementById('micBtn').onclick=function(){ micOn=!micOn; ctrl.toggleMic(micOn); this.classList.toggle('off',!micOn); this.innerHTML=micOn?"<i class='bx bxs-microphone'></i>":"<i class='bx bxs-microphone-off'></i>"; };
  document.getElementById('camBtn').onclick=function(){ camOn=!camOn; ctrl.toggleCam(camOn); this.classList.toggle('off',!camOn); this.innerHTML=camOn?"<i class='bx bxs-video'></i>":"<i class='bx bxs-video-off'></i>"; };
  document.getElementById('endBtn').onclick=function(){ api('status.php',{action:'end'}).catch(function(){}); onEnded(); };
  /* ---- end-of-call modal (progress: local → cloud) ---- */
  function _e(id){ return document.getElementById(id); }
  var vkeRedir=false;
  function vkEndShow(title,sub){ var m=_e('vkEnd'); if(!m) return; _e('vkeTitle').textContent=title; _e('vkeSub').textContent=sub||''; _e('vkeIc').className='vke-ic busy'; _e('vkeIcon').className='bx bx-loader-alt bx-spin'; _e('vkeBar').style.width='6%'; _e('vkeStatus').style.color='#9fb0c7'; _e('vkeStatus').textContent='Preparing recording…'; m.classList.add('show'); }
  function vkEndProg(pct,label,step){ if(pct!=null) _e('vkeBar').style.width=Math.max(0,Math.min(100,pct))+'%'; if(label) _e('vkeStatus').textContent=label;
    if(step==='local') _e('vkeStepLocal').className='vke-step busy';
    if(step==='localdone'){ _e('vkeStepLocal').className='vke-step done'; _e('vkeStepCloud').className='vke-step busy'; } }
  function vkEndDone(ok,msg){
    _e('vkeStepLocal').className='vke-step done';
    if(ok){ _e('vkeStepCloud').className='vke-step done'; _e('vkeBar').style.width='100%'; _e('vkeIc').className='vke-ic'; _e('vkeIcon').className='bx bx-check'; _e('vkeStatus').style.color='#4ade80'; _e('vkeStatus').textContent=msg||'Recording saved to cloud ✓'; }
    else { _e('vkeStepCloud').className='vke-step'; _e('vkeBar').style.width='100%'; _e('vkeIc').className='vke-ic err'; _e('vkeIcon').className='bx bx-error'; _e('vkeStatus').style.color='#fca5a5'; _e('vkeStatus').textContent=msg||'Cloud upload failed — saved locally (will sync later)'; }
    var n=_e('vkeNote'); if(n) n.textContent='Returning to merchants list…';
    if(!vkeRedir){ vkeRedir=true;
      window.vkAllowLeave=true; window.vkLive=false; window.vkRecBusy=false; try{ pendingRecBlob=null; }catch(e){}   /* let the auto-redirect pass the unload guard */
      setTimeout(function(){ window.location.href='../merchants-list.php'; }, ok?2200:5000);
    }
  }

  function onEnded(reason){ if(ended) return; ended=true; window.vkLive=false;
    if(connectWatch){ clearTimeout(connectWatch); connectWatch=null; }
    var wasRec = recording;
    if(recording) stopRecording();   /* capture the blob BEFORE tearing down the call */
    try{ ctrl.hangup(); }catch(e){}  /* now safe to close the peer/media (recorder already stopping) */
    var txt = (reason==='declined') ? 'Merchant declined the call' : 'Call ended';
    document.getElementById('recPill').classList.remove('on'); document.getElementById('state').textContent=txt;
    document.getElementById('dot').classList.remove('live'); setStat(connStat,'err',txt);
    /* call is over → lock the WHOLE screen, nothing editable */
    ['capBtn','recBtn','micBtn','camBtn','chatBtn','vchatSend','vchatInput','shareBtn','lockBtn','endBtn','approveBtn','rejectBtn'].forEach(function(id){ var el=document.getElementById(id); if(el){ el.disabled=true; el.style.opacity=.45; el.style.pointerEvents='none'; } });
    document.querySelectorAll('.vk-ocr-btns button, .vk-ocr-src button, .vk-cf input, #note, #ckDocType, #ckDocName, #ckDocNo, #ckExtra, .checks input').forEach(function(el){ if(el){ el.disabled=true; el.style.opacity=.5; el.style.pointerEvents='none'; } });
    /* beautiful end modal with upload progress */
    vkEndShow(window.vkVerdict ? ('Video KYC — ' + window.vkVerdict) : (reason==='declined'?'Call declined':'Call ended'), 'Securing the recording…');
    if(!wasRec && !pendingRecBlob && !window.vkRecBusy){ _e('vkeStatus').textContent='No recording for this call.'; vkEndDone(true,'Done — nothing to upload'); }
  }

  document.getElementById('vchatSend').onclick=function(){ var i=document.getElementById('vchatInput'); ctrl.sendChat(i.value); i.value=''; };
  document.getElementById('vchatInput').addEventListener('keydown',function(e){ if(e.key==='Enter'){ ctrl.sendChat(this.value); this.value=''; } });
  document.getElementById('lb').addEventListener('click',function(){ this.classList.remove('show'); this.querySelector('img').src=''; });

  function gv(id){ return (document.getElementById(id).value||'').trim(); } function gc(id){ return document.getElementById(id).checked; }
  function buildChecklist(){ return { doc_type:gv('ckDocType'), doc_name:gv('ckDocName'), db_name:<?= json_encode($info['name']) ?>, doc_number:gv('ckDocNo'), db_pan:<?= json_encode($info['pan']) ?>, db_gstin:<?= json_encode($info['gstin']) ?>, face_match:gc('ckFace'), live_person:gc('ckLive'), pan_match:gc('ckPan'), docs_clear:gc('ckDocsClear'), extra:gv('ckExtra') }; }
  function decide(d){
    var note=document.getElementById('note').value.trim(), m=document.getElementById('decMsg');
    if(d==='reject' && !note){ m.className='decMsg err'; m.textContent='Add a reason to reject.'; return; }
    if(d==='approve' && !gv('ckDocName')){ m.className='decMsg err'; m.textContent='Fill the name shown on the ID first.'; return; }
    api('status.php',{action:'decide',decision:d,note:note,checklist:JSON.stringify(buildChecklist())}).then(function(j){
      if(j.ok){ m.className='decMsg ok'; m.textContent='KYC '+j.kyc+' — Video KYC locked.'; document.getElementById('kycVal').textContent=j.kyc; if(typeof refreshLock==='function') refreshLock();
        window.vkVerdict=j.kyc;
        if(!ended){ onEnded('decided'); } }
      else { m.className='decMsg err'; m.textContent=j.message||'Failed'; }
    });
  }
  document.getElementById('approveBtn').onclick=function(){ decide('approve'); };
  document.getElementById('rejectBtn').onclick=function(){ decide('reject'); };

  /* ---- session lock ---- */
  var lockBtn=document.getElementById('lockBtn'), lockBar=document.getElementById('lockBar'), lockTx=document.getElementById('lockTx');
  var lockState={locked:false}, canEdit=true, canUnlock=false, isAdmin=false;
  function applyLock(d){
    lockState=d.lock||{locked:false}; canEdit=!!d.can_edit; canUnlock=!!d.can_unlock; isAdmin=!!d.is_admin;
    if(lockState.locked){
      lockBtn.classList.add('locked'); lockBtn.innerHTML="<i class='bx bxs-lock'></i>"; lockBtn.title='Locked by '+(lockState.by||'agent');
      lockBar.classList.toggle('show', !canEdit);
      if(!canEdit){ lockTx.textContent='Locked by '+(lockState.by||'another agent')+' — read only'; }
    } else {
      lockBtn.classList.remove('locked'); lockBtn.innerHTML="<i class='bx bx-lock-open-alt'></i>"; lockBtn.title='Lock session'; lockBar.classList.remove('show');
    }
    /* read-only enforcement */
    ['capBtn','recBtn','approveBtn','rejectBtn'].forEach(function(id){ var el=document.getElementById(id); if(el){ el.disabled=!canEdit; el.style.opacity=canEdit?'':'.45'; } });
    /* merchant join location (+ address) */
    var ml=d.mloc||{}, el=document.getElementById('vkMloc');
    if(el){
      if(ml.lat&&ml.lng){
        var mu='https://maps.google.com/?q='+encodeURIComponent(ml.lat+','+ml.lng);
        el.innerHTML='<span style="color:#e7ecf3;font-weight:600;">'+(ml.addr?String(ml.addr).replace(/[&<>]/g,''):'Address unavailable')+'</span>'
          +'<span style="display:block;color:#8b97ab;margin-top:2px;">'+ml.lat+', '+ml.lng+' &middot; <a href="'+mu+'" target="_blank" rel="noopener" style="color:#5e8bff;text-decoration:none;">map ↗</a></span>';
      } else { el.innerHTML='<span style="color:#7e8aa0;">Not shared yet</span>'; }
    }
  }
  function refreshLock(){ api('lock.php',{action:'state'}).then(applyLock).catch(function(){}); }
  lockBtn.onclick=function(){
    if(!lockState.locked){ api('lock.php',{action:'lock'}).then(function(j){ if(j.ok) refreshLock(); else alert(j.message||'Lock failed'); }); }
    else if(canUnlock){ api('lock.php',{action:'unlock'}).then(function(j){ if(j.ok) refreshLock(); else alert(j.message||'Unlock failed'); }); }
    else { alert('Locked by '+(lockState.by||'another agent')+'. Only an admin can unlock.'); }
  };
  refreshLock(); setInterval(refreshLock, 8000);

  /* ---- share join link with the merchant (visible popup + copy) ---- */
  var shareModal=document.getElementById('shareModal'), smUrl=document.getElementById('smUrl'), smMsg=document.getElementById('smMsg'), smWa=document.getElementById('smWa');
  document.getElementById('shareBtn').onclick=function(){
    smMsg.style.color='#8b97ab'; smMsg.textContent='Generating link…'; smUrl.value=''; shareModal.classList.add('show');
    var fd=new FormData(); fd.append('room',ROOM);
    fetch('share.php',{method:'POST',body:fd,credentials:'same-origin'}).then(function(r){
      return r.text().then(function(t){
        var j=null; try{ j=JSON.parse(t); }catch(e){}
        if(j&&j.ok&&j.url){
          smUrl.value=j.url; smMsg.textContent='';
          smWa.href='https://wa.me/?text='+encodeURIComponent('Please join your Video KYC: '+j.url);
          try{ smUrl.focus(); smUrl.select(); }catch(e){}
        } else {
          smMsg.style.color='#fca5a5';
          smMsg.textContent=(j&&j.message)?j.message:('Failed (HTTP '+r.status+'). '+(t?t.slice(0,120):''));
        }
      });
    }).catch(function(err){ smMsg.style.color='#fca5a5'; smMsg.textContent='Request failed: '+(err&&err.message||err); });
  };
  document.getElementById('smCopy').onclick=function(){
    if(!smUrl.value) return; smUrl.select();
    var done=function(){ smMsg.style.color='#4ade80'; smMsg.textContent='Link copied — paste & send to the merchant.'; };
    if(navigator.clipboard&&navigator.clipboard.writeText){ navigator.clipboard.writeText(smUrl.value).then(done, function(){ try{document.execCommand('copy'); done();}catch(e){} }); }
    else { try{document.execCommand('copy'); done();}catch(e){} }
  };
  document.getElementById('smClose').onclick=function(){ shareModal.classList.remove('show'); };
  shareModal.addEventListener('click',function(e){ if(e.target===shareModal) shareModal.classList.remove('show'); });

  /* ---- auto-save corrected info as the agent types (no button; nothing mandatory) ---- */
  (function(){
    function vkAutosave(inp){
      var payload=[{section:inp.dataset.section,field:inp.dataset.field,db_value:inp.dataset.db||'',value:(inp.value||'').trim()}];
      inp.style.borderColor='#0ea5e9';
      api('save_correction.php',{payload:JSON.stringify(payload)}).then(function(j){
        inp.style.borderColor=(j&&j.ok)?'#22c55e':'#ef4444'; setTimeout(function(){ inp.style.borderColor=''; },1100);
      }).catch(function(){ inp.style.borderColor='#ef4444'; setTimeout(function(){ inp.style.borderColor=''; },1100); });
    }
    document.querySelectorAll('.vk-cf input').forEach(function(inp){ var t=null;
      inp.addEventListener('input',function(){ clearTimeout(t); t=setTimeout(function(){ vkAutosave(inp); },700); });
      inp.addEventListener('change',function(){ clearTimeout(t); vkAutosave(inp); });
    });
  })();

  /* ---- provided documents: image → lightbox, pdf/file → new tab ---- */
  document.querySelectorAll('#vkDocs .vk-doc').forEach(function(el){ el.onclick=function(){ var u=this.dataset.u; if(this.dataset.t==='image'){ var L=document.getElementById('lb'); L.querySelector('img').src=u; L.classList.add('show'); } else { window.open(u,'_blank','noopener'); } }; });
  /* ---- auto face match (face-api.js, browser, free): live merchant face vs signatory photos ---- */
  (function(){
    var FR1=<?= json_encode($faceRef1) ?>, FR2=<?= json_encode($faceRef2) ?>;
    var card=document.getElementById('vkFaceCard'), v=document.getElementById('vkFaceV');
    function setFace(cls,txt){ if(card) card.className='vk-face'+(cls?(' '+cls):''); if(v) v.textContent=txt; }
    if(typeof faceapi==='undefined'){ setFace('','Face model unavailable'); return; }
    if(!FR1 && !FR2){ setFace('','No signatory photo to match'); return; }
    var MODEL='https://cdn.jsdelivr.net/npm/@vladmandic/face-api/model';
    var ref1=null, ref2=null, ready=false, timer=null, hasSsd=false;
    /* robust detector: SSD-MobileNet first (great recall on ID/passport photos),
       then TinyFaceDetector at several sizes/low threshold; finally pick the LARGEST face. */
    function detectDesc(input){ return new Promise(function(res){
      var tries=[];
      if(hasSsd) tries.push(function(){ return faceapi.detectSingleFace(input,new faceapi.SsdMobilenetv1Options({minConfidence:0.2})); });
      tries.push(function(){ return faceapi.detectSingleFace(input,new faceapi.TinyFaceDetectorOptions({inputSize:512,scoreThreshold:0.2})); });
      tries.push(function(){ return faceapi.detectSingleFace(input,new faceapi.TinyFaceDetectorOptions({inputSize:320,scoreThreshold:0.15})); });
      (function step(i){
        if(i>=tries.length){
          /* last resort: all faces (any detector we have) → biggest box */
          var opt=hasSsd?new faceapi.SsdMobilenetv1Options({minConfidence:0.15}):new faceapi.TinyFaceDetectorOptions({inputSize:608,scoreThreshold:0.1});
          faceapi.detectAllFaces(input,opt).withFaceLandmarks().withFaceDescriptors().then(function(arr){
            if(!arr||!arr.length) return res(null);
            arr.sort(function(a,b){ return (b.detection.box.area)-(a.detection.box.area); });
            res(arr[0].descriptor);
          }).catch(function(){ res(null); });
          return;
        }
        tries[i]().withFaceLandmarks().withFaceDescriptor().then(function(d){ if(d) return res(d.descriptor); step(i+1); }).catch(function(){ step(i+1); });
      })(0);
    }); }
    function descFromURI(uri){ return new Promise(function(res){
      if(!uri) return res(null);
      var img=new Image();
      img.onload=function(){ detectDesc(img).then(res); };
      img.onerror=function(){ res(null); };
      img.src=uri;
    }); }
    setFace('busy','Loading face model…');
    /* tiny detector + landmarks + recognition are required; SSD is best-effort (bigger download) */
    Promise.all([
      faceapi.nets.tinyFaceDetector.loadFromUri(MODEL),
      faceapi.nets.faceLandmark68Net.loadFromUri(MODEL),
      faceapi.nets.faceRecognitionNet.loadFromUri(MODEL)
    ]).then(function(){
      return faceapi.nets.ssdMobilenetv1.loadFromUri(MODEL).then(function(){ hasSsd=true; }).catch(function(){ hasSsd=false; });
    }).then(function(){ return Promise.all([descFromURI(FR1), descFromURI(FR2)]); })
      .then(function(refs){
        ref1=refs[0]; ref2=refs[1];
        if(!ref1 && !ref2){ setFace('','No face found in signatory photo'); return; }
        ready=true; setFace('busy','Waiting for live face…');
        timer=setInterval(runMatch, 3500);
      }).catch(function(){ setFace('','Face model load failed'); });

    function pctOf(dist){ var p=Math.round((1-dist/0.6)*100); return Math.max(0,Math.min(100,p)); }
    var imgsEl=document.getElementById('vkFaceImgs');
    function showImgs(who){
      if(!imgsEl) return; var live=snapRemote(), ref=(who==='sig1'?FR1:FR2);
      if(!live && !ref){ imgsEl.style.display='none'; return; }
      var html=''; if(live) html+='<div class="vk-fi"><img src="'+live+'"><span>Live face</span></div>';
      if(ref) html+='<div class="vk-fi"><img src="'+ref+'"><span>'+(who==='sig1'?'Signatory 1':'Signatory 2')+'</span></div>';
      imgsEl.innerHTML=html; imgsEl.style.display='flex';
    }
    function runMatch(){
      if(!ready || ended) return;
      var rv=document.getElementById('remote'); if(!rv || !rv.videoWidth) return;
      detectDesc(rv).then(function(desc){
        if(!desc){ setFace('busy','No face detected on camera'); return; }
        var bestDist=99, who='';
        if(ref1){ var d1=faceapi.euclideanDistance(desc,ref1); if(d1<bestDist){ bestDist=d1; who='sig1'; } }
        if(ref2){ var d2=faceapi.euclideanDistance(desc,ref2); if(d2<bestDist){ bestDist=d2; who='sig2'; } }
        var p=pctOf(bestDist);
        if(bestDist<=0.55){ setFace('ok','✓ Matched — '+(who==='sig1'?'Signatory 1':'Signatory 2')+' ('+p+'%)'); showImgs(who); saveFace(who,p); }
        else { setFace('no','✗ No match ('+p+'%)'); if(imgsEl) imgsEl.style.display='none'; saveFace('none',p); }
      }).catch(function(){});
    }
    var saveT=null, lastKey='', saveEl=document.getElementById('vkFaceSave'), goodImgSaved=false;
    function snapRemote(){
      var rv=document.getElementById('remote'); if(!rv||!rv.videoWidth||rv.readyState<2) return '';
      var w=Math.min(480,rv.videoWidth), h=Math.round(rv.videoHeight*(w/rv.videoWidth));
      var c=document.createElement('canvas'); c.width=w; c.height=h; var x=c.getContext('2d');
      try{ x.drawImage(rv,0,0,w,h);
        /* reject a black/blank frame (video not painted yet) */
        var d=x.getImageData(0,0,Math.min(w,96),Math.min(h,96)).data, sum=0;
        for(var i=0;i<d.length;i+=4){ sum+=d[i]+d[i+1]+d[i+2]; }
        if(sum/((d.length/4)*3) < 14) return '';
        return c.toDataURL('image/png');
      }catch(e){ return ''; }
    }
    function saveFace(sig,score){
      var img=(sig==='sig1'||sig==='sig2')?snapRemote():'';   /* '' if black/not-ready */
      var key=sig+'|'+(img?'i':'-');                          /* re-save once a good frame appears */
      if(key===lastKey && (goodImgSaved || !img)) return;
      clearTimeout(saveT);
      saveT=setTimeout(function(){
        lastKey=key; var data={sig:sig,score:score}, hasImg=!!img; if(img){ data.live_img=img; }
        if(saveEl){ saveEl.style.display='block'; saveEl.style.color='#7e8aa0'; saveEl.textContent=hasImg?'Saving snapshot…':'Saving result… (waiting for a clear face frame)'; }
        api('save_facematch.php',data).then(function(j){
          if(j&&j.ok && hasImg) goodImgSaved=true;
          if(!saveEl) return;
          if(j&&j.ok){ saveEl.style.color='#4ade80'; saveEl.textContent=hasImg?'✓ Snapshot saved to records':'Saved — waiting for a clear face frame to snapshot…'; }
          else { saveEl.style.color='#fca5a5'; saveEl.textContent='✗ Not saved'; }
        }).catch(function(){ if(saveEl){ saveEl.style.color='#fca5a5'; saveEl.textContent='✗ Not saved (network)'; } });
      },900);
    }
  })();

  /* ---- ID OCR (Tesseract.js, free, browser) + DB cross-check ---- */
  (function(){
    var DB={ pan:<?= json_encode($VK['sig1']['pan']) ?>, dob:<?= json_encode($VK['sig1']['dob']) ?>, aadhaar:<?= json_encode($VK['sig1']['aadhaar']) ?>, bpan:<?= json_encode($VK['business']['pan']) ?>, name:<?= json_encode($VK['sig1']['name']) ?>, bname:<?= json_encode($VK['business']['businessname']) ?> };
    function vkNorm(s){ return (s||'').toUpperCase().replace(/[^A-Z0-9]/g,'').replace(/O/g,'0').replace(/[IL]/g,'1').replace(/S/g,'5').replace(/B/g,'8').replace(/Z/g,'2').replace(/G/g,'6').replace(/Q/g,'0'); }
    function vkFuzzy(hay,needle){ var H=vkNorm(hay),N=vkNorm(needle); if(N.length<4) return 0; if(H.indexOf(N)>=0) return 1; var best=0; for(var i=0;i+N.length<=H.length;i++){ var m=0; for(var k=0;k<N.length;k++){ if(H[i+k]===N[k]) m++; } var r=m/N.length; if(r>best) best=r; } return best; }
    function vkNameFuzzy(text,name){ if(!name) return 0; var T=(text||'').toUpperCase().replace(/[^A-Z ]/g,' '); var toks=name.toUpperCase().split(/\s+/).filter(function(w){return w.length>2;}); if(!toks.length) return 0; var hit=0; toks.forEach(function(w){ if(T.indexOf(w)>=0) hit++; else { /* allow 1-char off */ for(var i=0;i+w.length<=T.length;i++){ var s=T.substr(i,w.length),m=0; for(var k=0;k<w.length;k++) if(s[k]===w[k]) m++; if(m/w.length>=0.8){ hit++; break; } } } }); return hit/toks.length; }
    var APP=<?= json_encode($appId) ?>;
    var DOCKEY={ pan:'personalpanfile', bpan:'businesspanfile', aadhaar:'aadhaarfile' };
    var src='uploaded', out=document.getElementById('vkOcrOut');
    if(!out) return;
    if(typeof Tesseract==='undefined'){ out.innerHTML='<div class="vk-ocr-msg err">OCR engine unavailable (offline?)</div>'; return; }
    document.querySelectorAll('.vk-ocr-src button').forEach(function(b){ b.onclick=function(){ src=this.dataset.src; document.querySelectorAll('.vk-ocr-src button').forEach(function(x){ x.classList.toggle('on',x===b); }); }; });
    function snap(){ var rv=document.getElementById('remote'); if(!rv||!rv.videoWidth) return null;
      /* center-crop (where a held-up card usually is) + 2x upscale → OCR reads the card,
         not the whole noisy frame. */
      var vw=rv.videoWidth, vh=rv.videoHeight, cw=Math.round(vw*0.86), ch=Math.round(vh*0.72), cx=Math.round((vw-cw)/2), cy=Math.round((vh-ch)/2), sc=2;
      var c=document.createElement('canvas'); c.width=cw*sc; c.height=ch*sc;
      c.getContext('2d').drawImage(rv, cx,cy,cw,ch, 0,0, c.width,c.height); return c; }
    function up(s){ return (s||'').toUpperCase().replace(/\s+/g,''); }
    function disableBtns(d){ document.querySelectorAll('.vk-ocr-btns button').forEach(function(b){ b.disabled=d; }); }
    function runOcr(type){
      /* live → cropped+upscaled frame; uploaded → same-origin doc URL.
         No custom contrast/grayscale — Tesseract's own binarization reads colored ID cards better. */
      var input = (src==='live') ? snap() : ('docimg.php?app='+encodeURIComponent(APP)+'&key='+DOCKEY[type]);
      if(src==='live' && !input){ out.innerHTML='<div class="vk-ocr-msg err">No live camera frame yet.</div>'; return; }
      try{ if(window.vkDoCapture) window.vkDoCapture(); }catch(e){}   /* also save a screenshot at scan time */
      disableBtns(true); out.innerHTML='<div class="vk-ocr-msg">Reading… 0%</div>';
      Tesseract.recognize(input,'eng',{ logger:function(m){ if(m.status==='recognizing text') out.innerHTML='<div class="vk-ocr-msg">Reading… '+Math.round((m.progress||0)*100)+'%</div>'; } })
        .then(function(r){ disableBtns(false); render(type,(r&&r.data&&r.data.text)||''); })
        .catch(function(){ disableBtns(false); out.innerHTML='<div class="vk-ocr-msg err">'+(src==='uploaded'?'Couldn\'t read the uploaded document (it may not be uploaded, or is a PDF). Try <b>Live cam</b>.':'OCR failed — hold the ID steadier/closer and try again.')+'</div>'; });
    }
    function render(type,text){
      var T=(text||'').toUpperCase(), res={src:src,raw:(text||'').replace(/\n+/g,' ').slice(0,400)}, rows='';
      function row(lbl,ov,dv,ok){ rows+='<div class="vk-ocr-row"><span>'+lbl+'</span><b>'+(ov||'—')+'</b><i class="'+(ok===null?'':(ok?'mok':'mno'))+'">'+(ok===null?'':(ok?'✓ match':'✗ no match'))+(dv?(' · DB '+dv):'')+'</i></div>'; }
      if(type==='pan'||type==='bpan'){
        var dbRaw=(type==='bpan'?DB.bpan:DB.pan)||'';
        var clean=(T.match(/[A-Z]{5}[0-9]{4}[A-Z]/)||[])[0]||'';
        var fr=dbRaw?vkFuzzy(text,dbRaw):0;                 /* fuzzy-verify against known DB PAN */
        var matched = dbRaw ? ((clean && vkNorm(clean)===vkNorm(dbRaw)) || fr>=0.8) : null;
        res.pan=(clean ? clean : (matched ? dbRaw : '')); res.db_pan=dbRaw; res.pan_match=(matched===true);
        var shown = clean ? clean : (matched? (dbRaw+'  (read on card)') : '');
        row('PAN', shown, dbRaw, dbRaw?(matched===true):null);
        var nm=(type==='bpan'?DB.bname:DB.name)||''; if(nm){ var nf=vkNameFuzzy(text,nm); res.name=nm; row('Name', nm, '', nf>=0.5); }
        var dm=(text||'').match(/(\d{2}[\/\-.\s]\d{2}[\/\-.\s]\d{4})/); if(dm){ res.dob=dm[1]; row('DOB', dm[1], DB.dob||'', (DB.dob? (dm[1].replace(/\D/g,'')===String(DB.dob).replace(/\D/g,'')) : null)); }
      } else {
        var digits=(text||'').replace(/\D/g,'');
        var db4=((DB.aadhaar||'')+'').replace(/\D/g,'').slice(-4);
        /* prefer the real Aadhaar 4-4-4 grouped format first, then a plain 12-digit run */
        var a12='';
        var g=(text||'').match(/\d{4}\D{0,4}\d{4}\D{0,4}\d{4}/); if(g) a12=g[0].replace(/\D/g,'');
        if(!a12){ a12=(digits.match(/\d{12}/)||[])[0]||''; }
        var a4=a12?a12.slice(-4):'';
        var ok=(a4&&db4)?(a4===db4):null;     /* match ONLY if the read last-4 equals DB last-4 */
        res.aadhaar4=a4; res.db_aadhaar4=db4; res.aadhaar_match=(ok===true);
        row('Aadhaar (last 4)', a4?('xxxxxxxx'+a4):'', db4?('xxxx'+db4):'', ok);
        var nm2=DB.name||''; if(nm2){ var nf2=vkNameFuzzy(text,nm2); res.name=nm2; row('Name', nm2, '', nf2>=0.5); }
        var dm2=(text||'').match(/(\d{2}[\/\-.\s]\d{2}[\/\-.\s]\d{4})/); if(dm2){ res.dob=dm2[1]; row('DOB', dm2[1], DB.dob||'', (DB.dob? (dm2[1].replace(/\D/g,'')===String(DB.dob).replace(/\D/g,'')) : null)); }
      }
      out.innerHTML='<div class="vk-ocr-res">'+(rows||'<div class="vk-ocr-msg err">Could not read — try Uploaded source or a clearer/closer image.</div>')+'<details class="vk-ocr-raw"><summary>Raw text</summary><pre>'+(text||'').replace(/[<>&]/g,' ')+'</pre></details></div>';
      api('save_ocr.php',{type:type,payload:JSON.stringify(res)}).catch(function(){});
    }
    document.querySelectorAll('.vk-ocr-btns button').forEach(function(b){ b.onclick=function(){ runOcr(this.dataset.ocr); }; });
  })();

  /* fire-once end signal: marks the session 'ended' + tells the merchant to hang up (bye).
     Uses sendBeacon so it still goes out as the tab is closing. */
  var vkEndBeaconSent=false;
  function vkSendEndBeacon(){
    if(vkEndBeaconSent) return; vkEndBeaconSent=true;
    try{
      var fd=new FormData(); fd.append('room',ROOM); fd.append('action','end');
      if(navigator.sendBeacon){ navigator.sendBeacon('status.php', fd); }
      else { fetch('status.php',{method:'POST',body:fd,credentials:'same-origin',keepalive:true}).catch(function(){}); }
    }catch(e){}
  }

  /* Step 1 — warn before leaving while a VKYC is in progress (waiting OR live OR uploading). */
  window.addEventListener('beforeunload', function(e){
    if(!window.vkAllowLeave && !ended){
      e.preventDefault();
      e.returnValue = (window.vkRecBusy||pendingRecBlob) ? 'Recording is still uploading. If you leave now the video may be lost.'
                                                         : 'Video KYC is in progress. Leaving will end the call.';
      return e.returnValue;
    }
  });
  /* Step 2 — if the agent actually leaves (confirmed), end the VKYC: status=ended + bye to merchant. */
  window.addEventListener('pagehide', function(){
    if(!window.vkAllowLeave && !ended){ vkSendEndBeacon(); }
    try{ctrl.cleanup();}catch(e2){}
  });
</script>
</body></html>
