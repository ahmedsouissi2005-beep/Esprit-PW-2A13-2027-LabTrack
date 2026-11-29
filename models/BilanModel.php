<?php
/**
 * models/BilanModel.php
 * Entité "bilan sanguin" (table bilan_sanguin) : un compte rendu de laboratoire, à une date,
 * pour un compte (userId) OU un profil à charge de l'Espace famille (membreId).
 * horsNorme = au moins un résultat en dehors de sa plage normale (lu par l'Espace famille).
 */
class BilanModel
{
    private int $id = 0;
    private ?int $userId = null;
    private ?int $membreId = null;
    private string $titre = '';
    private string $laboratoire = '';
    private string $dateBilan = '';
    private bool $horsNorme = false;
    private string $notes = '';
    private ?string $fichier = null;
    private string $createdAt = '';

    public function getId(): int { return $this->id; }
    public function getUserId(): ?int { return $this->userId; }
    public function getMembreId(): ?int { return $this->membreId; }
    public function getTitre(): string { return $this->titre; }
    public function getLaboratoire(): string { return $this->laboratoire; }
    public function getDateBilan(): string { return $this->dateBilan; }
    public function isHorsNorme(): bool { return $this->horsNorme; }
    public function getNotes(): string { return $this->notes; }
    public function getFichier(): ?string { return $this->fichier; }
    public function getCreatedAt(): string { return $this->createdAt; }

    public function setId(int $id): void { $this->id = $id; }
    public function setUserId(?int $id): void { $this->userId = $id; }
    public function setMembreId(?int $id): void { $this->membreId = $id; }
    public function setTitre(string $titre): void { $this->titre = $titre; }
    public function setLaboratoire(string $labo): void { $this->laboratoire = $labo; }
    public function setDateBilan(string $date): void { $this->dateBilan = $date; }
    public function setHorsNorme(bool $v): void { $this->horsNorme = $v; }
    public function setNotes(string $notes): void { $this->notes = $notes; }
    public function setFichier(?string $fichier): void { $this->fichier = $fichier; }
    public function setCreatedAt(string $v): void { $this->createdAt = $v; }

    /** "u12" (compte) ou "m5" (profil à charge) */
    public function getOwnerKey(): string
    {
        return $this->membreId !== null ? 'm' . $this->membreId : 'u' . $this->userId;
    }

    public static function fromArray(array $row): self
    {
        $b = new self();
        $b->setId((int) $row['id']);
        $b->setUserId($row['user_id'] !== null ? (int) $row['user_id'] : null);
        $b->setMembreId($row['membre_id'] !== null ? (int) $row['membre_id'] : null);
        $b->setTitre((string) $row['titre']);
        $b->setLaboratoire((string) ($row['laboratoire'] ?? ''));
        $b->setDateBilan((string) $row['date_bilan']);
        $b->setHorsNorme((bool) $row['hors_norme']);
        $b->setNotes((string) ($row['notes'] ?? ''));
        $b->setFichier($row['fichier'] ?? null);
        $b->setCreatedAt((string) ($row['created_at'] ?? ''));
        return $b;
    }
}
