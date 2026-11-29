<?php
/**
 * views/analyses_helpers.php
 * Petites fonctions d'affichage du module Analyses sanguines (Ismail).
 * Le sens d'un résultat est toujours donné par un symbole ET un mot, jamais par la couleur seule.
 */

/** Nombre à la française : 1,34 ; 250 000 ; sans zéros inutiles */
function anNum(?float $v): string
{
    if ($v === null) {
        return '';
    }
    $dec = abs($v - round($v)) < 1e-9 ? 0 : (abs($v * 10 - round($v * 10)) < 1e-9 ? 1 : (abs($v * 100 - round($v * 100)) < 1e-9 ? 2 : 3));
    return number_format($v, $dec, ',', "\u{202F}");
}

/** Valeur pour un champ de formulaire (point décimal, sans espace) */
function anInput($v): string
{
    if ($v === null || $v === '') {
        return '';
    }
    if (is_string($v)) {
        return $v;
    }
    return rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
}

/** 2026-11-12 -> 12/11/2026 */
function anDate(?string $d): string
{
    if (!$d) {
        return '';
    }
    $x = DateTime::createFromFormat('Y-m-d', substr($d, 0, 10));
    return $x ? $x->format('d/m/Y') : $d;
}

/** Plage normale lisible : "0,70 – 1,10", "< 5", "> 30", ou "" */
function anRange(?float $min, ?float $max): string
{
    if ($min !== null && $max !== null) {
        return $min == 0.0 ? '< ' . anNum($max) : anNum($min) . ' – ' . anNum($max);
    }
    if ($max !== null) {
        return '< ' . anNum($max);
    }
    return $min !== null ? '> ' . anNum($min) : '';
}

/** Pastille : ▼ Bas, ✓ Normal, ▲ Élevé, ? Sans plage */
function anChip(string $statut, array $t): string
{
    $map = [
        'bas'     => ['▼', $t['an_status_bas'] ?? ''],
        'eleve'   => ['▲', $t['an_status_eleve'] ?? ''],
        'normal'  => ['✓', $t['an_status_normal'] ?? ''],
        'inconnu' => ['?', $t['an_status_inconnu'] ?? ''],
    ];
    [$sym, $word] = $map[$statut] ?? $map['inconnu'];
    return '<span class="an-chip an-chip-' . e($statut) . '"><span aria-hidden="true">' . $sym . '</span> ' . e($word) . '</span>';
}

/**
 * Jauge : zone normale au milieu, marqueur à la position de la valeur.
 * La position est un style inline (permis par la CSP du site) : la jauge s'affiche sans JavaScript.
 */
function anGauge(ResultatModel $r, array $t): string
{
    $pct = $r->gaugePercent();
    if ($pct === null) {
        return '';
    }
    $label = sprintf($t['an_gauge_label'] ?? '%s', anNum($r->getValeur()) . ' ' . $r->getUnite(), anRange($r->getRefMin(), $r->getRefMax()));
    return '<div class="an-gauge" role="img" aria-label="' . e($label) . '">'
        . '<span class="an-gauge-low"></span><span class="an-gauge-normal"></span><span class="an-gauge-high"></span>'
        . '<span class="an-gauge-mark an-mark-' . e($r->getStatut()) . '" style="inset-inline-start:' . round($pct, 1) . '%"></span>'
        . '</div>'
        . '<div class="an-gauge-scale" aria-hidden="true"><span>' . e(anNum($r->getRefMin())) . '</span><span>' . e(anNum($r->getRefMax())) . '</span></div>';
}

/** Mini-courbe des valeurs successives (SVG, sans JavaScript) */
function anSpark(array $values): string
{
    if (count($values) < 2) {
        return '';
    }
    $W = 90;
    $H = 26;
    $min = min($values);
    $max = max($values);
    $span = $max - $min ?: 1;
    $n = count($values);
    $pts = [];
    foreach (array_values($values) as $i => $v) {
        $pts[] = round(3 + $i * ($W - 6) / ($n - 1), 1) . ',' . round($H - 3 - ($v - $min) / $span * ($H - 6), 1);
    }
    [$lx, $ly] = explode(',', end($pts));
    return '<svg class="an-spark" viewBox="0 0 ' . $W . ' ' . $H . '" width="' . $W . '" height="' . $H . '" aria-hidden="true" focusable="false">'
        . '<polyline points="' . implode(' ', $pts) . '"/><circle cx="' . $lx . '" cy="' . $ly . '" r="3"/></svg>';
}

/** Évolution : flèche + pourcentage + verdict ("se rapproche de la normale") */
function anEvo(?array $evo, array $t, bool $withVerdict = true): string
{
    if ($evo === null) {
        return '<span class="an-muted">—</span>';
    }
    $arrow = ['up' => '↗', 'down' => '↘', 'same' => '→'][$evo['dir']];
    $pct = $evo['pct'] !== null ? ($evo['pct'] > 0 ? '+' : '') . number_format($evo['pct'], 0, ',', ' ') . ' %' : '';
    $html = '<span class="an-evo"><span aria-hidden="true">' . $arrow . '</span> ' . e($t['an_dir_' . $evo['dir']] ?? '') . ($pct !== '' ? ' (' . e($pct) . ')' : '') . '</span>';
    if ($withVerdict && $evo['verdict'] !== 'neutral') {
        $html .= ' <span class="an-verdict an-verdict-' . e($evo['verdict']) . '">' . e($t['an_verdict_' . $evo['verdict']] ?? '') . '</span>';
    }
    return $html;
}

/** Sélecteur "Bilans de :" (moi ou un profil à charge), partagé par les pages du module */
function anOwnerPicker(array $owners, string $ownerKey, string $page, array $t): string
{
    if (count($owners) < 2) {
        return '';
    }
    $html = '<form method="GET" action="index.php" class="an-owner mb-4"><input type="hidden" name="page" value="' . e($page) . '">'
        . '<label for="an-owner"><i class="icofont-users-alt-4 mr-1" aria-hidden="true"></i>' . e($t['an_owner_label']) . '</label>'
        . '<select id="an-owner" name="owner" class="form-control form-control-sm" data-autosubmit-select>';
    foreach ($owners as $key => $o) {
        $html .= '<option value="' . e($key) . '"' . ($ownerKey === $key ? ' selected' : '') . '>'
            . e($o['self'] ? $t['an_owner_me'] : sprintf($t['an_owner_dependent'], $o['label'], $o['family'])) . '</option>';
    }
    return $html . '</select><noscript><button type="submit" class="btn btn-sm btn-main">OK</button></noscript></form>';
}
