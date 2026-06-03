<?php
/**
 * ============================================================================
 *  Health Status — admin observability page.
 *  Shows the latest run per component as a card; lets admin trigger
 *  individual or full re-checks. Click a card → details modal with the
 *  decrypted request/response blob.
 * ============================================================================ */

include 'middleware.php';
include 'db.php';
require_once __DIR__ . '/lib/permissions_helper.php';
require_once __DIR__ . '/lib/health_check_helper.php';
perm_ensure_schema();
hc_ensure_schema($mysqli);

/* 🔐 admin OR view_health_status perm */
require_perm('view_health_status', 'merchants-list.php');

$components = hc_components();
$summary    = hc_recent_summary($mysqli);

/* Weekly soft-scheduler: if last 'auto' run > 7 days ago, trigger a background
   run on this admin page hit. (No real cron — best-effort.) */
$shouldAuto = true;
try {
    $r = mysqli_query($mysqli, "SELECT MAX(finished_at) AS last_at FROM health_check_log WHERE run_kind='auto'");
    if ($r) {
        $row = mysqli_fetch_assoc($r); mysqli_free_result($r);
        $lastAt = $row['last_at'] ?? null;
        if ($lastAt && strtotime($lastAt) > strtotime('-7 days')) $shouldAuto = false;
    }
} catch (\Throwable $e) {}
?>
<?php include 'template/header.php'; ?>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">

<style>
:root {
    --hs-ink: #0e1726;
    --hs-muted: #64748b;
    --hs-line: #e6eaf2;
    --hs-brand: #4f46e5;
    --hs-brand-dark: #4338ca;
    --hs-bg: #f6f7fb;
}
body { font-family: 'Inter', -apple-system, sans-serif; background: var(--hs-bg); }

.hs-bc { display: flex; align-items: center; gap: 8px; margin-bottom: 18px; font-weight: 700; font-size: 17px; color: var(--hs-ink); }
.hs-bc i { color: var(--hs-brand); }

.hs-shell { max-width: 1180px; margin: 0 auto; }

/* hero */
.hs-hero {
    background: linear-gradient(135deg, #ffffff 0%, #eef2ff 100%);
    border: 1px solid var(--hs-line);
    border-radius: 18px;
    padding: 26px 28px;
    margin-bottom: 22px;
    display: flex; align-items: center; gap: 22px;
    box-shadow: 0 2px 10px rgba(11,18,32,0.04);
}
.hs-hero-ic {
    width: 64px; height: 64px; border-radius: 16px;
    background: linear-gradient(135deg, var(--hs-brand), #0ea5e9);
    color: #fff; display: grid; place-items: center;
    font-size: 30px; flex-shrink: 0;
    box-shadow: 0 12px 26px rgba(79, 70, 229, 0.32);
}
.hs-hero h1 { margin: 0 0 4px; font-size: 22px; font-weight: 800; color: var(--hs-ink); letter-spacing: -0.4px; }
.hs-hero p  { margin: 0; color: var(--hs-muted); font-size: 13.5px; line-height: 1.55; max-width: 700px; }
.hs-hero-actions { margin-left: auto; display: flex; flex-direction: column; align-items: flex-end; gap: 8px; }
.hs-runall-btn {
    height: 46px; padding: 0 24px; border-radius: 12px;
    background: linear-gradient(135deg, var(--hs-brand), var(--hs-brand-dark));
    color: #fff; font-weight: 700; font-size: 14px;
    border: none; cursor: pointer;
    display: inline-flex; align-items: center; gap: 8px;
    box-shadow: 0 10px 24px rgba(79, 70, 229, 0.32);
    transition: 0.2s;
}
.hs-runall-btn:hover { transform: translateY(-1px); box-shadow: 0 14px 32px rgba(79, 70, 229, 0.42); }
.hs-runall-btn:disabled { opacity: 0.7; cursor: not-allowed; transform: none; }
.hs-last-auto { font-size: 11.5px; color: var(--hs-muted); }
.hs-last-auto b { color: var(--hs-ink); }

/* kind chips */
.hs-kind-row { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 14px; }
.hs-kind-chip {
    padding: 6px 12px; background: #fff; border: 1px solid var(--hs-line);
    border-radius: 100px; font-size: 11.5px; font-weight: 700;
    color: var(--hs-muted); cursor: pointer; transition: 0.15s;
    text-transform: uppercase; letter-spacing: 0.5px;
}
.hs-kind-chip.active { background: var(--hs-ink); color: #fff; border-color: var(--hs-ink); }
.hs-kind-chip:hover  { background: var(--hs-line); }
.hs-kind-chip.active:hover { background: var(--hs-ink); }

/* component card grid */
.hs-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 16px;
}
@media (max-width: 980px) { .hs-grid { grid-template-columns: repeat(2, 1fr); } }
@media (max-width: 640px) { .hs-grid { grid-template-columns: 1fr; } }

.hs-card {
    background: #fff; border: 1px solid var(--hs-line);
    border-radius: 16px; padding: 18px;
    box-shadow: 0 2px 10px rgba(11,18,32,0.03);
    display: flex; flex-direction: column; gap: 12px;
    transition: 0.18s;
}
.hs-card:hover { box-shadow: 0 12px 30px rgba(11,18,32,0.08); transform: translateY(-2px); }
.hs-card-head { display: flex; align-items: center; gap: 12px; }
.hs-card-ic {
    width: 44px; height: 44px; border-radius: 12px;
    display: grid; place-items: center; font-size: 22px;
    flex-shrink: 0;
}
.hs-card-ic.kind-security    { background: #fef3c7; color: #b45309; }
.hs-card-ic.kind-storage     { background: #dcfce7; color: #15803d; }
.hs-card-ic.kind-kyc         { background: #dbeafe; color: #1d4ed8; }
.hs-card-ic.kind-compliance  { background: #fce7f3; color: #be185d; }
.hs-card-ic.kind-banking     { background: #ede9fe; color: #6d28d9; }
.hs-card-ic.kind-integration { background: #fee2e2; color: #b91c1c; }
.hs-card-name { font-size: 14px; font-weight: 700; color: var(--hs-ink); line-height: 1.2; flex: 1; min-width: 0; }
.hs-card-kind { font-size: 9.5px; font-weight: 700; letter-spacing: 0.6px; text-transform: uppercase; color: var(--hs-muted); margin-top: 2px; }

.hs-pill {
    display: inline-flex; align-items: center; gap: 4px;
    padding: 3px 9px; border-radius: 100px;
    font-size: 10.5px; font-weight: 700;
    letter-spacing: 0.4px; text-transform: uppercase;
}
.hs-pill.pass    { background: #dcfce7; color: #15803d; box-shadow: 0 0 0 1px #86efac inset; }
.hs-pill.fail    { background: #fee2e2; color: #b91c1c; box-shadow: 0 0 0 1px #fca5a5 inset; }
.hs-pill.warn    { background: #fef3c7; color: #b45309; box-shadow: 0 0 0 1px #fcd34d inset; }
.hs-pill.skipped { background: #f1f5f9; color: #64748b; box-shadow: 0 0 0 1px #cbd5e1 inset; }
.hs-pill.never   { background: #f1f5f9; color: #94a3b8; box-shadow: 0 0 0 1px #e2e8f0 inset; }
.hs-pill.running { background: #dbeafe; color: #1d4ed8; box-shadow: 0 0 0 1px #93c5fd inset; }

.hs-msg { font-size: 12px; color: var(--hs-muted); line-height: 1.45; min-height: 32px; word-break: break-word; }
.hs-meta { font-size: 11px; color: #94a3b8; display: flex; gap: 12px; flex-wrap: wrap; }
.hs-meta b { color: var(--hs-ink); font-weight: 700; }

.hs-card-actions { display: flex; gap: 8px; margin-top: auto; }
.hs-mini-btn {
    height: 32px; padding: 0 12px; border-radius: 8px;
    background: #f1f5f9; color: var(--hs-ink); border: 1px solid var(--hs-line);
    font-size: 12px; font-weight: 600; cursor: pointer;
    display: inline-flex; align-items: center; gap: 5px;
}
.hs-mini-btn.primary { background: var(--hs-brand); color: #fff; border-color: var(--hs-brand); }
.hs-mini-btn.primary:hover { background: var(--hs-brand-dark); border-color: var(--hs-brand-dark); }
.hs-mini-btn.ghost   { background: #fff; }
.hs-mini-btn:disabled { opacity: 0.7; cursor: not-allowed; }

/* details modal */
.hs-overlay { position: fixed; inset: 0; background: rgba(11,18,32,0.55); backdrop-filter: blur(6px); display: none; align-items: center; justify-content: center; z-index: 9999; padding: 20px; }
.hs-overlay.show { display: flex; }
.hs-modal { background: #fff; border-radius: 16px; width: 100%; max-width: 720px; max-height: 90vh; overflow: hidden; display: flex; flex-direction: column; box-shadow: 0 30px 80px rgba(0,0,0,0.25); }
.hs-modal-head { padding: 18px 22px; border-bottom: 1px solid var(--hs-line); display: flex; align-items: center; gap: 10px; }
.hs-modal-head h3 { margin: 0; font-size: 16px; font-weight: 800; color: var(--hs-ink); flex: 1; }
.hs-modal-head .hs-close { background: #f1f5f9; color: #475569; border: none; width: 30px; height: 30px; border-radius: 8px; cursor: pointer; font-size: 16px; }
.hs-modal-body { padding: 16px 22px; overflow: auto; flex: 1; }
.hs-modal-body .meta-row { display: flex; gap: 10px; margin-bottom: 12px; flex-wrap: wrap; font-size: 12px; }
.hs-modal-body .meta-row > span { background: #f8fafc; border: 1px solid var(--hs-line); padding: 4px 10px; border-radius: 8px; color: var(--hs-ink); }
.hs-modal-body pre { margin: 0; background: #0f172a; color: #e2e8f0; padding: 14px 16px; border-radius: 10px; font-size: 11.5px; line-height: 1.5; white-space: pre-wrap; word-break: break-word; font-family: 'JetBrains Mono', Menlo, monospace; max-height: 50vh; overflow: auto; }
.hs-modal-foot { padding: 12px 22px; border-top: 1px solid var(--hs-line); background: #fafbff; display: flex; gap: 8px; justify-content: flex-end; }
.hs-foot-btn { height: 36px; padding: 0 14px; border-radius: 8px; font-weight: 600; font-size: 12.5px; border: none; cursor: pointer; background: var(--hs-brand); color: #fff; }
.hs-foot-btn.copied { background: #16a34a; }
.hs-foot-btn.ghost { background: #fff; color: var(--hs-ink); border: 1px solid var(--hs-line); }
</style>

<div class="wrapper">
    <?php include 'template/sidebar-header.php'; ?>

    <div class="page-wrapper">
        <div class="page-content">

            <div class="hs-bc">
                <i class="bx bx-heart-circle"></i> Health Status
            </div>

            <div class="hs-shell">

                <div class="hs-hero">
                    <div class="hs-hero-ic"><i class="bx bx-pulse"></i></div>
                    <div>
                        <h1>System health observatory</h1>
                        <p>Runs encryption / storage / API checks. Last weekly auto-run is shown below. Click any card to see the full request/response trail (KMS-encrypted at rest).</p>
                    </div>
                    <div class="hs-hero-actions">
                        <div style="display:flex; gap:8px;">
                            <button id="hsConfigBtn" class="hs-runall-btn" style="background:#fff;color:var(--hs-brand);box-shadow:0 0 0 1px #c7d2fe inset;">
                                <i class="bx bx-cog"></i> Configure
                            </button>
                            <button id="hsRunAllBtn" class="hs-runall-btn">
                                <i class="bx bx-refresh"></i> Run All Checks
                            </button>
                        </div>
                        <span class="hs-last-auto" id="hsLastAuto">
                            <?php
                                $lastAuto = null;
                                $r = @mysqli_query($mysqli, "SELECT MAX(finished_at) AS last_at FROM health_check_log WHERE run_kind='auto'");
                                if ($r) { $row = mysqli_fetch_assoc($r); mysqli_free_result($r); $lastAuto = $row['last_at'] ?? null; }
                            ?>
                            Last auto: <b><?= $lastAuto ? date('d M, h:i A', strtotime($lastAuto)) : '— (will run weekly)' ?></b>
                        </span>
                    </div>
                </div>

                <div class="hs-kind-row" id="hsKindRow">
                    <button class="hs-kind-chip active" data-kind="all">All</button>
                    <button class="hs-kind-chip" data-kind="security">Security</button>
                    <button class="hs-kind-chip" data-kind="storage">Storage</button>
                    <button class="hs-kind-chip" data-kind="kyc">KYC</button>
                    <button class="hs-kind-chip" data-kind="compliance">Compliance</button>
                    <button class="hs-kind-chip" data-kind="banking">Banking</button>
                    <button class="hs-kind-chip" data-kind="integration">Integration</button>
                </div>

                <div class="hs-grid" id="hsGrid">
                    <?php foreach ($components as $c):
                        $row    = $summary[$c['key']] ?? null;
                        $status = $row['status'] ?? 'never';
                        $msg    = $row['message'] ?? 'Not run yet';
                        $when   = $row['finished_at'] ?? null;
                        $dur    = $row['duration_ms'] ?? null;
                        $rowId  = $row['id'] ?? null;
                    ?>
                    <div class="hs-card" data-kind="<?= htmlspecialchars($c['kind']) ?>" data-component="<?= htmlspecialchars($c['key']) ?>">
                        <div class="hs-card-head">
                            <div class="hs-card-ic kind-<?= htmlspecialchars($c['kind']) ?>"><i class="bx <?= htmlspecialchars($c['icon']) ?>"></i></div>
                            <div style="flex:1; min-width:0">
                                <div class="hs-card-name"><?= htmlspecialchars($c['label']) ?></div>
                                <div class="hs-card-kind"><?= htmlspecialchars($c['kind']) ?></div>
                            </div>
                            <span class="hs-pill <?= htmlspecialchars($status) ?>" data-pill><?= htmlspecialchars($status) ?></span>
                        </div>

                        <div class="hs-msg" data-msg><?= htmlspecialchars($msg) ?: 'Not run yet' ?></div>

                        <div class="hs-meta" data-meta>
                            <?php if ($when): ?>
                                <span>Last run: <b><?= date('d M, h:i A', strtotime($when)) ?></b></span>
                            <?php else: ?>
                                <span>Last run: <b>—</b></span>
                            <?php endif; ?>
                            <?php if ($dur !== null): ?>
                                <span>Took: <b><?= $dur ?> ms</b></span>
                            <?php endif; ?>
                        </div>

                        <div class="hs-card-actions">
                            <button class="hs-mini-btn primary js-hs-run" data-key="<?= htmlspecialchars($c['key']) ?>">
                                <i class='bx bx-refresh'></i> Re-check
                            </button>
                            <button class="hs-mini-btn ghost js-hs-details" data-row-id="<?= htmlspecialchars((string)$rowId) ?>" <?= $rowId ? '' : 'disabled' ?>>
                                <i class='bx bx-show'></i> Details
                            </button>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>

            </div>
        </div>
    </div>
</div>

<!-- ============ CONFIGURE MODAL ============ -->
<div class="hs-overlay" id="hsConfigOverlay" aria-hidden="true">
    <div class="hs-modal" style="max-width: 820px;">
        <div class="hs-modal-head">
            <i class="bx bx-cog" style="font-size:22px;color:#4f46e5"></i>
            <h3>Health Check — Configure test inputs</h3>
            <button type="button" class="hs-close" id="hsConfigClose"><i class="bx bx-x"></i></button>
        </div>
        <div class="hs-modal-body" id="hsConfigBody">
            <p style="margin:0 0 16px; font-size:13px; color:var(--hs-muted); line-height:1.5;">
                Set the fixed test inputs each probe should use. Empty fields → the component shows as <b>skipped</b>.
                Sensitive values stored as plaintext in <code>app_settings</code> (KMS-encrypt-at-rest comes with the
                next iteration). Fields are grouped by what each component needs.
            </p>
            <div id="hsConfigFields">(loading…)</div>
        </div>
        <div class="hs-modal-foot">
            <button type="button" class="hs-foot-btn ghost" id="hsConfigCancel">Cancel</button>
            <button type="button" class="hs-foot-btn" id="hsConfigSave"><i class='bx bx-save'></i> Save Config</button>
        </div>
    </div>
</div>

<style>
.hcfg-section { background:#fafbff; border:1px solid var(--hs-line); border-radius:12px; padding:14px 16px; margin-bottom:14px; }
.hcfg-section-title { font-size:11.5px; font-weight:800; letter-spacing:0.6px; text-transform:uppercase; color:var(--hs-brand); margin-bottom:10px; display:flex; align-items:center; gap:6px; }
.hcfg-section-title i { font-size:14px; }
.hcfg-field { margin-bottom:10px; }
.hcfg-field:last-child { margin-bottom:0; }
.hcfg-field label { display:block; font-size:11.5px; font-weight:600; color:var(--hs-ink); margin-bottom:4px; }
.hcfg-input, .hcfg-textarea {
    width:100%; padding:8px 11px; border:1px solid var(--hs-line); border-radius:8px;
    font-size:12.5px; background:#fff; color:var(--hs-ink); font-family:inherit; transition:0.15s;
}
.hcfg-textarea { min-height:64px; font-family:'JetBrains Mono', Menlo, monospace; font-size:11.5px; }
.hcfg-input:focus, .hcfg-textarea:focus { outline:none; border-color:var(--hs-brand); box-shadow:0 0 0 3px rgba(79,70,229,0.10); }
.hcfg-saved-banner { display:none; padding:10px 14px; background:#dcfce7; color:#15803d; border-radius:8px; margin-bottom:12px; font-size:12.5px; font-weight:600; }
.hcfg-saved-banner.show { display:block; }
</style>

<!-- ============ DETAILS MODAL ============ -->
<div class="hs-overlay" id="hsDetailsOverlay" aria-hidden="true">
    <div class="hs-modal">
        <div class="hs-modal-head">
            <i class="bx bx-search-alt-2" style="font-size:22px;color:#4f46e5"></i>
            <h3 id="hsDetailsTitle">Health check details</h3>
            <button type="button" class="hs-close" id="hsDetailsClose"><i class="bx bx-x"></i></button>
        </div>
        <div class="hs-modal-body">
            <div class="meta-row" id="hsDetailsMeta"></div>
            <pre id="hsDetailsBody">(loading…)</pre>
        </div>
        <div class="hs-modal-foot">
            <button type="button" class="hs-foot-btn ghost" id="hsDetailsClose2">Close</button>
            <button type="button" class="hs-foot-btn" id="hsDetailsCopy"><i class='bx bx-copy'></i> Copy JSON</button>
        </div>
    </div>
</div>

<script>
(function () {
    const grid       = document.getElementById('hsGrid');
    const runAllBtn  = document.getElementById('hsRunAllBtn');

    function escapeHtml(s) {
        return String(s ?? '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
    }

    function fmtNow() {
        const d = new Date();
        const m = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'][d.getMonth()];
        const hh = d.getHours();
        const ap = hh >= 12 ? 'PM' : 'AM';
        const h12 = hh % 12 === 0 ? 12 : hh % 12;
        const mm = String(d.getMinutes()).padStart(2,'0');
        return d.getDate() + ' ' + m + ', ' + h12 + ':' + mm + ' ' + ap;
    }

    function applyResultToCard(card, r) {
        const pill = card.querySelector('[data-pill]');
        const msg  = card.querySelector('[data-msg]');
        const meta = card.querySelector('[data-meta]');
        const det  = card.querySelector('.js-hs-details');
        pill.className = 'hs-pill ' + r.status;
        pill.textContent = r.status;
        msg.textContent = r.message || '(no message)';
        meta.innerHTML = '<span>Last run: <b>' + fmtNow() + '</b></span>'
                       + (r.duration_ms != null ? '<span>Took: <b>' + r.duration_ms + ' ms</b></span>' : '');
        if (det && r.run_id) {
            /* row id will become visible only on next page reload — instead store
               component key so details fetch can be done from summary lookup. */
            det.disabled = false;
            det.dataset.componentKey = card.dataset.component;
        }
    }

    function runOne(key, card) {
        const btn = card.querySelector('.js-hs-run');
        const pill = card.querySelector('[data-pill]');
        const msg  = card.querySelector('[data-msg]');
        const origLbl = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = "<i class='bx bx-loader-alt bx-spin'></i> Running…";
        pill.className = 'hs-pill running';
        pill.textContent = 'running';
        msg.textContent  = 'Running check…';

        const fd = new FormData();
        fd.append('action', 'run_one');
        fd.append('component', key);
        fetch('ajax_admin/health_check.php', { method:'POST', body:fd, credentials:'same-origin' })
            .then(r => r.json())
            .then(j => {
                if (j.status === 'success' && j.result) {
                    applyResultToCard(card, j.result);
                } else {
                    pill.className = 'hs-pill fail';
                    pill.textContent = 'fail';
                    msg.textContent = j.message || 'Run failed';
                }
            })
            .catch(err => {
                pill.className = 'hs-pill fail';
                pill.textContent = 'fail';
                msg.textContent  = 'Network error: ' + (err && err.message ? err.message : '');
            })
            .finally(() => {
                btn.disabled = false;
                btn.innerHTML = origLbl;
            });
    }

    grid.addEventListener('click', e => {
        const runBtn = e.target.closest('.js-hs-run');
        if (runBtn) {
            const card = runBtn.closest('.hs-card');
            runOne(runBtn.dataset.key, card);
            return;
        }
        const detBtn = e.target.closest('.js-hs-details');
        if (detBtn && !detBtn.disabled) {
            openDetails(detBtn.dataset.rowId, detBtn.closest('.hs-card'));
        }
    });

    runAllBtn.addEventListener('click', async () => {
        const orig = runAllBtn.innerHTML;
        runAllBtn.disabled = true;
        runAllBtn.innerHTML = "<i class='bx bx-loader-alt bx-spin'></i> Running all checks…";
        /* mark all pills as running */
        grid.querySelectorAll('.hs-card').forEach(c => {
            c.querySelector('[data-pill]').className = 'hs-pill running';
            c.querySelector('[data-pill]').textContent = 'running';
            c.querySelector('[data-msg]').textContent = 'Running check…';
        });
        try {
            const fd = new FormData(); fd.append('action', 'run_all');
            const res = await fetch('ajax_admin/health_check.php', { method:'POST', body:fd, credentials:'same-origin' });
            const j   = await res.json();
            if (j.status === 'success' && Array.isArray(j.results)) {
                j.results.forEach(r => {
                    const card = grid.querySelector('.hs-card[data-component="' + r.component + '"]');
                    if (card) applyResultToCard(card, r);
                });
            } else {
                alert(j.message || 'Run-all failed');
            }
        } catch (e) {
            alert('Network error: ' + (e && e.message ? e.message : ''));
        } finally {
            runAllBtn.disabled = false;
            runAllBtn.innerHTML = orig;
        }
    });

    /* category filter chips */
    document.getElementById('hsKindRow').addEventListener('click', e => {
        const chip = e.target.closest('.hs-kind-chip');
        if (!chip) return;
        document.querySelectorAll('.hs-kind-chip').forEach(c => c.classList.remove('active'));
        chip.classList.add('active');
        const k = chip.dataset.kind;
        grid.querySelectorAll('.hs-card').forEach(c => {
            c.style.display = (k === 'all' || c.dataset.kind === k) ? '' : 'none';
        });
    });

    /* details modal */
    const ov     = document.getElementById('hsDetailsOverlay');
    const ttlEl  = document.getElementById('hsDetailsTitle');
    const metaEl = document.getElementById('hsDetailsMeta');
    const bodyEl = document.getElementById('hsDetailsBody');
    const copyBt = document.getElementById('hsDetailsCopy');
    function closeDet() { ov.classList.remove('show'); document.body.style.overflow = ''; }
    document.getElementById('hsDetailsClose').addEventListener('click', closeDet);
    document.getElementById('hsDetailsClose2').addEventListener('click', closeDet);
    ov.addEventListener('click', e => { if (e.target === ov) closeDet(); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && ov.classList.contains('show')) closeDet(); });

    function openDetails(rowId, card) {
        if (!rowId) { alert('No saved run yet — click Re-check first.'); return; }
        ov.classList.add('show'); document.body.style.overflow = 'hidden';
        ttlEl.textContent = card ? (card.querySelector('.hs-card-name').textContent + ' — details') : 'Health check details';
        bodyEl.textContent = '(loading…)';
        metaEl.innerHTML   = '';
        const fd = new FormData(); fd.append('action', 'details'); fd.append('id', rowId);
        fetch('ajax_admin/health_check.php', { method:'POST', body:fd, credentials:'same-origin' })
            .then(r => r.json())
            .then(j => {
                if (j.status !== 'success' || !j.row) {
                    bodyEl.textContent = j.message || 'Could not fetch details';
                    return;
                }
                const row = j.row;
                metaEl.innerHTML =
                    '<span>Status: <b>' + escapeHtml(row.status) + '</b></span>'
                    + '<span>Duration: <b>' + escapeHtml(String(row.duration_ms || 0)) + ' ms</b></span>'
                    + '<span>By: <b>' + escapeHtml(row.actor || '—') + '</b></span>'
                    + '<span>When: <b>' + escapeHtml(row.finished_at || '—') + '</b></span>'
                    + '<span>Kind: <b>' + escapeHtml(row.run_kind || '—') + '</b></span>';
                let pretty = row.details_decoded || '(empty)';
                try { pretty = JSON.stringify(JSON.parse(pretty), null, 2); } catch (e) {}
                bodyEl.textContent = pretty;
            })
            .catch(err => { bodyEl.textContent = 'Network error: ' + (err && err.message ? err.message : ''); });
    }
    copyBt.addEventListener('click', async () => {
        const text = bodyEl.textContent || '';
        try { await navigator.clipboard.writeText(text); }
        catch (e) {
            const ta = document.createElement('textarea'); ta.value = text;
            ta.style.position='fixed'; ta.style.opacity='0';
            document.body.appendChild(ta); ta.select();
            try { document.execCommand('copy'); } catch (_) {}
            document.body.removeChild(ta);
        }
        copyBt.classList.add('copied');
        const o = copyBt.innerHTML;
        copyBt.innerHTML = "<i class='bx bx-check'></i> Copied";
        setTimeout(() => { copyBt.classList.remove('copied'); copyBt.innerHTML = o; }, 1400);
    });

    /* =================== CONFIG MODAL ============================ */
    const cfgOv     = document.getElementById('hsConfigOverlay');
    const cfgBtn    = document.getElementById('hsConfigBtn');
    const cfgClose  = document.getElementById('hsConfigClose');
    const cfgCancel = document.getElementById('hsConfigCancel');
    const cfgSave   = document.getElementById('hsConfigSave');
    const cfgFields = document.getElementById('hsConfigFields');

    function cfgOpen()  { cfgOv.classList.add('show');  document.body.style.overflow = 'hidden'; loadCfg(); }
    function cfgClose1(){ cfgOv.classList.remove('show'); document.body.style.overflow = ''; }
    cfgBtn   .addEventListener('click', cfgOpen);
    cfgClose .addEventListener('click', cfgClose1);
    cfgCancel.addEventListener('click', cfgClose1);
    cfgOv    .addEventListener('click', e => { if (e.target === cfgOv) cfgClose1(); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && cfgOv.classList.contains('show')) cfgClose1(); });

    function loadCfg() {
        cfgFields.innerHTML = '(loading…)';
        const fd = new FormData(); fd.append('action', 'config_load');
        fetch('ajax_admin/health_check.php', { method:'POST', body:fd, credentials:'same-origin' })
            .then(r => r.json())
            .then(j => {
                if (j.status !== 'success') { cfgFields.textContent = j.message || 'Failed to load'; return; }
                renderCfg(j.meta || {}, j.config || {});
            })
            .catch(err => { cfgFields.textContent = 'Network error: ' + (err && err.message ? err.message : ''); });
    }

    function renderCfg(meta, values) {
        /* Group keys by `kind` (integration / kyc / banking / compliance) */
        const sections = {
            'integration': { label: 'Integration Endpoints',   icon: 'bx-link-alt',     fields: [] },
            'kyc':         { label: 'KYC APIs',                icon: 'bx-id-card',      fields: [] },
            'compliance':  { label: 'Compliance Screening',    icon: 'bx-shield-quarter', fields: [] },
            'banking':     { label: 'Banking (Penny-drop)',    icon: 'bx-credit-card',  fields: [] },
            'other':       { label: 'Other',                   icon: 'bx-cube',         fields: [] },
        };
        Object.keys(meta).forEach(k => {
            const m = meta[k]; const kind = m.kind || 'other';
            (sections[kind] || sections.other).fields.push({key:k, ...m});
        });

        let html = '';
        Object.keys(sections).forEach(secKey => {
            const sec = sections[secKey];
            if (!sec.fields.length) return;
            html += '<div class="hcfg-section">';
            html +=   '<div class="hcfg-section-title"><i class="bx ' + sec.icon + '"></i> ' + esc(sec.label) + '</div>';
            sec.fields.forEach(f => {
                const val = (values[f.key] || '');
                const id  = 'cfg_' + f.key;
                html += '<div class="hcfg-field">';
                html +=   '<label for="' + id + '">' + esc(f.label) + '</label>';
                if (f.type === 'textarea') {
                    html += '<textarea id="' + id + '" name="' + esc(f.key) + '" class="hcfg-textarea" placeholder="' + esc(f.placeholder || '') + '">' + esc(val) + '</textarea>';
                } else {
                    html += '<input type="text" id="' + id + '" name="' + esc(f.key) + '" class="hcfg-input" value="' + esc(val) + '" placeholder="' + esc(f.placeholder || '') + '">';
                }
                html += '</div>';
            });
            html += '</div>';
        });
        html = '<div class="hcfg-saved-banner" id="hcfgSavedBanner">✓ Saved. Re-run any component card to use the new inputs.</div>' + html;
        cfgFields.innerHTML = html;

        function esc(s) {
            return String(s ?? '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
        }
    }

    cfgSave.addEventListener('click', () => {
        cfgSave.disabled = true;
        const orig = cfgSave.innerHTML;
        cfgSave.innerHTML = "<i class='bx bx-loader-alt bx-spin'></i> Saving…";

        const fd = new FormData();
        fd.append('action', 'config_save');
        cfgFields.querySelectorAll('input[name], textarea[name]').forEach(el => {
            fd.append(el.name, el.value);
        });
        fetch('ajax_admin/health_check.php', { method:'POST', body:fd, credentials:'same-origin' })
            .then(r => r.json())
            .then(j => {
                if (j.status === 'success') {
                    const ban = document.getElementById('hcfgSavedBanner');
                    if (ban) { ban.classList.add('show'); setTimeout(() => ban.classList.remove('show'), 3500); }
                } else {
                    alert(j.message || 'Save failed');
                }
            })
            .catch(err => alert('Network error: ' + (err && err.message ? err.message : '')))
            .finally(() => {
                cfgSave.disabled = false;
                cfgSave.innerHTML = orig;
            });
    });

    <?php if ($shouldAuto): ?>
    /* 🤖 weekly auto-run trigger — fire-and-forget on page load if last auto > 7 days */
    (function () {
        const fd = new FormData(); fd.append('action', 'run_all'); fd.append('run_kind', 'auto');
        setTimeout(() => {
            fetch('ajax_admin/health_check.php', { method:'POST', body:fd, credentials:'same-origin', keepalive:true })
                .catch(() => {});
        }, 1500);
    })();
    <?php endif; ?>
})();
</script>
