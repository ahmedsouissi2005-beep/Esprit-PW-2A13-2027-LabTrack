<?php
/**
 * What-If/backend/models/ConversationModel.php
 * Entité « conversation » de l'assistant What-If (table etsi_ia_conversation) : elle appartient à un compte
 * (user_id) et garde son titre, les faits retenus par l'assistant (mémoire) et la présence d'une urgence signalée.
 */
class ConversationModel
{
    private int $id = 0;
    private int $userId = 0;
    private string $titre = '';
    /** @var string[] */
    private array $memoire = [];
    private bool $urgence = false;
    private string $createdAt = '';
    private string $updatedAt = '';

    public function getId(): int { return $this->id; }
    public function getUserId(): int { return $this->userId; }
    public function getTitre(): string { return $this->titre; }
    /** @return string[] */
    public function getMemoire(): array { return $this->memoire; }
    public function hasUrgence(): bool { return $this->urgence; }
    public function getCreatedAt(): string { return $this->createdAt; }
    public function getUpdatedAt(): string { return $this->updatedAt; }

    public function setId(int $id): void { $this->id = $id; }
    public function setUserId(int $userId): void { $this->userId = $userId; }
    public function setTitre(string $titre): void { $this->titre = $titre; }
    public function setMemoire(array $memoire): void { $this->memoire = array_values(array_filter($memoire, 'is_string')); }
    public function setUrgence(bool $urgence): void { $this->urgence = $urgence; }
    public function setCreatedAt(string $date): void { $this->createdAt = $date; }
    public function setUpdatedAt(string $date): void { $this->updatedAt = $date; }

    public static function fromArray(array $row): self
    {
        $c = new self();
        $c->setId((int) $row['id']);
        $c->setUserId((int) $row['user_id']);
        $c->setTitre((string) ($row['titre'] ?? ''));
        $memoire = json_decode((string) ($row['memoire'] ?? ''), true);
        $c->setMemoire(is_array($memoire) ? $memoire : []);
        $c->setUrgence((int) ($row['urgence'] ?? 0) === 1);
        $c->setCreatedAt((string) ($row['created_at'] ?? ''));
        $c->setUpdatedAt((string) ($row['updated_at'] ?? ''));
        return $c;
    }

    /** Résumé affiché dans l'historique (la mémoire reste sur le serveur) */
    public function toSummary(): array
    {
        return ['id' => $this->id, 'titre' => $this->titre, 'urgence' => $this->urgence, 'updated_at' => $this->updatedAt];
    }
}
