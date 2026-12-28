<?php
/** Back Office - gestion des médicaments, prises et rendez-vous par compte utilisateur. */
$csrf = e($csrfToken ?? '');
$uid = (int)($selectedId ?? 0);
$ownerKey = (string)($selectedOwnerKey ?? ('u' . $uid));
$base = 'index.php?page=admin_rappels&user_id=' . $uid . '&owner_key=' . rawurlencode($ownerKey);
$fmtDate = static fn($v) => $v ? substr((string)$v, 0, 10) : '';
$fmtTime = static fn($v) => $v ? substr((string)$v, 0, 5) : '';
$hours = $editReminder ? array_values(array_filter(explode(',', (string)($editReminder['heures'] ?? $editReminder['heure'])))) : ['08:00'];
$frequency = max(1, min(6, (int)($editReminder['frequence'] ?? count($hours))));
$hours = array_slice(array_pad($hours, $frequency, ''), 0, $frequency);
$rdvDate = $editAppointment ? substr((string)$editAppointment['date_rdv'], 0, 10) : '';
$rdvTime = $editAppointment ? substr((string)$editAppointment['date_rdv'], 11, 5) : '09:00';
?>
<?php if (!empty($flash)): ?>
    <div class="alert alert-<?= ($flash['type'] ?? '') === 'success' ? 'success' : 'danger' ?>"><?= e((string)($t[$flash['message'] ?? ''] ?? ($flash['message'] ?? ''))) ?></div>
<?php endif; ?>
<div class="page-head"><div>
    <nav aria-label="Breadcrumb"><ol class="crumbs"><li><a href="index.php?page=admin"><?= e($t['admin_dashboard'] ?? 'Dashboard') ?></a></li><li aria-current="page"><?= e($t['rap_admin_crumb']) ?></li></ol></nav>
    <h1 class="page-title"><?= e($t['rap_admin_heading']) ?></h1>
    <p class="page-sub"><?= e($t['rap_admin_intro']) ?></p>
</div></div>
<section class="kpi-grid" aria-label="<?= e($t['rap_admin_stats_label']) ?>">
    <div class="kpi"><span class="kpi-label"><?= e($t['rap_admin_kpi_medicines']) ?></span><p class="kpi-value"><?= (int)$stats['reminders'] ?></p></div>
    <div class="kpi"><span class="kpi-label"><?= e($t['rap_admin_kpi_upcoming']) ?></span><p class="kpi-value"><?= (int)$stats['upcoming'] ?></p></div>
    <div class="kpi"><span class="kpi-label"><?= e($t['rap_admin_kpi_adherence']) ?></span><p class="kpi-value"><?= (int)$stats['adherence'] ?>%</p></div>
    <div class="kpi"><span class="kpi-label"><?= e($t['rap_admin_kpi_sent']) ?></span><p class="kpi-value"><?= (int)$stats['sent'] ?></p></div>
</section>
<div class="alert alert-info"><?= e($t['rap_admin_sensitive']) ?></div>
<section class="panel" style="padding:1.25rem;margin-bottom:1.25rem">
    <form method="get" action="index.php" style="display:flex;gap:12px;align-items:end;flex-wrap:wrap">
        <input type="hidden" name="page" value="admin_rappels">
        <div style="min-width:260px;flex:1"><label for="user_id"><?= e($t['rap_admin_user']) ?></label>
            <select class="form-control" id="user_id" name="user_id" required>
                <option value=""><?= e($t['rap_admin_user_choose']) ?></option>
                <?php foreach ($users as $u): ?><option value="<?= (int)$u['id'] ?>" <?= $uid === (int)$u['id'] ? 'selected' : '' ?>><?= e($u['nom']) ?> — <?= e($u['email']) ?></option><?php endforeach; ?>
            </select>
        </div><button class="btn btn-primary" type="submit"><?= e($t['rap_admin_show_account']) ?></button>
    </form>
</section>
<?php if (!$selected): ?>
    <div class="alert alert-info"><?= e($t['rap_admin_pick_first']) ?></div>
<?php else: ?>
    <div class="alert alert-info"><strong><?= e($t['rap_admin_selected']) ?></strong> <?= e($selected['nom']) ?> (<?= e($selected['email']) ?>). <strong><?= e($t['rap_admin_database']) ?></strong> <?= e($databaseName ?? $t['rap_admin_unknown']) ?>.</div>
    <?php if (!empty($owners)): ?>
    <section class="panel" style="padding:1.25rem;margin-bottom:1.25rem">
        <form method="get" action="index.php" style="display:flex;gap:12px;align-items:end;flex-wrap:wrap">
            <input type="hidden" name="page" value="admin_rappels"><input type="hidden" name="user_id" value="<?= $uid ?>">
            <div style="min-width:260px;flex:1"><label for="owner_key"><?= e($t['rap_admin_data_to_show']) ?></label>
                <select class="form-control" id="owner_key" name="owner_key" required>
                    <?php foreach ($owners as $key => $ownerOption): ?>
                        <option value="<?= e($key) ?>" <?= $ownerKey === (string)$key ? 'selected' : '' ?>><?= e($ownerOption['label']) ?><?= !empty($ownerOption['self']) ? ' — ' . e($t['rap_admin_self']) : ' — ' . e($t['rap_admin_family']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div><button class="btn btn-primary" type="submit"><?= e($t['rap_admin_show_data']) ?></button>
        </form>
    </section>
    <?php endif; ?>
    <?php if (!empty($selectedOwner)): ?><div class="alert alert-info"><?= e($t['rap_admin_owner_shown']) ?> <strong><?= e($selectedOwner['label']) ?></strong>. <?= e($t['rap_admin_owner_note']) ?></div><?php endif; ?>

    <section class="panel" style="padding:1.25rem;margin-bottom:1.25rem">
        <h2 class="h4">1. <?= e(sprintf($t['rap_admin_h_medicines'], count($reminders))) ?></h2>
        <form method="post" action="<?= e($base) ?>" novalidate data-validate data-msg-required="<?= e($t['rap_admin_val_required']) ?>" data-msg-label="<?= e($t['rap_admin_val_label']) ?>" data-msg-date="<?= e($t['rap_admin_val_date']) ?>" data-msg-time="<?= e($t['rap_admin_val_time']) ?>" data-msg-after="<?= e($t['rap_admin_val_after']) ?>" data-msg-count="<?= e($t['rap_admin_val_count']) ?>" data-msg-length="<?= e($t['rap_admin_val_length']) ?>" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;margin:1rem 0">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="user_id" value="<?= $uid ?>"><input type="hidden" name="owner_key" value="<?= e($ownerKey) ?>"><input type="hidden" name="admin_action" value="save_reminder"><input type="hidden" name="id" value="<?= (int)($editReminder['id'] ?? 0) ?>">
            <div><label><?= e($t['rap_admin_lbl_medicine']) ?></label><input class="form-control" name="medicament" data-rule="label" maxlength="100" required value="<?= e($editReminder['medicament'] ?? '') ?>"></div>
            <div><label><?= e($t['rap_admin_dosage']) ?></label><input class="form-control" name="dose" type="text" data-rule="dose" required maxlength="50" value="<?= e($editReminder['dose'] ?? '') ?>"></div>
            <div><label><?= e($t['rap_admin_start']) ?></label><input class="form-control" type="date" name="date_debut" id="admin_date_debut" <?= $editReminder ? 'data-rule="date"' : 'min="' . date('Y-m-d') . '" data-rule="future-date"' ?> required value="<?= e($fmtDate($editReminder['date_debut'] ?? date('Y-m-d'))) ?>"></div>
            <div><label><?= e($t['rap_admin_end']) ?></label><input class="form-control" type="date" name="date_fin" <?= $editReminder ? 'data-rule="date"' : 'min="' . date('Y-m-d') . '" data-rule="future-date"' ?> data-after="admin_date_debut" id="admin_date_fin" value="<?= e($fmtDate($editReminder['date_fin'] ?? '')) ?>"></div>
            <div><label><?= e($t['rap_admin_stock']) ?></label><input class="form-control" type="number" min="0" max="9999" data-rule="count" name="stock" value="<?= e((string)($editReminder['stock'] ?? '')) ?>"></div>
            <div><label><?= e($t['rap_admin_units']) ?></label><input class="form-control" type="number" min="1" max="10" data-rule="count" name="unites_par_prise" value="<?= e((string)($editReminder['unites_par_prise'] ?? 1)) ?>"></div>
            <div><label for="admin_frequence"><?= e($t['rap_admin_frequency']) ?></label><input class="form-control" id="admin_frequence" type="number" name="frequence" min="1" max="6" data-rule="count" required value="<?= $frequency ?>"></div>
            <div style="grid-column:1/-1"><label><?= e($t['rap_admin_hours']) ?></label><div id="admin_hours" style="display:flex;gap:8px;flex-wrap:wrap">
                <?php for($i=0;$i<6;$i++): ?><div class="admin-hour-field" data-hour-index="<?= $i ?>" <?= $i >= $frequency ? 'hidden' : '' ?> style="<?= $i < $frequency ? 'display:block' : 'display:none' ?>"><label for="admin_hour_<?= $i ?>"><?= e(sprintf($t['rap_admin_hour_n'], $i + 1)) ?></label><input id="admin_hour_<?= $i ?>" class="form-control" style="max-width:130px" type="time" name="heures[]" data-rule="time" value="<?= e($hours[$i] ?? '') ?>" <?= $i < $frequency ? 'required' : '' ?>></div><?php endfor; ?>
            </div><small><?= e($t['rap_admin_hours_help']) ?></small></div>
            <div style="grid-column:1/-1;display:flex;gap:8px;align-items:center"><button class="btn btn-primary" type="submit"><?= e($editReminder ? $t['rap_admin_save_changes'] : $t['rap_admin_add_medicine']) ?></button><?php if($editReminder): ?><a class="btn btn-light" href="<?= e($base) ?>"><?= e($t['btn_cancel']) ?></a><?php endif; ?></div>
        </form>
        <div class="table-wrap"><table class="table-data table-stack"><thead><tr><th><?= e($t['rap_admin_medicine']) ?></th><th><?= e($t['rap_admin_dosage']) ?></th><th><?= e($t['rap_admin_col_hours']) ?></th><th><?= e($t['rap_admin_period']) ?></th><th><?= e($t['rap_admin_actions']) ?></th></tr></thead><tbody>
        <?php foreach($reminders as $r): ?><tr><td><?= e($r['medicament']) ?></td><td><?= e($r['dose'] ?? '—') ?></td><td><?= e($r['heures'] ?: $fmtTime($r['heure'])) ?></td><td><?= e($fmtDate($r['date_debut'])) ?> → <?= e($fmtDate($r['date_fin']) ?: $t['rap_admin_no_end']) ?></td><td style="white-space:nowrap"><a class="btn btn-sm btn-light" href="<?= e($base.'&edit_reminder='.(int)$r['id']) ?>"><?= e($t['btn_update']) ?></a> <form method="post" action="<?= e($base) ?>" style="display:inline" data-confirm="<?= e($t['rap_admin_confirm_reminder']) ?>"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="user_id" value="<?= $uid ?>"><input type="hidden" name="owner_key" value="<?= e($ownerKey) ?>"><input type="hidden" name="admin_action" value="delete_reminder"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn btn-sm btn-danger" type="submit"><?= e($t['btn_delete']) ?></button></form></td></tr><?php endforeach; ?>
        <?php if(!$reminders): ?><tr><td colspan="5"><?= e($t['rap_admin_none_medicines']) ?></td></tr><?php endif; ?></tbody></table></div>
    </section>

    <section class="panel" style="padding:1.25rem;margin-bottom:1.25rem">
        <h2 class="h4">2. <?= e(sprintf($t['rap_admin_h_intakes'], count($intakes))) ?></h2>
        <?php if(!$reminders): ?><p><?= e($t['rap_admin_intake_need']) ?></p><?php else: ?>
        <form method="post" action="<?= e($base) ?>" novalidate data-validate data-msg-required="<?= e($t['rap_admin_val_required']) ?>" data-msg-date="<?= e($t['rap_admin_val_date']) ?>" data-msg-time="<?= e($t['rap_admin_val_time']) ?>" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px;margin:1rem 0">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="user_id" value="<?= $uid ?>"><input type="hidden" name="owner_key" value="<?= e($ownerKey) ?>"><input type="hidden" name="admin_action" value="save_intake"><input type="hidden" name="id" value="<?= (int)($editIntake['id'] ?? 0) ?>">
            <div><label><?= e($t['rap_admin_medicine']) ?></label><select class="form-control" name="rappel_id" required><?php foreach($reminders as $r): ?><option value="<?= (int)$r['id'] ?>" <?= (int)($editIntake['rappel_id'] ?? 0)===(int)$r['id']?'selected':'' ?>><?= e($r['medicament']) ?></option><?php endforeach; ?></select></div>
            <div><label><?= e($t['rap_admin_intake_date']) ?></label><input class="form-control" type="date" name="date_prise" data-rule="date" required value="<?= e($fmtDate($editIntake['date_prise'] ?? date('Y-m-d'))) ?>"></div>
            <div><label><?= e($t['rap_admin_time']) ?></label><input class="form-control" type="time" name="heure" data-rule="time" required value="<?= e($fmtTime($editIntake['heure'] ?? '09:00')) ?>"></div>
            <div><label><?= e($t['rap_admin_status']) ?></label><select class="form-control" name="statut" required><option value="pris" <?= ($editIntake['statut']??'pris')==='pris'?'selected':'' ?>><?= e($t['rap_admin_taken']) ?></option><option value="oublie" <?= ($editIntake['statut']??'')==='oublie'?'selected':'' ?>><?= e($t['rap_admin_missed']) ?></option></select></div>
            <div style="display:flex;gap:8px;align-items:end"><button class="btn btn-primary" type="submit"><?= e($editIntake ? $t['rap_admin_edit_intake'] : $t['rap_admin_add_intake']) ?></button><?php if($editIntake): ?><a class="btn btn-light" href="<?= e($base) ?>"><?= e($t['btn_cancel']) ?></a><?php endif; ?></div>
        </form><?php endif; ?>
        <div class="table-wrap"><table class="table-data table-stack"><thead><tr><th><?= e($t['rap_admin_medicine']) ?></th><th><?= e($t['rap_admin_date']) ?></th><th><?= e($t['rap_admin_time']) ?></th><th><?= e($t['rap_admin_status']) ?></th><th><?= e($t['rap_admin_actions']) ?></th></tr></thead><tbody>
        <?php foreach($intakes as $p): ?><tr><td><?= e($p['medicament']) ?></td><td><?= e($fmtDate($p['date_prise'])) ?></td><td><?= e($fmtTime($p['heure'])) ?></td><td><?= e($p['statut'] === 'pris' ? $t['rap_admin_taken'] : $t['rap_admin_missed']) ?></td><td style="white-space:nowrap"><a class="btn btn-sm btn-light" href="<?= e($base.'&edit_intake='.(int)$p['id']) ?>"><?= e($t['btn_update']) ?></a> <form method="post" action="<?= e($base) ?>" style="display:inline" data-confirm="<?= e($t['rap_admin_confirm_intake']) ?>"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="user_id" value="<?= $uid ?>"><input type="hidden" name="owner_key" value="<?= e($ownerKey) ?>"><input type="hidden" name="admin_action" value="delete_intake"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button class="btn btn-sm btn-danger" type="submit"><?= e($t['btn_delete']) ?></button></form></td></tr><?php endforeach; ?>
        <?php if(!$intakes): ?><tr><td colspan="5"><?= e($t['rap_admin_none_intakes']) ?></td></tr><?php endif; ?></tbody></table></div>
    </section>

    <section class="panel" style="padding:1.25rem;margin-bottom:1.25rem">
        <h2 class="h4">3. <?= e(sprintf($t['rap_admin_h_rdv'], count($appointments))) ?></h2>
        <form method="post" action="<?= e($base) ?>" novalidate data-validate data-msg-required="<?= e($t['rap_admin_val_required']) ?>" data-msg-label="<?= e($t['rap_admin_val_label']) ?>" data-msg-date="<?= e($t['rap_admin_val_date']) ?>" data-msg-time="<?= e($t['rap_admin_val_time']) ?>" data-msg-length="<?= e($t['rap_admin_val_length']) ?>" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px;margin:1rem 0">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="user_id" value="<?= $uid ?>"><input type="hidden" name="owner_key" value="<?= e($ownerKey) ?>"><input type="hidden" name="admin_action" value="save_appointment"><input type="hidden" name="id" value="<?= (int)($editAppointment['id'] ?? 0) ?>">
            <div><label><?= e($t['rap_admin_reason']) ?></label><input class="form-control" name="titre" data-rule="label" minlength="3" maxlength="150" required value="<?= e($editAppointment['titre'] ?? '') ?>"></div>
            <div><label><?= e($t['rap_admin_date']) ?></label><input class="form-control" type="date" name="date_rdv" <?= $editAppointment ? 'data-rule="date"' : 'min="' . date('Y-m-d') . '" data-rule="future-date"' ?> required value="<?= e($rdvDate ?: date('Y-m-d')) ?>"></div>
            <div><label><?= e($t['rap_admin_time']) ?></label><input class="form-control" type="time" name="heure" data-rule="time" required value="<?= e($rdvTime) ?>"></div>
            <div><label><?= e($t['rap_admin_doctor']) ?></label><input class="form-control" name="medecin" data-rule="label" minlength="2" maxlength="100" required value="<?= e($editAppointment['medecin'] ?? '') ?>"></div>
            <div><label><?= e($t['rap_admin_place']) ?></label><input class="form-control" name="lieu" data-rule="label" minlength="2" maxlength="150" required value="<?= e($editAppointment['lieu'] ?? '') ?>"></div>
            <div><label><?= e($t['rap_admin_status']) ?></label><select class="form-control" name="statut" required><?php foreach(['prevu','fait','annule'] as $k): ?><option value="<?= $k ?>" <?= ($editAppointment['statut']??'prevu')===$k?'selected':'' ?>><?= e($t['rap_status_' . $k]) ?></option><?php endforeach; ?></select></div>
            <div style="grid-column:1/-1"><label><?= e($t['rap_admin_note']) ?></label><input class="form-control" name="note" data-rule="text" maxlength="500" value="<?= e($editAppointment['note'] ?? '') ?>"></div>
            <div style="display:flex;gap:8px;align-items:end"><button class="btn btn-primary" type="submit"><?= e($editAppointment ? $t['rap_admin_save_changes'] : $t['rap_admin_add_rdv']) ?></button><?php if($editAppointment): ?><a class="btn btn-light" href="<?= e($base) ?>"><?= e($t['btn_cancel']) ?></a><?php endif; ?></div>
        </form>
        <div class="table-wrap"><table class="table-data table-stack"><thead><tr><th><?= e($t['rap_admin_title_col']) ?></th><th><?= e($t['rap_admin_datetime']) ?></th><th><?= e($t['rap_admin_doctor']) ?></th><th><?= e($t['rap_admin_status']) ?></th><th><?= e($t['rap_admin_actions']) ?></th></tr></thead><tbody>
        <?php foreach($appointments as $v): ?><tr><td><?= e($v['titre']) ?></td><td><?= e(substr((string)$v['date_rdv'],0,16)) ?></td><td><?= e($v['medecin'] ?? '—') ?></td><td><?= e($t['rap_status_' . $v['statut']] ?? $v['statut']) ?></td><td style="white-space:nowrap"><a class="btn btn-sm btn-light" href="<?= e($base.'&edit_appointment='.(int)$v['id']) ?>"><?= e($t['btn_update']) ?></a> <form method="post" action="<?= e($base) ?>" style="display:inline" data-confirm="<?= e($t['rap_admin_confirm_rdv']) ?>"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="user_id" value="<?= $uid ?>"><input type="hidden" name="owner_key" value="<?= e($ownerKey) ?>"><input type="hidden" name="admin_action" value="delete_appointment"><input type="hidden" name="id" value="<?= (int)$v['id'] ?>"><button class="btn btn-sm btn-danger" type="submit"><?= e($t['btn_delete']) ?></button></form></td></tr><?php endforeach; ?>
        <?php if(!$appointments): ?><tr><td colspan="5"><?= e($t['rap_admin_none_rdv']) ?></td></tr><?php endif; ?></tbody></table></div>
    </section>
<?php endif; ?>


