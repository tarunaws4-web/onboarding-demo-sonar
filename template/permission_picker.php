<?php
/**
 * ============================================================================
 *  Permission picker partial — drop-in for admin_register.php / update_user.php.
 *
 *  Inputs (set before including):
 *      $pp_selected_role     string  current role ('user' or 'admin')
 *      $pp_selected_perms    array   keys that should start checked (default [])
 *      $pp_role_select_id    string  DOM id of the role <select> on the page
 *                                    (we listen on it to toggle visibility).
 *                                    Default: 'inputRole'
 *      $pp_field_name        string  POST field name. Default: 'permissions[]'
 *      $pp_default_views_on  bool    When checked-state is empty AND role=user,
 *                                    default all view_* keys to ON. Default true.
 *
 *  Output:
 *      A <div id="ppPanel"> with two collapsible sections (Views / Actions),
 *      each containing toggle chips that map to checkbox inputs named
 *      $pp_field_name.
 *
 *  Requires: lib/permissions_helper.php already required by caller.
 * ============================================================================ */

if (!function_exists('perm_views_catalog')) {
    /* Defensive: caller forgot to include helper. */
    return;
}

$pp_selected_role    = $pp_selected_role    ?? 'user';
$pp_selected_perms   = $pp_selected_perms   ?? [];
$pp_role_select_id   = $pp_role_select_id   ?? 'inputRole';
$pp_field_name       = $pp_field_name       ?? 'permissions[]';
$pp_default_views_on = $pp_default_views_on ?? true;

$pp_views   = perm_views_catalog();
$pp_actions = perm_actions_catalog();

/* If no selection passed AND we want sensible defaults, pre-check all views. */
if (empty($pp_selected_perms) && $pp_default_views_on) {
    $pp_selected_perms = array_keys($pp_views);
}
$pp_set = array_flip($pp_selected_perms);
?>

<style>
    /* permission picker — scoped */
    .pp-panel { margin-top: 4px; }
    .pp-panel.is-hidden { display: none; }
    .pp-section { margin-bottom: 18px; }
    .pp-section-head {
        display: flex; align-items: center; justify-content: space-between;
        margin-bottom: 10px;
    }
    .pp-section-title {
        display: inline-flex; align-items: center; gap: 8px;
        font-size: 11.5px; font-weight: 800; letter-spacing: 0.8px;
        text-transform: uppercase; color: #0e1726;
    }
    .pp-section-title i {
        width: 22px; height: 22px; border-radius: 7px;
        background: #eff6ff; color: #1d4ed8;
        display: grid; place-items: center; font-size: 14px;
    }
    .pp-section-title.is-action i { background: #fff7ed; color: #c2410c; }
    .pp-bulk-link {
        font-size: 11px; font-weight: 600; color: #3b82f6;
        background: none; border: none; cursor: pointer; padding: 0;
    }
    .pp-bulk-link:hover { text-decoration: underline; }

    .pp-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 8px;
    }
    @media (max-width: 600px) {
        .pp-grid { grid-template-columns: 1fr; }
    }

    .pp-chip {
        position: relative;
        display: flex; align-items: center; gap: 9px;
        padding: 10px 12px;
        background: #f8fafc;
        border: 1px solid #e6eaf2;
        border-radius: 10px;
        cursor: pointer;
        transition: 0.18s ease;
        user-select: none;
    }
    .pp-chip:hover { background: #f1f5f9; border-color: #cbd5e1; }
    .pp-chip input { position: absolute; opacity: 0; pointer-events: none; }
    .pp-tick {
        width: 18px; height: 18px; border-radius: 6px;
        border: 1.5px solid #cbd5e1; background: #fff;
        display: grid; place-items: center;
        flex-shrink: 0;
        transition: 0.18s;
    }
    .pp-tick i { font-size: 13px; color: transparent; }
    .pp-chip-label {
        font-size: 12.5px; font-weight: 600; color: #334155;
        line-height: 1.3;
    }
    .pp-chip.is-on { background: #eff6ff; border-color: #93c5fd; }
    .pp-chip.is-on .pp-tick { background: #2563eb; border-color: #2563eb; }
    .pp-chip.is-on .pp-tick i { color: #fff; }
    .pp-chip.is-on .pp-chip-label { color: #1d4ed8; }

    .pp-chip.is-action.is-on { background: #fff7ed; border-color: #fed7aa; }
    .pp-chip.is-action.is-on .pp-tick { background: #ea580c; border-color: #ea580c; }
    .pp-chip.is-action.is-on .pp-chip-label { color: #c2410c; }

    .pp-help {
        font-size: 11.5px; color: #64748b;
        margin: 4px 0 14px; line-height: 1.45;
    }
    .pp-banner {
        font-size: 11.5px; color: #475569;
        background: #f1f5f9;
        border: 1px dashed #cbd5e1;
        border-radius: 10px;
        padding: 9px 12px;
        margin-bottom: 14px;
        display: flex; align-items: center; gap: 8px;
    }
    .pp-banner i { font-size: 16px; color: #64748b; }
</style>

<div class="pp-panel<?= ($pp_selected_role === 'admin') ? ' is-hidden' : '' ?>" id="ppPanel" data-role-target="<?= htmlspecialchars($pp_role_select_id) ?>">

    <div class="pp-banner">
        <i class="bx bx-info-circle"></i>
        Choose what this user can see and do. <b>Admins</b> get every permission automatically.
    </div>

    <!-- VIEWS -->
    <div class="pp-section">
        <div class="pp-section-head">
            <div class="pp-section-title"><i class="bx bx-show"></i> Views</div>
            <button type="button" class="pp-bulk-link" data-pp-bulk="view">Select all views</button>
        </div>
        <div class="pp-help">Pages this user is allowed to open.</div>
        <div class="pp-grid">
            <?php foreach ($pp_views as $key => $label):
                $on = isset($pp_set[$key]); ?>
                <label class="pp-chip<?= $on ? ' is-on' : '' ?>">
                    <input type="checkbox" name="<?= htmlspecialchars($pp_field_name) ?>"
                           value="<?= htmlspecialchars($key) ?>" <?= $on ? 'checked' : '' ?>>
                    <span class="pp-tick"><i class="bx bx-check"></i></span>
                    <span class="pp-chip-label"><?= htmlspecialchars($label) ?></span>
                </label>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- ACTIONS -->
    <div class="pp-section">
        <div class="pp-section-head">
            <div class="pp-section-title is-action"><i class="bx bx-zap"></i> Actions</div>
            <button type="button" class="pp-bulk-link" data-pp-bulk="act">Select all actions</button>
        </div>
        <div class="pp-help">Mutating operations — anything that changes data.</div>
        <div class="pp-grid">
            <?php foreach ($pp_actions as $key => $label):
                $on = isset($pp_set[$key]); ?>
                <label class="pp-chip is-action<?= $on ? ' is-on' : '' ?>">
                    <input type="checkbox" name="<?= htmlspecialchars($pp_field_name) ?>"
                           value="<?= htmlspecialchars($key) ?>" <?= $on ? 'checked' : '' ?>>
                    <span class="pp-tick"><i class="bx bx-check"></i></span>
                    <span class="pp-chip-label"><?= htmlspecialchars($label) ?></span>
                </label>
            <?php endforeach; ?>
        </div>
    </div>

</div>

<script>
(function () {
    var panel = document.getElementById('ppPanel');
    if (!panel) return;

    var roleSelId = panel.getAttribute('data-role-target') || 'inputRole';
    var roleSel = document.getElementById(roleSelId);

    /* toggle visibility based on role select */
    function syncPanelVisibility() {
        if (!roleSel) return;
        if (roleSel.value === 'admin') panel.classList.add('is-hidden');
        else                            panel.classList.remove('is-hidden');
    }
    if (roleSel) roleSel.addEventListener('change', syncPanelVisibility);
    syncPanelVisibility();

    /* chip on/off visual state mirrors checkbox */
    panel.querySelectorAll('.pp-chip input[type="checkbox"]').forEach(function (cb) {
        cb.addEventListener('change', function () {
            cb.closest('.pp-chip').classList.toggle('is-on', cb.checked);
        });
    });

    /* bulk "select all" toggles per section */
    panel.querySelectorAll('[data-pp-bulk]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var prefix = btn.getAttribute('data-pp-bulk'); // 'view' or 'act'
            var inputs = panel.querySelectorAll('.pp-chip input[type="checkbox"]');
            // detect whether ALL of this group are already on → toggle off
            var groupInputs = [];
            inputs.forEach(function (cb) {
                if (cb.value.indexOf(prefix + '_') === 0) groupInputs.push(cb);
            });
            var allOn = groupInputs.length > 0 && groupInputs.every(function (cb) { return cb.checked; });
            var target = !allOn;
            groupInputs.forEach(function (cb) {
                cb.checked = target;
                cb.closest('.pp-chip').classList.toggle('is-on', target);
            });
            btn.textContent = target
                ? (prefix === 'view' ? 'Deselect all views' : 'Deselect all actions')
                : (prefix === 'view' ? 'Select all views'   : 'Select all actions');
        });
    });
})();
</script>
