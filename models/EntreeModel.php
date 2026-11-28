<?php
/**
 * models/EntreeModel.php
 * Représente UNE entrée d'un dossier médical (table entree_medicale) :
 * analyse, médicament, symptôme, sommeil, alimentation, sport, visite ou note.
 * Uniquement des attributs privés + getters/setters (aucun SQL, aucune règle métier).
 */
class EntreeModel
{
    private int $id = 0;
    private int $dossierId = 0;
    private string $type = 'note';
    private string $titre = '';
    private string $dateEntree = '';
    private ?float $valeur = null;
    private ?string $unite = null;
    private ?float $refMin = null;
    private ?float $refMax = null;
    private ?int $intensite = null;      // 1 à 5
    private ?string $dateFin = null;     // fin d'un traitement
    private ?string $notes = null;
    private string $createdAt = '';

    public function __construct()
    {
    }

    // ----- GETTERS -----
    public function getId(): int { return $this->id; }
    public function getDossierId(): int { return $this->dossierId; }
    public function getType(): string { return $this->type; }
    public function getTitre(): string { return $this->titre; }
    public function getDateEntree(): string { return $this->dateEntree; }
    public function getValeur(): ?float { return $this->valeur; }
    public function getUnite(): ?string { return $this->unite; }
    public function getRefMin(): ?float { return $this->refMin; }
    public function getRefMax(): ?float { return $this->refMax; }
    public function getIntensite(): ?int { return $this->intensite; }
    public function getDateFin(): ?string { return $this->dateFin; }
    public function getNotes(): ?string { return $this->notes; }
    public function getCreatedAt(): string { return $this->createdAt; }

    // ----- SETTERS -----
    public function setId(int $v): void { $this->id = $v; }
    public function setDossierId(int $v): void { $this->dossierId = $v; }
    public function setType(string $v): void { $this->type = $v; }
    public function setTitre(string $v): void { $this->titre = $v; }
    public function setDateEntree(string $v): void { $this->dateEntree = $v; }
    public function setValeur(?float $v): void { $this->valeur = $v; }
    public function setUnite(?string $v): void { $this->unite = ($v === null || $v === '') ? null : $v; }
    public function setRefMin(?float $v): void { $this->refMin = $v; }
    public function setRefMax(?float $v): void { $this->refMax = $v; }
    public function setIntensite(?int $v): void { $this->intensite = $v; }
    public function setDateFin(?string $v): void { $this->dateFin = ($v === null || $v === '') ? null : $v; }
    public function setNotes(?string $v): void { $this->notes = ($v === null || $v === '') ? null : $v; }
    public function setCreatedAt(string $v): void { $this->createdAt = $v; }

    /** Conversion d'une ligne SQL en objet */
    public static function fromArray(array $row): self
    {
        $e = new self();
        $e->setId((int) ($row['id'] ?? 0));
        $e->setDossierId((int) ($row['dossier_id'] ?? 0));
        $e->setType((string) ($row['type'] ?? 'note'));
        $e->setTitre((string) ($row['titre'] ?? ''));
        $e->setDateEntree((string) ($row['date_entree'] ?? ''));
        $e->setValeur(isset($row['valeur']) ? (float) $row['valeur'] : null);
        $e->setUnite(isset($row['unite']) ? (string) $row['unite'] : null);
        $e->setRefMin(isset($row['ref_min']) ? (float) $row['ref_min'] : null);
        $e->setRefMax(isset($row['ref_max']) ? (float) $row['ref_max'] : null);
        $e->setIntensite(isset($row['intensite']) ? (int) $row['intensite'] : null);
        $e->setDateFin(isset($row['date_fin']) ? (string) $row['date_fin'] : null);
        $e->setNotes(isset($row['notes']) ? (string) $row['notes'] : null);
        $e->setCreatedAt((string) ($row['created_at'] ?? ''));
        return $e;
    }
}
