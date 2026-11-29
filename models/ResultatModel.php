<?php
/**
 * models/ResultatModel.php
 * Entité "résultat d'analyse" (table bilan_resultat) : une ligne d'un bilan
 * (Glycémie à jeun = 1,34 g/L, normale 0,70 - 1,10). code = clé du catalogue
 * config/analytes.php (null pour une analyse hors catalogue).
 */
class ResultatModel
{
    private int $id = 0;
    private int $bilanId = 0;
    private ?string $code = null;
    private string $nom = '';
    private float $valeur = 0.0;
    private string $unite = '';
    private ?float $refMin = null;
    private ?float $refMax = null;

    public function getId(): int { return $this->id; }
    public function getBilanId(): int { return $this->bilanId; }
    public function getCode(): ?string { return $this->code; }
    public function getNom(): string { return $this->nom; }
    public function getValeur(): float { return $this->valeur; }
    public function getUnite(): string { return $this->unite; }
    public function getRefMin(): ?float { return $this->refMin; }
    public function getRefMax(): ?float { return $this->refMax; }

    public function setId(int $id): void { $this->id = $id; }
    public function setBilanId(int $id): void { $this->bilanId = $id; }
    public function setCode(?string $code): void { $this->code = $code; }
    public function setNom(string $nom): void { $this->nom = $nom; }
    public function setValeur(float $v): void { $this->valeur = $v; }
    public function setUnite(string $u): void { $this->unite = $u; }
    public function setRefMin(?float $v): void { $this->refMin = $v; }
    public function setRefMax(?float $v): void { $this->refMax = $v; }

    /** bas | normal | eleve | inconnu (pas de plage) */
    public function getStatut(): string
    {
        if ($this->refMin === null && $this->refMax === null) {
            return 'inconnu';
        }
        if ($this->refMin !== null && $this->valeur < $this->refMin) {
            return 'bas';
        }
        if ($this->refMax !== null && $this->valeur > $this->refMax) {
            return 'eleve';
        }
        return 'normal';
    }

    /**
     * Position de la valeur sur la jauge (0 à 100 %) : la zone normale occupe le milieu,
     * avec une marge de la moitié de sa largeur de chaque côté.
     */
    public function gaugePercent(): ?float
    {
        if ($this->refMin === null || $this->refMax === null || $this->refMax <= $this->refMin) {
            return null;
        }
        $span = $this->refMax - $this->refMin;
        $low = $this->refMin - $span / 2;
        $pct = ($this->valeur - $low) / ($span * 2) * 100;
        return max(2, min(98, $pct));
    }

    public static function fromArray(array $row): self
    {
        $r = new self();
        $r->setId((int) $row['id']);
        $r->setBilanId((int) $row['bilan_id']);
        $r->setCode($row['code'] !== null && $row['code'] !== '' ? (string) $row['code'] : null);
        $r->setNom((string) $row['nom']);
        $r->setValeur((float) $row['valeur']);
        $r->setUnite((string) $row['unite']);
        $r->setRefMin($row['ref_min'] !== null ? (float) $row['ref_min'] : null);
        $r->setRefMax($row['ref_max'] !== null ? (float) $row['ref_max'] : null);
        return $r;
    }
}
