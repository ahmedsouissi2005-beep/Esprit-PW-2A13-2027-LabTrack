<?php
/**
 * models/DossierModel.php
 * Représente UN dossier médical (table dossier_medical).
 * Règle MVC du workshop : uniquement des attributs privés + getters/setters.
 * Aucune requête SQL, aucune logique métier (elle est dans DossierController).
 */
class DossierModel
{
    private int $id = 0;
    private int $userId = 0;                   // 0 = profil à charge (voir membreId)
    private ?int $membreId = null;             // profil à charge de l'Espace famille (sans compte)
    private ?string $groupeSanguin = null;     // A+, A-, B+, B-, AB+, AB-, O+, O-
    private ?string $dateNaissance = null;     // AAAA-MM-JJ
    private ?string $allergies = null;
    private ?string $maladiesChroniques = null;
    private ?string $contactNom = null;
    private ?string $contactTel = null;        // 8 chiffres
    private string $createdAt = '';
    private string $updatedAt = '';

    public function __construct()
    {
    }

    // ----- GETTERS -----
    public function getId(): int { return $this->id; }
    public function getUserId(): int { return $this->userId; }
    public function getMembreId(): ?int { return $this->membreId; }
    /** Dossier d'un profil à charge (enfant, grand-parent sans compte LabTrack) */
    public function isDependent(): bool { return $this->membreId !== null; }
    public function getGroupeSanguin(): ?string { return $this->groupeSanguin; }
    public function getDateNaissance(): ?string { return $this->dateNaissance; }
    public function getAllergies(): ?string { return $this->allergies; }
    public function getMaladiesChroniques(): ?string { return $this->maladiesChroniques; }
    public function getContactNom(): ?string { return $this->contactNom; }
    public function getContactTel(): ?string { return $this->contactTel; }
    public function getCreatedAt(): string { return $this->createdAt; }
    public function getUpdatedAt(): string { return $this->updatedAt; }

    // ----- SETTERS (une chaîne vide devient null) -----
    public function setId(int $id): void { $this->id = $id; }
    public function setUserId(int $userId): void { $this->userId = $userId; }
    public function setMembreId(?int $membreId): void { $this->membreId = $membreId; }
    public function setGroupeSanguin(?string $v): void { $this->groupeSanguin = self::nullIfEmpty($v); }
    public function setDateNaissance(?string $v): void { $this->dateNaissance = self::nullIfEmpty($v); }
    public function setAllergies(?string $v): void { $this->allergies = self::nullIfEmpty($v); }
    public function setMaladiesChroniques(?string $v): void { $this->maladiesChroniques = self::nullIfEmpty($v); }
    public function setContactNom(?string $v): void { $this->contactNom = self::nullIfEmpty($v); }
    public function setContactTel(?string $v): void { $this->contactTel = self::nullIfEmpty($v); }
    public function setCreatedAt(string $v): void { $this->createdAt = $v; }
    public function setUpdatedAt(string $v): void { $this->updatedAt = $v; }

    private static function nullIfEmpty(?string $v): ?string
    {
        return ($v === null || $v === '') ? null : $v;
    }

    /** Conversion d'une ligne SQL en objet */
    public static function fromArray(array $row): self
    {
        $d = new self();
        $d->setId((int) ($row['id'] ?? 0));
        $d->setUserId((int) ($row['user_id'] ?? 0));
        $d->setMembreId(isset($row['membre_id']) && $row['membre_id'] !== null ? (int) $row['membre_id'] : null);
        $d->setGroupeSanguin(isset($row['groupe_sanguin']) ? (string) $row['groupe_sanguin'] : null);
        $d->setDateNaissance(isset($row['date_naissance']) ? (string) $row['date_naissance'] : null);
        $d->setAllergies(isset($row['allergies']) ? (string) $row['allergies'] : null);
        $d->setMaladiesChroniques(isset($row['maladies_chroniques']) ? (string) $row['maladies_chroniques'] : null);
        $d->setContactNom(isset($row['contact_urgence_nom']) ? (string) $row['contact_urgence_nom'] : null);
        $d->setContactTel(isset($row['contact_urgence_tel']) ? (string) $row['contact_urgence_tel'] : null);
        $d->setCreatedAt((string) ($row['created_at'] ?? ''));
        $d->setUpdatedAt((string) ($row['updated_at'] ?? ''));
        return $d;
    }
}
