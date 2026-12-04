<?php
/**
 * models/ArticleModel.php
 * Représente UN article de santé (module "Infos et alertes santé").
 * Règle MVC du workshop : uniquement des attributs privés + getters/setters.
 * Aucune requête SQL, aucune logique métier.
 */
class ArticleModel
{
    private int $id = 0;
    private string $titre = '';
    private string $resume = '';
    private string $contenu = '';
    private string $categorie = 'prevention';
    private string $source = 'oms';          // oms | ministere | autre
    private string $sourceUrl = '';
    private string $langue = 'fr';
    private bool $publie = true;
    private ?int $auteurId = null;
    private string $createdAt = '';
    private string $updatedAt = '';
    private bool $favori = false;            // vrai si l'utilisateur connecté l'a mis en favori

    public function __construct()
    {
    }

    // ---------- GETTERS ----------
    public function getId(): int { return $this->id; }
    public function getTitre(): string { return $this->titre; }
    public function getResume(): string { return $this->resume; }
    public function getContenu(): string { return $this->contenu; }
    public function getCategorie(): string { return $this->categorie; }
    public function getSource(): string { return $this->source; }
    public function getSourceUrl(): string { return $this->sourceUrl; }
    public function getLangue(): string { return $this->langue; }
    public function isPublie(): bool { return $this->publie; }
    public function getAuteurId(): ?int { return $this->auteurId; }
    public function getCreatedAt(): string { return $this->createdAt; }
    public function getUpdatedAt(): string { return $this->updatedAt; }
    public function isFavori(): bool { return $this->favori; }

    // ---------- SETTERS ----------
    public function setId(int $id): void { $this->id = $id; }
    public function setTitre(string $titre): void { $this->titre = $titre; }
    public function setResume(string $resume): void { $this->resume = $resume; }
    public function setContenu(string $contenu): void { $this->contenu = $contenu; }
    public function setCategorie(string $categorie): void { $this->categorie = $categorie; }
    public function setSource(string $source): void { $this->source = $source; }
    public function setSourceUrl(string $sourceUrl): void { $this->sourceUrl = $sourceUrl; }
    public function setLangue(string $langue): void { $this->langue = $langue; }
    public function setPublie(bool $publie): void { $this->publie = $publie; }
    public function setAuteurId(?int $auteurId): void { $this->auteurId = $auteurId; }
    public function setCreatedAt(string $createdAt): void { $this->createdAt = $createdAt; }
    public function setUpdatedAt(string $updatedAt): void { $this->updatedAt = $updatedAt; }
    public function setFavori(bool $favori): void { $this->favori = $favori; }

    /** Conversion d'une ligne SQL en objet */
    public static function fromArray(array $row): self
    {
        $a = new self();
        $a->setId((int) ($row['id'] ?? 0));
        $a->setTitre((string) ($row['titre'] ?? ''));
        $a->setResume((string) ($row['resume'] ?? ''));
        $a->setContenu((string) ($row['contenu'] ?? ''));
        $a->setCategorie((string) ($row['categorie'] ?? 'prevention'));
        $a->setSource((string) ($row['source'] ?? 'oms'));
        $a->setSourceUrl((string) ($row['source_url'] ?? ''));
        $a->setLangue((string) ($row['langue'] ?? 'fr'));
        $a->setPublie(!empty($row['publie']));
        $a->setAuteurId(isset($row['auteur_id']) ? (int) $row['auteur_id'] : null);
        $a->setCreatedAt((string) ($row['created_at'] ?? ''));
        $a->setUpdatedAt((string) ($row['updated_at'] ?? ''));
        $a->setFavori(!empty($row['est_favori']));
        return $a;
    }
}
