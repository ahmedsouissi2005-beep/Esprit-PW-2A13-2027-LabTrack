<?php
/**
 * What-If/backend/models/MessageModel.php
 * Entité « message » d'une conversation de l'assistant What-If (table etsi_ia_message, clé étrangère
 * conversation_id) : message de l'utilisateur, ou réponse de l'assistant (texte Markdown, urgence signalée,
 * questions de relance proposées, modèle Gemini qui a répondu).
 */
class MessageModel
{
    private int $id = 0;
    private int $conversationId = 0;
    private string $role = 'user';
    private string $contenu = '';
    private bool $urgence = false;
    /** @var string[] */
    private array $suggestions = [];
    private string $modele = '';
    private string $createdAt = '';

    public function getId(): int { return $this->id; }
    public function getConversationId(): int { return $this->conversationId; }
    public function getRole(): string { return $this->role; }
    public function getContenu(): string { return $this->contenu; }
    public function hasUrgence(): bool { return $this->urgence; }
    /** @return string[] */
    public function getSuggestions(): array { return $this->suggestions; }
    public function getModele(): string { return $this->modele; }
    public function getCreatedAt(): string { return $this->createdAt; }

    public function setId(int $id): void { $this->id = $id; }
    public function setConversationId(int $id): void { $this->conversationId = $id; }
    public function setRole(string $role): void { $this->role = $role === 'assistant' ? 'assistant' : 'user'; }
    public function setContenu(string $contenu): void { $this->contenu = $contenu; }
    public function setUrgence(bool $urgence): void { $this->urgence = $urgence; }
    public function setSuggestions(array $suggestions): void { $this->suggestions = array_values(array_filter($suggestions, 'is_string')); }
    public function setModele(string $modele): void { $this->modele = $modele; }
    public function setCreatedAt(string $date): void { $this->createdAt = $date; }

    public static function fromArray(array $row): self
    {
        $m = new self();
        $m->setId((int) $row['id']);
        $m->setConversationId((int) $row['conversation_id']);
        $m->setRole((string) $row['role']);
        $m->setContenu((string) $row['contenu']);
        $meta = json_decode((string) ($row['meta'] ?? ''), true);
        $meta = is_array($meta) ? $meta : [];
        $m->setUrgence(($meta['urgence'] ?? false) === true);
        $m->setSuggestions((array) ($meta['suggestions'] ?? []));
        $m->setModele((string) ($meta['modele'] ?? ''));
        $m->setCreatedAt((string) ($row['created_at'] ?? ''));
        return $m;
    }

    /** Informations propres à une réponse de l'assistant, enregistrées en JSON (colonne meta) */
    public function metaJson(): ?string
    {
        return $this->role === 'assistant'
            ? json_encode(['urgence' => $this->urgence, 'suggestions' => $this->suggestions, 'modele' => $this->modele], JSON_UNESCAPED_UNICODE)
            : null;
    }

    /** Message envoyé au navigateur (texte brut : la page l'affiche sans jamais l'interpréter comme du HTML) */
    public function toArray(): array
    {
        return [
            'id'          => $this->id,
            'role'        => $this->role,
            'text'        => $this->contenu,
            'urgence'     => $this->urgence,
            'suggestions' => $this->suggestions,
            'created_at'  => $this->createdAt,
        ];
    }
}
