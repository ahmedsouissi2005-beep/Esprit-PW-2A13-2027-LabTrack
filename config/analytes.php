<?php
/**
 * config/analytes.php
 * Catalogue des analyses de sang courantes (module Analyses, Ismail).
 *
 * Pour chaque analyse : le nom enregistré (label, en français : c'est aussi le titre de l'analyse dans
 * le Dossier médical, pour que son graphique d'évolution regroupe les résultats), les noms qu'on trouve sur les bilans tunisiens (aliases, écrits en
 * minuscules sans accents), l'unité habituelle et la plage normale de l'adulte dans cette unité.
 * Les textes simples (ce que c'est, si c'est haut, si c'est bas, question au médecin) sont dans
 * config/lang/analyses/<langue>.php : an_<code>_name, _what, _high, _low, _question.
 *
 * Les plages sont indicatives : la plage imprimée sur le bilan du laboratoire est toujours
 * prioritaire (le lecteur de bilan la reprend quand elle est écrite).
 */
return [
    'glycemie'          => ['label' => 'Glycémie à jeun', 'aliases' => ['glycemie a jeun', 'glycemie', 'glucose', 'glucosemie'], 'unit' => 'g/L', 'min' => 0.70, 'max' => 1.10],
    'hba1c'             => ['label' => 'HbA1c', 'aliases' => ['hemoglobine glyquee', 'hemoglobine glycquee', 'hba1c', 'hb a1c'], 'unit' => '%', 'min' => 4.0, 'max' => 5.6],
    'cholesterol_total' => ['label' => 'Cholestérol total', 'aliases' => ['cholesterol total', 'cholesterolemie', 'cholesterol'], 'unit' => 'g/L', 'min' => 1.20, 'max' => 2.00],
    'hdl'               => ['label' => 'HDL cholestérol', 'aliases' => ['hdl cholesterol', 'cholesterol hdl', 'hdl-c', 'hdl'], 'unit' => 'g/L', 'min' => 0.40, 'max' => 1.00],
    'ldl'               => ['label' => 'LDL cholestérol', 'aliases' => ['ldl cholesterol', 'cholesterol ldl', 'ldl-c', 'ldl'], 'unit' => 'g/L', 'min' => 0.50, 'max' => 1.60],
    'triglycerides'     => ['label' => 'Triglycérides', 'aliases' => ['triglycerides', 'triglyceride'], 'unit' => 'g/L', 'min' => 0.35, 'max' => 1.50],
    'creatinine'        => ['label' => 'Créatinine', 'aliases' => ['creatininemie', 'creatinine'], 'unit' => 'mg/L', 'min' => 6, 'max' => 12],
    'uree'              => ['label' => 'Urée', 'aliases' => ['uree sanguine', 'uree', 'azotemie'], 'unit' => 'g/L', 'min' => 0.15, 'max' => 0.45],
    'acide_urique'      => ['label' => 'Acide urique', 'aliases' => ['acide urique', 'uricemie'], 'unit' => 'mg/L', 'min' => 25, 'max' => 70],
    'hemoglobine'       => ['label' => 'Hémoglobine', 'aliases' => ['hemoglobine', 'hgb'], 'unit' => 'g/dL', 'min' => 12, 'max' => 16],
    'leucocytes'        => ['label' => 'Globules blancs', 'aliases' => ['globules blancs', 'leucocytes', 'gb'], 'unit' => '/mm³', 'min' => 4000, 'max' => 10000],
    'plaquettes'        => ['label' => 'Plaquettes', 'aliases' => ['plaquettes', 'plt'], 'unit' => '/mm³', 'min' => 150000, 'max' => 400000],
    'ferritine'         => ['label' => 'Ferritine', 'aliases' => ['ferritinemie', 'ferritine'], 'unit' => 'ng/mL', 'min' => 15, 'max' => 150],
    'tsh'               => ['label' => 'TSH', 'aliases' => ['thyreostimuline', 'tsh us', 'tsh'], 'unit' => 'mUI/L', 'min' => 0.4, 'max' => 4.0],
    'vitamine_d'        => ['label' => 'Vitamine D', 'aliases' => ['25 oh vitamine d', '25-oh vitamine d', '25 oh d', 'vitamine d', 'vit d'], 'unit' => 'ng/mL', 'min' => 30, 'max' => 100],
    'crp'               => ['label' => 'CRP', 'aliases' => ['proteine c reactive', 'crp us', 'crp'], 'unit' => 'mg/L', 'min' => 0, 'max' => 5],
    'potassium'         => ['label' => 'Potassium', 'aliases' => ['potassium', 'kaliemie'], 'unit' => 'mmol/L', 'min' => 3.5, 'max' => 5.0],
    'sodium'            => ['label' => 'Sodium', 'aliases' => ['sodium', 'natremie'], 'unit' => 'mmol/L', 'min' => 135, 'max' => 145],
    'alat'              => ['label' => 'ALAT (TGP)', 'aliases' => ['transaminases alat', 'alat', 'tgp', 'sgpt', 'alt'], 'unit' => 'UI/L', 'min' => 7, 'max' => 40],
];
