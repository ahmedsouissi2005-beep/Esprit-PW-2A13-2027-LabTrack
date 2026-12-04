<?php
/**
 * views/back/pages/analyses_admin.php
 * Backoffice - Analyses sanguines : chiffres globaux seulement.
 * Secret médical : aucun nom de patient, aucun résultat individuel n'est affiché ici.
 * Variables : $stats, $byCode, $unknown, $months, $catalog, $flash
 */
$svg = fn(string $d): string => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>';
$maxMonth = max(1, max($months));
?>
<link rel="stylesheet" href="<?= e(asset('assets/css/analyses.css')) ?>">
<?php if (!empty($flash)): ?>
    <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'danger' ?>"><?= e($t[$flash['message']] ?? '') ?></div>
<?php endif; ?>

<div class="page-head">
    <div>
        <nav aria-label="Breadcrumb"><ol class="crumbs"><li><a href="index.php?page=admin"><?= $t['admin_dashboard'] ?></a></li><li aria-current="page"><?= $t['mod_analyses'] ?></li></ol></nav>
        <h1 class="page-title"><?= $t['an_admin_title'] ?></h1>
        <p class="page-sub"><?= $t['an_admin_sub'] ?></p>
    </div>
</div>

<section class="kpi-grid" aria-label="<?= e($t['an_admin_title']) ?>">
    <div class="kpi">
        <div class="kpi-top"><span class="kpi-icon tone-teal"><?= $svg('<path d="M12 2.7C8 7.5 6 10.8 6 13.5a6 6 0 0 0 12 0c0-2.7-2-6-6-10.8z"/>') ?></span><span class="kpi-label"><?= $t['an_admin_bilans'] ?></span></div>
        <p class="kpi-value"><?= (int) $stats['bilans'] ?></p>
        <p class="kpi-note"><?= sprintf($t['an_admin_people'], (int) $stats['people'], (int) $stats['dependents']) ?></p>
    </div>
    <div class="kpi">
        <div class="kpi-top"><span class="kpi-icon tone-info"><?= $svg('<path d="M3 3v18h18"/><path d="m7 15 4-4 3 3 5-6"/>') ?></span><span class="kpi-label"><?= $t['an_admin_results'] ?></span></div>
        <p class="kpi-value"><?= (int) $stats['results'] ?></p>
        <p class="kpi-note"><?= sprintf($t['an_admin_catalog_pct'], (int) $stats['catalogPct']) ?></p>
    </div>
    <div class="kpi">
        <div class="kpi-top"><span class="kpi-icon tone-amber"><?= $svg('<path d="M12 9v4M12 17h.01"/><path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/>') ?></span><span class="kpi-label"><?= $t['an_admin_abnormal'] ?></span></div>
        <p class="kpi-value"><?= (int) $stats['abnormal'] ?></p>
        <p class="kpi-note"><?= $stats['bilans'] > 0 ? (int) round($stats['abnormal'] / $stats['bilans'] * 100) : 0 ?>% <?= $t['an_admin_of_bilans'] ?></p>
    </div>
    <div class="kpi">
        <div class="kpi-top"><span class="kpi-icon tone-green"><?= $svg('<path d="M21.4 11.6 12.2 20.8a6 6 0 0 1-8.5-8.5l9.2-9.2a4 4 0 0 1 5.7 5.7l-9.2 9.2a2 2 0 0 1-2.8-2.8l8.5-8.5"/>') ?></span><span class="kpi-label"><?= $t['an_admin_files'] ?></span></div>
        <p class="kpi-value"><?= (int) $stats['files'] ?></p>
        <p class="kpi-note"><?= $t['an_admin_files_note'] ?></p>
    </div>
</section>

<div class="alert alert-info"><?= $t['an_admin_privacy'] ?></div>

<section class="panel">
    <h2 class="panel-title"><?= $t['an_admin_ai_title'] ?></h2>
    <?php if ($aiEnabled): ?>
        <p><span class="badge badge-success"><?= $t['an_admin_ai_on'] ?></span> <?= sprintf($t['an_admin_ai_limit'], (int) $aiLimit) ?></p>
        <?php if (!empty($aiKeys)): ?>
            <p class="<?= $aiKeys['ready'] === 0 ? 'text-danger' : '' ?>"><?= sprintf($t['an_admin_ai_keys'], (int) $aiKeys['total'], (int) $aiKeys['ready']) ?></p>
        <?php endif; ?>
    <?php else: ?>
        <p><span class="badge badge-secondary"><?= $t['an_admin_ai_off'] ?></span> <?= $t['an_admin_ai_off_help'] ?></p>
    <?php endif; ?>
    <ul class="an-unknown">
        <?php foreach (['lecture' => 'an_admin_ai_reads', 'explication' => 'an_admin_ai_explains', 'question' => 'an_admin_ai_questions'] as $type => $key): $m = $aiMonth[$type] ?? ['n' => 0, 'fail' => 0]; ?>
            <li><?= $t[$key] ?> : <strong><?= (int) $m['n'] ?></strong><?= $m['fail'] > 0 ? ' (' . sprintf($t['an_admin_ai_failed'], (int) $m['fail']) . ')' : '' ?></li>
        <?php endforeach; ?>
    </ul>
</section>

<div class="an-admin-grid">
    <section class="panel">
        <h2 class="panel-title"><?= $t['an_admin_months'] ?></h2>
        <ul class="an-bars">
            <?php foreach ($months as $m => $n): ?>
                <li>
                    <span class="an-bar-label"><?= e(substr($m, 5, 2) . '/' . substr($m, 0, 4)) ?></span>
                    <span class="an-bar"><span class="an-bar-fill" style="width:<?= round($n / $maxMonth * 100) ?>%"></span></span>
                    <span class="an-bar-value"><?= (int) $n ?></span>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>

    <section class="panel">
        <h2 class="panel-title"><?= $t['an_admin_unknown'] ?></h2>
        <p class="page-sub"><?= $t['an_admin_unknown_sub'] ?></p>
        <?php if (!$unknown): ?>
            <p><?= $t['an_admin_unknown_none'] ?></p>
        <?php else: ?>
            <ul class="an-unknown"><?php foreach ($unknown as $u): ?><li><?= e($u['nom']) ?> <span class="badge">×<?= (int) $u['n'] ?></span></li><?php endforeach; ?></ul>
        <?php endif; ?>
    </section>
</div>

<section class="panel">
    <h2 class="panel-title"><?= $t['an_admin_by_code'] ?></h2>
    <div class="table-wrap">
        <table class="table-data table-stack">
            <caption class="visually-hidden"><?= $t['an_admin_by_code'] ?></caption>
            <thead>
            <tr>
                <th scope="col"><?= $t['an_col_analysis'] ?></th>
                <th scope="col"><?= $t['an_admin_col_count'] ?></th>
                <th scope="col"><?= $t['an_admin_col_abnormal'] ?></th>
                <th scope="col"><?= $t['an_admin_col_range'] ?></th>
            </tr>
            </thead>
            <tbody>
            <?php if (!$byCode): ?>
                <tr><td colspan="4"><?= $t['an_admin_empty'] ?></td></tr>
            <?php endif; ?>
            <?php foreach ($byCode as $row): $a = $catalog[$row['code']] ?? null; $pct = $row['n'] > 0 ? (int) round($row['hors'] / $row['n'] * 100) : 0; ?>
                <tr>
                    <td data-label="<?= e($t['an_col_analysis']) ?>"><?= e($t['an_' . $row['code'] . '_name'] ?? ($a['label'] ?? $row['code'])) ?></td>
                    <td data-label="<?= e($t['an_admin_col_count']) ?>"><?= (int) $row['n'] ?></td>
                    <td data-label="<?= e($t['an_admin_col_abnormal']) ?>"><?= (int) $row['hors'] ?> (<?= $pct ?>%)</td>
                    <td data-label="<?= e($t['an_admin_col_range']) ?>"><?= $a ? e(anRange((float) $a['min'], (float) $a['max']) . ' ' . $a['unit']) : '' ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
