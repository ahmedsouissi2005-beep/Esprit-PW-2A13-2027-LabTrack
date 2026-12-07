<?php
/**
 * What-If/backend/services/MedicalContext.php
 * Lien en lecture seule entre le module « Et si… » et le Dossier médical :
 *  - uniquement le dossier du compte connecté (jamais celui d'un autre compte ni d'un proche) ;
 *  - lu avec l'API publique de DossierController (findDossierByUser, entriesOf,
 *    medicamentsEnCours, ownersFor, remindersFromRappels) : aucune requête sur ses tables ici ;
 *  - rien n'est écrit dans le dossier et rien n'est inventé : une donnée absente reste absente ;
 *  - aucune interprétation médicale : les données sont montrées telles quelles, avec leur date.
 *
 * Utilisé seulement par le formulaire « Préparer mon programme » : réponses pré-remplies et avertissement
 * quand le dossier signale un traitement, une maladie chronique ou des symptômes récents. Ces données ne
 * sont jamais envoyées à Gemini telles quelles : le patient voit les réponses pré-remplies et choisit de
 * les garder, de les corriger ou de les effacer avant l'envoi. L'assistant What-If ne lit pas le dossier.
 */
class MedicalContext
{
    public const DAYS = 30;          // symptômes notés pendant les 30 derniers jours
    public const SYMPTOMS_MAX = 5;

    /** Résumé du dossier du compte, ou un résumé vide (has_dossier = false) s'il n'a pas de dossier */
    public static function forUser(int $userId): array
    {
        $ctx = [
            'has_dossier' => false,
            'age'         => null,   // années (date de naissance du dossier)
            'allergies'   => '',
            'chroniques'  => '',
            'symptoms'    => [],     // [['titre', 'date'], ...] du plus récent au plus ancien
            'medicaments' => [],     // [['titre', 'dose'], ...] traitements en cours (dossier + rappels)
        ];
        if ($userId <= 0 || !class_exists('DossierController')) {
            return $ctx;
        }
        $dc = new DossierController();
        $dossier = $dc->findDossierByUser($userId);
        if (!$dossier || $dossier->getUserId() !== $userId) {
            return $ctx;
        }
        $id = $dossier->getId();
        $since = date('Y-m-d', strtotime('-' . self::DAYS . ' days'));

        $ctx['has_dossier'] = true;
        $ctx['age'] = DossierController::age($dossier->getDateNaissance());
        $ctx['allergies'] = trim((string) $dossier->getAllergies());
        $ctx['chroniques'] = trim((string) $dossier->getMaladiesChroniques());

        foreach ($dc->entriesOf($id, 'symptome') as $e) {
            if ($e->getDateEntree() >= $since && count($ctx['symptoms']) < self::SYMPTOMS_MAX) {
                $ctx['symptoms'][] = ['titre' => $e->getTitre(), 'date' => $e->getDateEntree()];
            }
        }

        // Traitements en cours : ceux du dossier, puis ceux des Rappels (même nom gardé une seule fois)
        $seen = [];
        foreach ($dc->medicamentsEnCours($id) as $e) {
            $dose = $e->getValeur() !== null ? rtrim(rtrim(number_format($e->getValeur(), 2, '.', ''), '0'), '.') . ' ' . (string) $e->getUnite() : '';
            $seen[mb_strtolower(trim($e->getTitre()))] = true;
            $ctx['medicaments'][] = ['titre' => $e->getTitre(), 'dose' => trim($dose)];
        }
        $owner = $dc->ownersFor($userId)['u' . $userId] ?? null;
        foreach ($owner ? $dc->remindersFromRappels($owner) : [] as $r) {
            $key = mb_strtolower(trim($r['medicament']));
            if ($key !== '' && !isset($seen[$key])) {
                $seen[$key] = true;
                $ctx['medicaments'][] = ['titre' => $r['medicament'], 'dose' => trim($r['dose'])];
            }
        }
        return $ctx;
    }

    /** Le dossier signale un traitement, une maladie chronique ou des symptômes récents */
    public static function needsCaution(array $ctx): bool
    {
        return $ctx['has_dossier'] && ($ctx['medicaments'] || $ctx['chroniques'] !== '' || $ctx['symptoms']);
    }

    /** Liste lisible des traitements en cours (« Levothyrox 75 µg, Doliprane ») */
    public static function medicamentsText(array $ctx): string
    {
        return implode(', ', array_map(fn($m) => trim($m['titre'] . ' ' . $m['dose']), $ctx['medicaments']));
    }
}
