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
    <nav aria-label="Breadcrumb"><ol class="crumbs"><li><a href="index.php?page=admin"><?= e($t['admin_dashboard'] ?? 'Dashboard') ?></a></li><li aria-current="page">Rappels et visites</li></ol></nav>
    <h1 class="page-title">Gestion des rappels et visites</h1>
    <p class="page-sub">Choisis un compte puis son propriétaire (compte personnel ou profil familial) pour gérer les mêmes données que dans le Front Office.</p>
</div></div>
<section class="kpi-grid" aria-label="Statistiques générales">
    <div class="kpi"><span class="kpi-label">Médicaments actifs</span><p class="kpi-value"><?= (int)$stats['reminders'] ?></p></div>
    <div class="kpi"><span class="kpi-label">Rendez-vous à venir</span><p class="kpi-value"><?= (int)$stats['upcoming'] ?></p></div>
    <div class="kpi"><span class="kpi-label">Observance estimée</span><p class="kpi-value"><?= (int)$stats['adherence'] ?>%</p></div>
    <div class="kpi"><span class="kpi-label">Rappels envoyés</span><p class="kpi-value"><?= (int)$stats['sent'] ?></p></div>
</section>
<div class="alert alert-info">Les informations médicales sont sensibles : cette page est réservée aux administrateurs autorisés. Sélectionne uniquement le compte que tu dois gérer.</div>
<section class="panel" style="padding:1.25rem;margin-bottom:1.25rem">
    <form method="get" action="index.php" style="display:flex;gap:12px;align-items:end;flex-wrap:wrap">
        <input type="hidden" name="page" value="admin_rappels">
        <div style="min-width:260px;flex:1"><label for="user_id">Utilisateur</label>
            <select class="form-control" id="user_id" name="user_id" required>
                <option value="">-- Sélectionner un utilisateur --</option>
                <?php foreach ($users as $u): ?><option value="<?= (int)$u['id'] ?>" <?= $uid === (int)$u['id'] ? 'selected' : '' ?>><?= e($u['nom']) ?> — <?= e($u['email']) ?></option><?php endforeach; ?>
            </select>
        </div><button class="btn btn-primary" type="submit">Afficher le compte</button>
    </form>
</section>
<?php if (!$selected): ?>
    <div class="alert alert-info">Sélectionne un utilisateur pour afficher ses données médicales.</div>
<?php else: ?>
    <div class="alert alert-info"><strong>Compte sélectionné :</strong> <?= e($selected['nom']) ?> (<?= e($selected['email']) ?>). <strong>Base active :</strong> <?= e($databaseName ?? 'inconnue') ?>.</div>
    <?php if (!empty($owners)): ?>
    <section class="panel" style="padding:1.25rem;margin-bottom:1.25rem">
        <form method="get" action="index.php" style="display:flex;gap:12px;align-items:end;flex-wrap:wrap">
            <input type="hidden" name="page" value="admin_rappels"><input type="hidden" name="user_id" value="<?= $uid ?>">
            <div style="min-width:260px;flex:1"><label for="owner_key">Données à afficher</label>
                <select class="form-control" id="owner_key" name="owner_key" required>
                    <?php foreach ($owners as $key => $ownerOption): ?>
                        <option value="<?= e($key) ?>" <?= $ownerKey === (string)$key ? 'selected' : '' ?>><?= e($ownerOption['label']) ?><?= !empty($ownerOption['self']) ? ' — compte personnel' : ' — profil familial' ?></option>
                    <?php endforeach; ?>
                </select>
            </div><button class="btn btn-primary" type="submit">Afficher ces données</button>
        </form>
    </section>
    <?php endif; ?>
    <?php if (!empty($selectedOwner)): ?><div class="alert alert-info">Propriétaire affiché : <strong><?= e($selectedOwner['label']) ?></strong>. Les médicaments, prises et rendez-vous ci-dessous sont ceux de ce propriétaire et sont enregistrés dans les mêmes tables que le Front Office.</div><?php endif; ?>

    <section class="panel" style="padding:1.25rem;margin-bottom:1.25rem">
        <h2 class="h4">1. Médicaments de ce propriétaire (<?= count($reminders) ?>)</h2>
        <form method="post" action="<?= e($base) ?>" novalidate data-validate data-msg-required="Ce champ est obligatoire." data-msg-label="Saisis au moins 2 caractères valides." data-msg-date="Saisis une date valide." data-msg-time="Saisis une heure valide." data-msg-after="La date de fin doit être égale ou postérieure à la date de début." data-msg-count="Saisis un nombre entier dans la plage autorisée." data-msg-length="La longueur du texte est invalide." style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;margin:1rem 0">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="user_id" value="<?= $uid ?>"><input type="hidden" name="owner_key" value="<?= e($ownerKey) ?>"><input type="hidden" name="admin_action" value="save_reminder"><input type="hidden" name="id" value="<?= (int)($editReminder['id'] ?? 0) ?>">
            <div><label>Nom du médicament</label><input class="form-control" name="medicament" data-rule="label" maxlength="100" required value="<?= e($editReminder['medicament'] ?? '') ?>"></div>
            <div><label>Dosage</label><input class="form-control" name="dose" type="text" data-rule="dose" required maxlength="50" value="<?= e($editReminder['dose'] ?? '') ?>"></div>
            <div><label>Date de début</label><input class="form-control" type="date" name="date_debut" id="admin_date_debut" <?= $editReminder ? 'data-rule="date"' : 'min="' . date('Y-m-d') . '" data-rule="future-date"' ?> required value="<?= e($fmtDate($editReminder['date_debut'] ?? date('Y-m-d'))) ?>"></div>
            <div><label>Date de fin (facultative)</label><input class="form-control" type="date" name="date_fin" <?= $editReminder ? 'data-rule="date"' : 'min="' . date('Y-m-d') . '" data-rule="future-date"' ?> data-after="admin_date_debut" id="admin_date_fin" value="<?= e($fmtDate($editReminder['date_fin'] ?? '')) ?>"></div>
            <div><label>Stock (facultatif)</label><input class="form-control" type="number" min="0" max="9999" data-rule="count" name="stock" value="<?= e((string)($editReminder['stock'] ?? '')) ?>"></div>
            <div><label>Unités par prise (facultatif)</label><input class="form-control" type="number" min="1" max="10" data-rule="count" name="unites_par_prise" value="<?= e((string)($editReminder['unites_par_prise'] ?? 1)) ?>"></div>
            <div><label for="admin_frequence">Fréquence (prises par jour)</label><input class="form-control" id="admin_frequence" type="number" name="frequence" min="1" max="6" data-rule="count" required value="<?= $frequency ?>"></div>
            <div style="grid-column:1/-1"><label>Heures de prise</label><div id="admin_hours" style="display:flex;gap:8px;flex-wrap:wrap">
                <?php for($i=0;$i<6;$i++): ?><div class="admin-hour-field" data-hour-index="<?= $i ?>" <?= $i >= $frequency ? 'hidden' : '' ?> style="<?= $i < $frequency ? 'display:block' : 'display:none' ?>"><label for="admin_hour_<?= $i ?>">Heure <?= $i+1 ?></label><input id="admin_hour_<?= $i ?>" class="form-control" style="max-width:130px" type="time" name="heures[]" data-rule="time" value="<?= e($hours[$i] ?? '') ?>" <?= $i < $frequency ? 'required' : '' ?>></div><?php endfor; ?>
            </div><small>Le nombre d'horaires suit automatiquement la fréquence.</small></div>
            <div style="grid-column:1/-1;display:flex;gap:8px;align-items:center"><button class="btn btn-primary" type="submit"><?= $editReminder ? 'Enregistrer les modifications' : 'Ajouter le médicament' ?></button><?php if($editReminder): ?><a class="btn btn-light" href="<?= e($base) ?>">Annuler</a><?php endif; ?></div>
        </form>
        <div class="table-wrap"><table class="table-data table-stack"><thead><tr><th>Médicament</th><th>Dosage</th><th>Heures</th><th>Période</th><th>Actions</th></tr></thead><tbody>
        <?php foreach($reminders as $r): ?><tr><td><?= e($r['medicament']) ?></td><td><?= e($r['dose'] ?? '—') ?></td><td><?= e($r['heures'] ?: $fmtTime($r['heure'])) ?></td><td><?= e($fmtDate($r['date_debut'])) ?> → <?= e($fmtDate($r['date_fin']) ?: 'Sans fin') ?></td><td style="white-space:nowrap"><a class="btn btn-sm btn-light" href="<?= e($base.'&edit_reminder='.(int)$r['id']) ?>">Modifier</a> <form method="post" action="<?= e($base) ?>" style="display:inline" onsubmit="return confirm('Supprimer ce médicament et toutes ses prises ?')"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="user_id" value="<?= $uid ?>"><input type="hidden" name="owner_key" value="<?= e($ownerKey) ?>"><input type="hidden" name="admin_action" value="delete_reminder"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn btn-sm btn-danger" type="submit">Supprimer</button></form></td></tr><?php endforeach; ?>
        <?php if(!$reminders): ?><tr><td colspan="5">Aucun médicament enregistré.</td></tr><?php endif; ?></tbody></table></div>
    </section>

    <section class="panel" style="padding:1.25rem;margin-bottom:1.25rem">
        <h2 class="h4">2. Prises liées à ses médicaments (<?= count($intakes) ?> dernières prises, maximum 500)</h2>
        <?php if(!$reminders): ?><p>Ajoute d'abord un médicament pour pouvoir enregistrer une prise.</p><?php else: ?>
        <form method="post" action="<?= e($base) ?>" novalidate data-validate data-msg-required="Ce champ est obligatoire." data-msg-date="Saisis une date valide." data-msg-time="Saisis une heure valide." style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px;margin:1rem 0">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="user_id" value="<?= $uid ?>"><input type="hidden" name="owner_key" value="<?= e($ownerKey) ?>"><input type="hidden" name="admin_action" value="save_intake"><input type="hidden" name="id" value="<?= (int)($editIntake['id'] ?? 0) ?>">
            <div><label>Médicament</label><select class="form-control" name="rappel_id" required><?php foreach($reminders as $r): ?><option value="<?= (int)$r['id'] ?>" <?= (int)($editIntake['rappel_id'] ?? 0)===(int)$r['id']?'selected':'' ?>><?= e($r['medicament']) ?></option><?php endforeach; ?></select></div>
            <div><label>Date de prise</label><input class="form-control" type="date" name="date_prise" data-rule="date" required value="<?= e($fmtDate($editIntake['date_prise'] ?? date('Y-m-d'))) ?>"></div>
            <div><label>Heure</label><input class="form-control" type="time" name="heure" data-rule="time" required value="<?= e($fmtTime($editIntake['heure'] ?? '09:00')) ?>"></div>
            <div><label>Statut</label><select class="form-control" name="statut" required><option value="pris" <?= ($editIntake['statut']??'pris')==='pris'?'selected':'' ?>>Prise confirmée</option><option value="oublie" <?= ($editIntake['statut']??'')==='oublie'?'selected':'' ?>>Oubliée</option></select></div>
            <div style="display:flex;gap:8px;align-items:end"><button class="btn btn-primary" type="submit"><?= $editIntake?'Modifier la prise':'Ajouter la prise' ?></button><?php if($editIntake): ?><a class="btn btn-light" href="<?= e($base) ?>">Annuler</a><?php endif; ?></div>
        </form><?php endif; ?>
        <div class="table-wrap"><table class="table-data table-stack"><thead><tr><th>Médicament</th><th>Date</th><th>Heure</th><th>Statut</th><th>Actions</th></tr></thead><tbody>
        <?php foreach($intakes as $p): ?><tr><td><?= e($p['medicament']) ?></td><td><?= e($fmtDate($p['date_prise'])) ?></td><td><?= e($fmtTime($p['heure'])) ?></td><td><?= $p['statut']==='pris'?'Prise confirmée':'Oubliée' ?></td><td style="white-space:nowrap"><a class="btn btn-sm btn-light" href="<?= e($base.'&edit_intake='.(int)$p['id']) ?>">Modifier</a> <form method="post" action="<?= e($base) ?>" style="display:inline" onsubmit="return confirm('Supprimer cette prise ?')"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="user_id" value="<?= $uid ?>"><input type="hidden" name="owner_key" value="<?= e($ownerKey) ?>"><input type="hidden" name="admin_action" value="delete_intake"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button class="btn btn-sm btn-danger" type="submit">Supprimer</button></form></td></tr><?php endforeach; ?>
        <?php if(!$intakes): ?><tr><td colspan="5">Aucune prise enregistrée.</td></tr><?php endif; ?></tbody></table></div>
    </section>

    <section class="panel" style="padding:1.25rem;margin-bottom:1.25rem">
        <h2 class="h4">3. Rendez-vous de ce propriétaire (<?= count($appointments) ?>)</h2>
        <form method="post" action="<?= e($base) ?>" novalidate data-validate data-msg-required="Ce champ est obligatoire." data-msg-label="Saisis au moins 2 caractères valides." data-msg-date="Saisis une date valide." data-msg-time="Saisis une heure valide." data-msg-length="La longueur du texte est invalide." style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px;margin:1rem 0">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="user_id" value="<?= $uid ?>"><input type="hidden" name="owner_key" value="<?= e($ownerKey) ?>"><input type="hidden" name="admin_action" value="save_appointment"><input type="hidden" name="id" value="<?= (int)($editAppointment['id'] ?? 0) ?>">
            <div><label>Titre / motif</label><input class="form-control" name="titre" data-rule="label" minlength="3" maxlength="150" required value="<?= e($editAppointment['titre'] ?? '') ?>"></div>
            <div><label>Date</label><input class="form-control" type="date" name="date_rdv" <?= $editAppointment ? 'data-rule="date"' : 'min="' . date('Y-m-d') . '" data-rule="future-date"' ?> required value="<?= e($rdvDate ?: date('Y-m-d')) ?>"></div>
            <div><label>Heure</label><input class="form-control" type="time" name="heure" data-rule="time" required value="<?= e($rdvTime) ?>"></div>
            <div><label>Médecin</label><input class="form-control" name="medecin" data-rule="label" minlength="2" maxlength="100" required value="<?= e($editAppointment['medecin'] ?? '') ?>"></div>
            <div><label>Lieu</label><input class="form-control" name="lieu" data-rule="label" minlength="2" maxlength="150" required value="<?= e($editAppointment['lieu'] ?? '') ?>"></div>
            <div><label>Statut</label><select class="form-control" name="statut" required><?php foreach(['prevu'=>'Prévu','fait'=>'Fait','annule'=>'Annulé'] as $k=>$v): ?><option value="<?= $k ?>" <?= ($editAppointment['statut']??'prevu')===$k?'selected':'' ?>><?= $v ?></option><?php endforeach; ?></select></div>
            <div style="grid-column:1/-1"><label>Note</label><input class="form-control" name="note" data-rule="text" maxlength="500" value="<?= e($editAppointment['note'] ?? '') ?>"></div>
            <div style="display:flex;gap:8px;align-items:end"><button class="btn btn-primary" type="submit"><?= $editAppointment?'Enregistrer les modifications':'Ajouter le rendez-vous' ?></button><?php if($editAppointment): ?><a class="btn btn-light" href="<?= e($base) ?>">Annuler</a><?php endif; ?></div>
        </form>
        <div class="table-wrap"><table class="table-data table-stack"><thead><tr><th>Titre</th><th>Date et heure</th><th>Médecin</th><th>Statut</th><th>Actions</th></tr></thead><tbody>
        <?php foreach($appointments as $v): ?><tr><td><?= e($v['titre']) ?></td><td><?= e(substr((string)$v['date_rdv'],0,16)) ?></td><td><?= e($v['medecin'] ?? '—') ?></td><td><?= e($v['statut']) ?></td><td style="white-space:nowrap"><a class="btn btn-sm btn-light" href="<?= e($base.'&edit_appointment='.(int)$v['id']) ?>">Modifier</a> <form method="post" action="<?= e($base) ?>" style="display:inline" onsubmit="return confirm('Supprimer ce rendez-vous ?')"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="user_id" value="<?= $uid ?>"><input type="hidden" name="owner_key" value="<?= e($ownerKey) ?>"><input type="hidden" name="admin_action" value="delete_appointment"><input type="hidden" name="id" value="<?= (int)$v['id'] ?>"><button class="btn btn-sm btn-danger" type="submit">Supprimer</button></form></td></tr><?php endforeach; ?>
        <?php if(!$appointments): ?><tr><td colspan="5">Aucun rendez-vous enregistré.</td></tr><?php endif; ?></tbody></table></div>
    </section>
<?php endif; ?>


