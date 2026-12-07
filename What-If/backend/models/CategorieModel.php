<?php
/**
 * What-If/backend/models/CategorieModel.php
 * Entité "catégorie d'aliments" du Coach IA (table etsi_coach_categorie), gérée par
 * l'administrateur. Une catégorie regroupe plusieurs aliments (etsi_coach_aliment.categorie_id).
 */
class CategorieModel
{
    /**
     * Rôle des aliments de la catégorie dans l'assiette, utilisé par le mode « règles »
     * (CoachRuleGenerator) pour composer les repas ; « autre » = jamais utilisé automatiquement.
     */
    public const ROLES = ['legumes', 'fruits', 'cereales', 'legumineuses', 'proteines', 'laitiers', 'graisses', 'boissons', 'autre'];

    private int $id = 0;
    private string $role = 'autre';
    /** Nom par langue : ['fr' => ..., 'ar' => ..., 'en' => ...] (vide = le français) */
    private array $noms = ['fr' => '', 'ar' => '', 'en' => ''];
    /** Nombre d'aliments de la catégorie (lu par jointure) */
    private int $nbAliments = 0;

    public function getId(): int { return $this->id; }
    public function getRole(): string { return $this->role; }
    public function getNbAliments(): int { return $this->nbAliments; }

    /** Nom dans une langue (le français si la traduction manque) */
    public function getNom(string $lang = 'fr'): string
    {
        return ($this->noms[$lang] ?? '') !== '' ? $this->noms[$lang] : $this->noms['fr'];
    }

    /** Nom tel qu'enregistré dans une langue (sans reprendre le français) */
    public function getNomBrut(string $lang): string { return $this->noms[$lang] ?? ''; }

    public function setId(int $id): void { $this->id = $id; }
    public function setRole(string $role): void { $this->role = in_array($role, self::ROLES, true) ? $role : 'autre'; }
    public function setNom(string $lang, string $nom): void { $this->noms[$lang] = $nom; }
    public function setNbAliments(int $n): void { $this->nbAliments = $n; }

    public static function fromArray(array $row): self
    {
        $c = new self();
        $c->setId((int) $row['id']);
        $c->setRole((string) ($row['role'] ?? 'autre'));
        foreach (['fr', 'ar', 'en'] as $lang) {
            $c->setNom($lang, (string) ($row['nom_' . $lang] ?? ''));
        }
        $c->setNbAliments((int) ($row['nb_aliments'] ?? 0));
        return $c;
    }
}
