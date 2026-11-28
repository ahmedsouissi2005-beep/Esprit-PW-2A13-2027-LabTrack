<?php
/**
 * views/dossier_helpers.php
 * Petites fonctions d'AFFICHAGE du module Dossier médical (comme views/helpers.php) :
 * pastilles de statut, tendance, résumé d'une entrée, graphique d'évolution en SVG.
 * Aucune règle métier ici : le statut et la tendance sont calculés par DossierController.
 * Le graphique est dessiné côté serveur en SVG : aucun script, donc compatible
 * avec la politique de sécurité (CSP) du site.
 */

/** Nombre sans zéros inutiles : 5.40 -> "5.4", 7.00 -> "7" */
function dmNum(?float $v): string
{
    if ($v === null) {
        return '';
    }
    $s = number_format($v, 2, '.', '');
    return rtrim(rtrim($s, '0'), '.');
}

/** AAAA-MM-JJ -> JJ/MM/AAAA */
function dmDate(?string $d): string
{
    if ($d === null || $d === '') {
        return '';
    }
    $ts = strtotime($d);
    return $ts === false ? e($d) : date('d/m/Y', $ts);
}

/** 8 chiffres -> "98 123 456" */
function dmPhone(?string $tel): string
{
    if ($tel === null || strlen($tel) !== 8) {
        return (string) $tel;
    }
    return substr($tel, 0, 2) . ' ' . substr($tel, 2, 3) . ' ' . substr($tel, 5, 3);
}

/** Visages de l'échelle d'intensité (1 = très léger, 5 = très fort) */
function dmFaces(): array
{
    return [1 => '😀', 2 => '🙂', 3 => '😐', 4 => '😟', 5 => '😣'];
}

/** Icône icofont de chaque type d'entrée */
function dmTypeIcon(string $type): string
{
    $icons = [
        'analyse'      => 'icofont-blood',
        'medicament'   => 'icofont-pills',
        'symptome'     => 'icofont-thermometer',
        'sommeil'      => 'icofont-bed',
        'alimentation' => 'icofont-restaurant',
        'sport'        => 'icofont-runner-alt-1',
        'visite'       => 'icofont-stethoscope',
        'note'         => 'icofont-notepad',
    ];
    return $icons[$type] ?? 'icofont-notepad';
}

/**
 * Pastille de statut d'un résultat. Le sens est donné par un symbole ET un mot
 * (jamais par la couleur seule) : ▼ en dessous, ▲ au-dessus, ✓ normal.
 */
function dmStatusChip(string $statut, array $t): string
{
    $map = [
        'bas'    => ['▼', $t['dm_status_bas'] ?? ''],
        'eleve'  => ['▲', $t['dm_status_eleve'] ?? ''],
        'normal' => ['✓', $t['dm_status_normal'] ?? ''],
    ];
    if (!isset($map[$statut])) {
        return '';
    }
    return '<span class="dm-chip dm-chip-' . e($statut) . '"><span aria-hidden="true">' . $map[$statut][0] . '</span> ' . e($map[$statut][1]) . '</span>';
}

/** Tendance entre les deux derniers résultats : flèche + mot + pourcentage */
function dmTrend(?array $tendance, array $t): string
{
    if ($tendance === null) {
        return '';
    }
    $arrows = ['up' => '↗', 'down' => '↘', 'flat' => '→'];
    $dir = $tendance['dir'];
    $pct = $dir === 'flat' ? '' : ' ' . ($tendance['pct'] > 0 ? '+' : '') . dmNum((float) $tendance['pct']) . ' %';
    return '<span class="dm-trend dm-trend-' . e($dir) . '"><span aria-hidden="true">' . $arrows[$dir] . '</span> '
        . e($t['dm_trend_' . $dir] ?? '') . e($pct) . '</span>';
}

/** Résumé lisible d'une entrée (HTML déjà échappé) selon son type */
function dmEntrySummary(EntreeModel $en, array $t): string
{
    $h = '';
    switch ($en->getType()) {
        case 'analyse':
            $h .= '<strong>' . e(dmNum($en->getValeur())) . ' ' . e((string) $en->getUnite()) . '</strong>';
            if ($en->getRefMin() !== null && $en->getRefMax() !== null) {
                $h .= ' <span class="dm-ref">' . e($t['dm_ref']) . ' ' . e(dmNum($en->getRefMin())) . ' – ' . e(dmNum($en->getRefMax())) . '</span>';
            }
            $h .= ' ' . dmStatusChip(DossierController::statut($en->getValeur(), $en->getRefMin(), $en->getRefMax()), $t);
            break;
        case 'sommeil':
            $h .= '<strong>' . e(dmNum($en->getValeur())) . ' h</strong>';
            break;
        case 'sport':
            $h .= '<strong>' . e(dmNum($en->getValeur())) . ' min</strong>';
            break;
        case 'symptome':
            $n = (int) $en->getIntensite();
            $faces = dmFaces();
            $h .= '<span class="dm-face" aria-hidden="true">' . ($faces[$n] ?? '') . '</span> <strong>' . e($t['dm_int_' . $n] ?? '') . '</strong>';
            break;
        case 'medicament':
            if ($en->getDateFin() === null) {
                $h .= '<span class="dm-chip dm-chip-normal">' . e($t['dm_in_progress']) . '</span> ' . e($t['dm_since']) . ' ' . e(dmDate($en->getDateEntree()));
            } else {
                $h .= e($t['dm_from']) . ' ' . e(dmDate($en->getDateEntree())) . ' ' . e($t['dm_to']) . ' ' . e(dmDate($en->getDateFin()));
                if ($en->getDateFin() >= date('Y-m-d')) {
                    $h .= ' <span class="dm-chip dm-chip-normal">' . e($t['dm_in_progress']) . '</span>';
                }
            }
            break;
    }
    if ($en->getNotes() !== null) {
        $h .= ($h !== '' ? '<div class="dm-notes">' : '<div class="dm-notes dm-notes-only">') . e(mb_strimwidth($en->getNotes(), 0, 160, '…')) . '</div>';
    }
    return $h;
}

/**
 * Graphique d'évolution d'un résultat d'analyse (SVG).
 * $items : EntreeModel[] triés du plus ancien au plus récent.
 * La zone verte représente la plage normale ; les points ont la couleur de leur statut
 * et une infobulle (date et valeur).
 */
function dmChart(array $items, ?float $refMin, ?float $refMax, string $unit, array $t): string
{
    $pts = [];
    foreach ($items as $it) {
        if ($it->getValeur() !== null) {
            $pts[] = ['ts' => (int) strtotime($it->getDateEntree()), 'v' => $it->getValeur(), 'e' => $it];
        }
    }
    if (empty($pts)) {
        return '';
    }
    $W = 640; $H = 240; $L = 54; $R = 18; $T = 16; $B = 34;
    $vals = array_column($pts, 'v');
    $lo = min($vals);
    $hi = max($vals);
    if ($refMin !== null) { $lo = min($lo, $refMin); }
    if ($refMax !== null) { $hi = max($hi, $refMax); }
    if ($hi - $lo < 0.0001) { $lo -= 1; $hi += 1; }
    $pad = ($hi - $lo) * 0.12;
    $loBase = $lo;
    $lo -= $pad;
    $hi += $pad;
    if ($loBase >= 0 && $lo < 0) { $lo = 0; }

    $tsMin = $pts[0]['ts'];
    $tsMax = $pts[count($pts) - 1]['ts'];
    $x = function (int $ts) use ($tsMin, $tsMax, $L, $W, $R): float {
        if ($tsMax === $tsMin) {
            return ($L + ($W - $R)) / 2;
        }
        return $L + ($ts - $tsMin) / ($tsMax - $tsMin) * ($W - $L - $R);
    };
    $y = function (float $v) use ($hi, $lo, $T, $H, $B): float {
        return $T + ($hi - $v) / ($hi - $lo) * ($H - $T - $B);
    };
    $f = fn(float $n): string => number_format($n, 1, '.', '');

    $svg = '<svg class="dm-chart" viewBox="0 0 ' . $W . ' ' . $H . '" role="img" aria-label="'
        . e(sprintf($t['dm_chart_label'], count($pts), $unit)) . '" preserveAspectRatio="xMidYMid meet">';

    // Zone normale
    if ($refMin !== null && $refMax !== null) {
        $svg .= '<rect class="dm-band" x="' . $L . '" y="' . $f($y($refMax)) . '" width="' . ($W - $L - $R)
            . '" height="' . $f($y($refMin) - $y($refMax)) . '"><title>' . e($t['dm_normal_zone']) . '</title></rect>';
    }
    // Graduations
    for ($i = 0; $i <= 3; $i++) {
        $v = $lo + ($hi - $lo) * $i / 3;
        $svg .= '<line class="dm-grid" x1="' . $L . '" x2="' . ($W - $R) . '" y1="' . $f($y($v)) . '" y2="' . $f($y($v)) . '"/>'
            . '<text class="dm-axis" x="' . ($L - 8) . '" y="' . $f($y($v) + 4) . '" text-anchor="end">' . e(dmNum(round($v, 2))) . '</text>';
    }
    // Dates
    $svg .= '<text class="dm-axis" x="' . $f($x($tsMin)) . '" y="' . ($H - 10) . '" text-anchor="' . (count($pts) > 1 ? 'start' : 'middle') . '">' . e(dmDate($pts[0]['e']->getDateEntree())) . '</text>';
    if (count($pts) > 1) {
        $svg .= '<text class="dm-axis" x="' . $f($x($tsMax)) . '" y="' . ($H - 10) . '" text-anchor="end">' . e(dmDate($pts[count($pts) - 1]['e']->getDateEntree())) . '</text>';
    }
    // Courbe
    if (count($pts) > 1) {
        $line = [];
        foreach ($pts as $p) {
            $line[] = $f($x($p['ts'])) . ',' . $f($y($p['v']));
        }
        $svg .= '<polyline class="dm-line" points="' . implode(' ', $line) . '"/>';
    }
    // Points
    foreach ($pts as $p) {
        $en = $p['e'];
        $statut = DossierController::statut($en->getValeur(), $en->getRefMin(), $en->getRefMax());
        $svg .= '<circle class="dm-dot dm-dot-' . e($statut) . '" cx="' . $f($x($p['ts'])) . '" cy="' . $f($y($p['v'])) . '" r="5">'
            . '<title>' . e(dmDate($en->getDateEntree()) . ' : ' . dmNum($p['v']) . ' ' . $unit) . '</title></circle>';
    }
    return $svg . '</svg>';
}

/** Mini courbe (sans axes) pour la liste des analyses */
function dmSparkline(array $values): string
{
    if (count($values) < 2) {
        return '';
    }
    $W = 96; $H = 28; $p = 4;
    $lo = min($values);
    $hi = max($values);
    $span = ($hi - $lo) < 0.0001 ? 1.0 : ($hi - $lo);
    $n = count($values);
    $pts = [];
    foreach (array_values($values) as $i => $v) {
        $px = $p + $i * ($W - 2 * $p) / ($n - 1);
        $py = $p + ($hi - $v) / $span * ($H - 2 * $p);
        $pts[] = number_format($px, 1, '.', '') . ',' . number_format($py, 1, '.', '');
    }
    $last = explode(',', $pts[$n - 1]);
    return '<svg class="dm-spark" viewBox="0 0 ' . $W . ' ' . $H . '" aria-hidden="true" focusable="false">'
        . '<polyline points="' . implode(' ', $pts) . '"/><circle cx="' . $last[0] . '" cy="' . $last[1] . '" r="3"/></svg>';
}

/**
 * Attributs à placer sur un <form> pour activer la validation JavaScript du module
 * (assets/js/dossier.js) avec les messages dans la langue courante.
 */
function dmValidationAttrs(array $t): string
{
    $messages = [
        'required'  => 'err_field_required',
        'date'      => 'dm_js_date',
        'future'    => 'dm_js_date_future',
        'number'    => 'dm_js_number',
        'range'     => 'dm_js_range',
        'name'      => 'err_nom',
        'phone'     => 'dm_js_phone',
        'after'     => 'dm_js_after',
        'refpair'   => 'dm_js_refpair',
        'contact'   => 'dm_js_contact',
        'maxlen'    => 'dm_js_maxlen',
        'intensity' => 'dm_js_intensity',
    ];
    $html = 'novalidate data-dform';
    foreach ($messages as $name => $key) {
        $html .= ' data-msg-' . $name . '="' . e($t[$key] ?? '') . '"';
    }
    return $html;
}
