<?php
/**
 * models/AlerteModel.php
 * Représente UNE alerte santé (nouvel article, campagne, dépistage).
 * Règle MVC du workshop : uniquement des attributs privés + getters/setters.
 */
class AlerteModel
{
    private int $id = 0;
    private string $type = 'campagne';       // article | campagne | depistage
    private string $titre = '';
    private string $message = '';
    private string $langue = 'fr';
    private string $public = 'tous';         // tous | enfants | aines (lu par l'Espace famille)
    private ?string $dateDebut = null;       // AAAA-MM-JJ ou null
    private ?string $dateFin = null;
    private ?int $articleId = null;
    private bool $active = true;
    private string $createdAt = '';
    private bool $lue = false;               // vrai si l'utilisateur connecté l'a déjà lue

    public function __construct()
    {
    }

    // ---------- GETTERS ----------
    public function getId(): int { return $this->id; }
    public function getType(): string { return $this->type; }
    public function getTitre(): string { return $this->titre; }
    public function getMessage(): string { return $this->message; }
    public function getLangue(): string { return $this->langue; }
    public function getPublic(): string { return $this->public; }
    public function getDateDebut(): ?string { return $this->dateDebut; }
    public function getDateFin(): ?string { return $this->dateFin; }
    public function getArticleId(): ?int { return $this->articleId; }
    public function isActive(): bool { return $this->active; }
    public function getCreatedAt(): string { return $this->createdAt; }
    public function isLue(): bool { return $this->lue; }

    // ---------- SETTERS ----------
    public function setId(int $id): void { $this->id = $id; }
    public function setType(string $type): void { $this->type = $type; }
    public function setTitre(string $titre): void { $this->titre = $titre; }
    public function setMessage(string $message): void { $this->message = $message; }
    public function setLangue(string $langue): void { $this->langue = $langue; }
    public function setPublic(string $public): void { $this->public = $public; }
    public function setDateDebut(?string $d): void { $this->dateDebut = ($d === null || $d === '') ? null : $d; }
    public function setDateFin(?string $d): void { $this->dateFin = ($d === null || $d === '') ? null : $d; }
    public function setArticleId(?int $id): void { $this->articleId = $id; }
    public function setActive(bool $active): void { $this->active = $active; }
    public function setCreatedAt(string $createdAt): void { $this->createdAt = $createdAt; }
    public function setLue(bool $lue): void { $this->lue = $lue; }

    /** Conversion d'une ligne SQL en objet */
    public static function fromArray(array $row): self
    {
        $a = new self();
        $a->setId((int) ($row['id'] ?? 0));
        $a->setType((string) ($row['type'] ?? 'campagne'));
        $a->setTitre((string) ($row['titre'] ?? ''));
        $a->setMessage((string) ($row['message'] ?? ''));
        $a->setLangue((string) ($row['langue'] ?? 'fr'));
        $a->setPublic((string) ($row['public'] ?? 'tous'));
        $a->setDateDebut(isset($row['date_debut']) ? (string) $row['date_debut'] : null);
        $a->setDateFin(isset($row['date_fin']) ? (string) $row['date_fin'] : null);
        $a->setArticleId(isset($row['article_id']) ? (int) $row['article_id'] : null);
        $a->setActive(!empty($row['active']));
        $a->setCreatedAt((string) ($row['created_at'] ?? ''));
        $a->setLue(!empty($row['est_lue']));
        return $a;
    }
}
