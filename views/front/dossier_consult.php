<?php
/**
 * views/front/dossier_consult.php
 * MODE CONSULTATION : vue en LECTURE SEULE, pensée pour le médecin.
 * Cette page n'inclut PAS la barre de navigation du site : aucun lien vers le reste du compte.
 * L'email et le code personnel du patient n'y apparaissent jamais.
 * Variables : $pageTitle, $user, $dossier, $groupes, $alertes, $meds, $symptomes, $stats,
 *             $timeline, $flash, $consultIdle
 */
require_once __DIR__ . '/../dossier_helpers.php';
$age = DossierController::age($dossier->getDateNaissance());
$none = '<span class="dm-missing">' . e($t['dm_not_filled']) . '</span>';
?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>" dir="<?= $dir ?>">
<head>
    <?php require_once __DIR__ . '/includes/head.php'; ?>
    <link rel="stylesheet" href="<?= e(asset('assets/css/dossier.css')) ?>">
</head>
<body id="top" class="dm-consult-body">

<header class="dm-consult-bar">
    <div class="container dm-consult-bar-inner">
        <div class="dm-consult-id">
            <img src="assets/front/images/logo-icon.png" alt="LabTrack" class="dm-consult-logo">
            <div>
                <strong><?= e($patientName) ?></strong>
                <span><?= $age !== null ? $age . ' ' . e($t['dm_years']) . ' · ' : '' ?><?= e($t['dm_consult_readonly']) ?></span>
            </div>
        </div>
        <div class="dm-consult-actions">
            <div class="dm-fs" role="group" aria-label="<?= e($t['dm_text_size']) ?>">
                <button type="button" class="btn btn-sm btn-light" data-fs="-1" aria-label="<?= e($t['dm_text_smaller']) ?>">A−</button>
                <button type="button" class="btn btn-sm btn-light" data-fs="1" aria-label="<?= e($t['dm_text_bigger']) ?>">A+</button>
            </div>
            <button type="button" class="btn btn-sm btn-light" data-print><i class="icofont-print mr-1" aria-hidden="true"></i><?= e($t['dm_print']) ?></button>
        </div>
    </div>
</header>

<main class="container dm-page dm-body dm-consult">
    <?php if (!empty($flash)): ?>
        <div class="alert alert-danger" role="alert"><?= e($t[$flash['message']] ?? '') ?></div>
    <?php endif; ?>

    <!-- 1. ESSENTIEL -->
    <section class="dm-essential" aria-labelledby="essTitle">
        <h2 id="essTitle"><i class="icofont-first-aid mr-2" aria-hidden="true"></i><?= e($t['dm_essential']) ?></h2>
        <dl class="dm-ess-grid">
            <div><dt><?= e($t['dm_groupe']) ?></dt><dd><?= $dossier->getGroupeSanguin() !== null ? e($dossier->getGroupeSanguin()) : $none ?></dd></div>
            <div><dt><?= e($t['dm_naissance']) ?></dt><dd><?= $dossier->getDateNaissance() !== null ? e(dmDate($dossier->getDateNaissance())) : $none ?></dd></div>
            <div><dt><?= e($t['dm_allergies']) ?></dt><dd><?= $dossier->getAllergies() !== null ? e($dossier->getAllergies()) : $none ?></dd></div>
            <div><dt><?= e($t['dm_chroniques']) ?></dt><dd><?= $dossier->getMaladiesChroniques() !== null ? e($dossier->getMaladiesChroniques()) : $none ?></dd></div>
            <div><dt><?= e($t['dm_contact']) ?></dt><dd>
                <?= $dossier->getContactNom() !== null ? e($dossier->getContactNom()) . ' · <span dir="ltr">' . e(dmPhone($dossier->getContactTel())) . '</span>' : $none ?>
            </dd></div>
            <div class="dm-ess-wide"><dt><?= e($t['dm_meds_now']) ?></dt><dd>
                <?php if (empty($meds)): ?>
                    <?= e($t['dm_no_meds']) ?>
                <?php else: ?>
                    <ul class="dm-meds">
                        <?php foreach ($meds as $m): ?>
                            <li><i class="icofont-pills" aria-hidden="true"></i> <strong><?= e($m->getTitre()) ?></strong><?= $m->getNotes() !== null ? ' — ' . e(mb_strimwidth($m->getNotes(), 0, 100, '…')) : '' ?>
                                <span class="dm-muted">(<?= e($t['dm_since']) ?> <?= e(dmDate($m->getDateEntree())) ?>)</span></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </dd></div>
        </dl>
    </section>

    <!-- 1 bis. Module Rappels & visites : traitements et rendez-vous (lecture seule) -->
    <?php if (!empty($rappelsMeds) || !empty($rappelsRdv)): ?>
        <section class="dm-section mt-4" aria-labelledby="rapTitle">
            <h2 class="dm-h2" id="rapTitle"><i class="icofont-pills mr-2" aria-hidden="true"></i><?= e($t['dm_consult_rappels_title']) ?></h2>
            <p class="dm-muted"><?= e($t['dm_consult_rappels_note']) ?></p>
            <?php if (!empty($rappelsMeds)): ?>
                <ul class="dm-meds">
                    <?php foreach ($rappelsMeds as $rm): ?>
                        <li><i class="icofont-pills" aria-hidden="true"></i> <strong><?= e($rm['medicament']) ?></strong><?= $rm['dose'] !== '' ? ' · ' . e($rm['dose']) : '' ?>
                            <span class="dm-muted">(<?= e($rm['heures']) ?>)</span></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <?php if (!empty($rappelsRdv)): ?>
                <h3 class="dm-h3 mt-3"><?= e($t['dm_consult_rdv_title']) ?></h3>
                <ul class="dm-meds">
                    <?php foreach ($rappelsRdv as $rv): ?>
                        <li><i class="icofont-calendar" aria-hidden="true"></i> <strong><?= e(dmDate(substr($rv['date_rdv'], 0, 10))) ?> <?= e(substr($rv['date_rdv'], 11, 5)) ?></strong> · <?= e($rv['titre']) ?>
                            <?= !empty($rv['medecin']) ? ' · ' . e($rv['medecin']) : '' ?><?= !empty($rv['lieu']) ? ' · ' . e($rv['lieu']) : '' ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <!-- 2. RÉSULTATS À SURVEILLER -->
    <?php if (!empty($alertes)): ?>
        <section class="dm-alert-box mt-4" aria-labelledby="alertTitle">
            <h2 id="alertTitle"><i class="icofont-exclamation-tringle mr-2" aria-hidden="true"></i><?= e($t['dm_alerts_title']) ?></h2>
            <ul>
                <?php foreach ($alertes as $g): $d = $g['dernier']; ?>
                    <li><strong><?= e($g['titre']) ?></strong> : <?= e(dmNum($d->getValeur())) ?> <?= e((string) $d->getUnite()) ?>
                        <?= dmStatusChip($g['statut'], $t) ?> <?= dmTrend($g['tendance'], $t) ?>
                        <span class="dm-muted">(<?= e(dmDate($d->getDateEntree())) ?>)</span></li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>

    <!-- 3. ANALYSES : dernier résultat, tendance, évolution (dépliable) -->
    <section class="mt-5" aria-labelledby="anTitle">
        <h2 class="dm-h2 mb-3" id="anTitle"><?= e($t['dm_analyses_title']) ?></h2>
        <?php if (empty($groupes)): ?>
            <div class="dm-empty"><p><?= e($t['dm_empty_analyses_ro']) ?></p></div>
        <?php else: ?>
            <?php foreach ($groupes as $g): $d = $g['dernier']; ?>
                <details class="dm-detail dm-analysis-<?= e($g['statut']) ?>">
                    <summary>
                        <span class="dm-analysis-name"><?= e($g['titre']) ?><small><?= $g['nb'] ?> <?= e($g['nb'] > 1 ? $t['dm_results'] : $t['dm_result']) ?></small></span>
                        <span class="dm-analysis-value"><strong><?= e(dmNum($d->getValeur())) ?></strong> <?= e((string) $d->getUnite()) ?></span>
                        <span class="dm-analysis-status"><?= dmStatusChip($g['statut'], $t) ?> <?= dmTrend($g['tendance'], $t) ?></span>
                        <span class="dm-analysis-date"><?= e(dmDate($d->getDateEntree())) ?></span>
                        <span class="dm-analysis-go dm-no-print"><?= e($t['dm_see_evolution']) ?></span>
                    </summary>
                    <div class="dm-detail-body">
                        <?= dmChart($g['items'], $d->getRefMin(), $d->getRefMax(), (string) $d->getUnite(), $t) ?>
                        <table class="table table-sm dm-table">
                            <tbody>
                            <?php foreach (array_reverse($g['items']) as $en): ?>
                                <tr>
                                    <td><?= e(dmDate($en->getDateEntree())) ?></td>
                                    <td><strong><?= e(dmNum($en->getValeur())) ?></strong> <?= e((string) $en->getUnite()) ?></td>
                                    <td><?= dmStatusChip(DossierController::statut($en->getValeur(), $en->getRefMin(), $en->getRefMax()), $t) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </details>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>

    <!-- 4. SYMPTÔMES récents + mode de vie -->
    <div class="row mt-5">
        <div class="col-lg-7 mb-4">
            <h2 class="dm-h2 mb-3"><?= e($t['dm_recent_symptoms']) ?></h2>
            <?php if (empty($symptomes)): ?>
                <div class="dm-empty"><p><?= e($t['dm_no_symptoms']) ?></p></div>
            <?php else: ?>
                <ul class="dm-simple-list">
                    <?php foreach ($symptomes as $s): ?>
                        <li><time datetime="<?= e($s->getDateEntree()) ?>"><?= e(dmDate($s->getDateEntree())) ?></time>
                            <span><strong><?= e($s->getTitre()) ?></strong> <?= dmEntrySummary($s, $t) ?></span></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
        <div class="col-lg-5 mb-4">
            <h2 class="dm-h2 mb-3"><?= e($t['dm_lifestyle_title']) ?></h2>
            <?php if ($stats['sleep_avg'] === null && $stats['sport_week'] === 0): ?>
                <div class="dm-empty"><p><?= e($t['dm_no_lifestyle']) ?></p></div>
            <?php endif; ?>
            <?php if ($stats['sleep_avg'] !== null): ?>
                <div class="dm-stat mb-3"><i class="icofont-bed" aria-hidden="true"></i><div><strong><?= e(dmNum($stats['sleep_avg'])) ?> h</strong><span><?= e($t['dm_sleep_avg']) ?></span></div></div>
            <?php endif; ?>
            <?php if ($stats['sport_week'] > 0): ?>
                <div class="dm-stat"><i class="icofont-runner-alt-1" aria-hidden="true"></i><div><strong><?= (int) $stats['sport_week'] ?> min</strong><span><?= e($t['dm_sport_week']) ?></span></div></div>
            <?php endif; ?>
        </div>
    </div>

    <!-- 5. HISTORIQUE COMPLET (replié par défaut) -->
    <section class="mt-4" aria-labelledby="tlTitle">
        <details class="dm-detail">
            <summary><span class="dm-h2" id="tlTitle"><?= e($t['dm_full_history']) ?> (<?= (int) $timeline['total'] ?>)</span></summary>
            <div class="dm-detail-body">
                <?php if (empty($timeline['rows'])): ?>
                    <p><?= e($t['dm_empty_timeline']) ?></p>
                <?php else: ?>
                    <ul class="dm-simple-list">
                        <?php foreach ($timeline['rows'] as $en): ?>
                            <li><time datetime="<?= e($en->getDateEntree()) ?>"><?= e(dmDate($en->getDateEntree())) ?></time>
                                <span><i class="<?= dmTypeIcon($en->getType()) ?>" aria-hidden="true"></i> <em><?= e($t['dm_type_' . $en->getType()]) ?></em> —
                                    <strong><?= e($en->getTitre()) ?></strong> <?= dmEntrySummary($en, $t) ?></span></li>
                        <?php endforeach; ?>
                    </ul>
                    <?php if ($timeline['total'] > count($timeline['rows'])): ?>
                        <p class="dm-muted"><?= e(sprintf($t['dm_history_cut'], count($timeline['rows']))) ?></p>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </details>
    </section>

    <p class="dm-disclaimer mt-4"><?= e($t['dm_disclaimer']) ?></p>

    <!-- SORTIE du mode consultation : mot de passe du patient -->
    <section class="dm-exit dm-no-print" aria-labelledby="exitTitle">
        <h2 class="dm-h2" id="exitTitle"><i class="icofont-lock mr-2" aria-hidden="true"></i><?= e($t['dm_exit_title']) ?></h2>
        <p><?= e($t['dm_exit_text']) ?></p>
        <form method="POST" action="index.php?page=dossier_consult_exit" class="dm-exit-form" novalidate>
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <label class="sr-only" for="exit_password"><?= e($t['password']) ?></label>
            <input type="password" id="exit_password" name="password" class="form-control" required autocomplete="current-password" placeholder="<?= e($t['password']) ?>">
            <button type="submit" class="btn btn-main btn-round-full"><?= e($t['dm_exit_btn']) ?></button>
        </form>
        <p class="lt-note mt-2"><?= e(sprintf($t['dm_exit_idle'], (int) ($consultIdle / 60))) ?></p>
    </section>
</main>

<script src="<?= e(asset('assets/front/js/labtrack.js')) ?>"></script>
<script src="<?= e(asset('assets/js/dossier.js')) ?>"></script>
</body>
</html>
