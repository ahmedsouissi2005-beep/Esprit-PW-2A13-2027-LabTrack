<?php
/**
 * What-If/backend/models/AlimentModel.php
 * Entité "aliment" du catalogue du Coach IA (table etsi_coach_aliment), gérée par
 * l'administrateur. Chaque aliment appartient à une catégorie (clé étrangère categorie_id,
 * nom de la catégorie lu par jointure). Les aliments actifs sont proposés à l'IA pour
 * composer les repas ; leurs allergènes complètent la vérification des programmes.
 * Valeurs nutritionnelles pour 100 g.
 */
class AlimentModel
{
    private int $id = 0;
    private int $categorieId = 0;
    private string $categorieNom = '';
    /** Rôle de la catégorie dans l'assiette (CategorieModel::ROLES), lu par jointure */
    private string $categorieRole = 'autre';
    private array $noms = ['fr' => '', 'ar' => '', 'en' => ''];
    private int $kcal = 0;
    private float $proteines = 0.0;
    private float $glucides = 0.0;
    private float $lipides = 0.0;
    private string $portion = '';
    private string $allergenes = '';
    private bool $local = true;
    private bool $actif = true;

    public function getId(): int { return $this->id; }
    public function getCategorieId(): int { return $this->categorieId; }
    public function getCategorieNom(): string { return $this->categorieNom; }
    public function getCategorieRole(): string { return $this->categorieRole; }

    /** Nom court (sans la précision entre parenthèses) : « Couscous complet (cuit) » -> « Couscous complet » */
    public function getNomCourt(string $lang = 'fr'): string
    {
        return trim(preg_replace('/\s*\(.*\)$/u', '', $this->getNom($lang)));
    }

    /** Une protéine animale : poisson, œuf ou viande (selon les allergènes notés) */
    public function estPoisson(): bool { return in_array('poisson', $this->getAllergenesListe(), true); }
    public function estOeuf(): bool { return (bool) array_intersect(['œuf', 'oeuf', 'œufs', 'oeufs'], $this->getAllergenesListe()); }
    public function getKcal(): int { return $this->kcal; }
    public function getProteines(): float { return $this->proteines; }
    public function getGlucides(): float { return $this->glucides; }
    public function getLipides(): float { return $this->lipides; }
    public function getPortion(): string { return $this->portion; }
    public function getAllergenes(): string { return $this->allergenes; }
    public function isLocal(): bool { return $this->local; }
    public function isActif(): bool { return $this->actif; }

    public function getNom(string $lang = 'fr'): string
    {
        return ($this->noms[$lang] ?? '') !== '' ? $this->noms[$lang] : $this->noms['fr'];
    }

    public function getNomBrut(string $lang): string { return $this->noms[$lang] ?? ''; }

    /** Allergènes sous forme de liste (minuscules, sans espaces inutiles) */
    public function getAllergenesListe(): array
    {
        return array_values(array_filter(array_map(fn($a) => mb_strtolower(trim($a)), explode(',', $this->allergenes)), 'strlen'));
    }

    /** Calories calculées à partir des macros (4 kcal/g protéines et glucides, 9 kcal/g lipides) */
    public function kcalDesMacros(): float
    {
        return 4 * $this->proteines + 4 * $this->glucides + 9 * $this->lipides;
    }

    public function setId(int $id): void { $this->id = $id; }
    public function setCategorieId(int $id): void { $this->categorieId = $id; }
    public function setCategorieNom(string $nom): void { $this->categorieNom = $nom; }
    public function setNom(string $lang, string $nom): void { $this->noms[$lang] = $nom; }
    public function setKcal(int $kcal): void { $this->kcal = $kcal; }
    public function setProteines(float $g): void { $this->proteines = $g; }
    public function setGlucides(float $g): void { $this->glucides = $g; }
    public function setLipides(float $g): void { $this->lipides = $g; }
    public function setPortion(string $portion): void { $this->portion = $portion; }
    public function setAllergenes(string $allergenes): void { $this->allergenes = $allergenes; }
    public function setLocal(bool $local): void { $this->local = $local; }
    public function setActif(bool $actif): void { $this->actif = $actif; }

    public static function fromArray(array $row): self
    {
        $a = new self();
        $a->setId((int) $row['id']);
        $a->setCategorieId((int) $row['categorie_id']);
        $a->setCategorieNom((string) ($row['categorie_nom'] ?? ''));
        $a->categorieRole = (string) ($row['categorie_role'] ?? 'autre');
        foreach (['fr', 'ar', 'en'] as $lang) {
            $a->setNom($lang, (string) ($row['nom_' . $lang] ?? ''));
        }
        $a->setKcal((int) $row['kcal']);
        $a->setProteines((float) $row['proteines']);
        $a->setGlucides((float) $row['glucides']);
        $a->setLipides((float) $row['lipides']);
        $a->setPortion((string) ($row['portion_habituelle'] ?? ''));
        $a->setAllergenes((string) ($row['allergenes'] ?? ''));
        $a->setLocal((bool) ($row['est_local'] ?? true));
        $a->setActif((bool) ($row['actif'] ?? true));
        return $a;
    }
}
