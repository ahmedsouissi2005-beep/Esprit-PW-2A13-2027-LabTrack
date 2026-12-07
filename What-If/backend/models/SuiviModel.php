<?php
/**
 * What-If/backend/models/SuiviModel.php
 * Entité "suivi" du Coach IA (table etsi_coach_suivi) : une ligne par jour pour un programme
 * (clé étrangère programme_id) : poids, eau bue, sommeil, séances de sport, humeur, note.
 * Chaque mesure est facultative : on note ce que l'on veut suivre.
 */
class SuiviModel
{
    private int $id = 0;
    private int $programmeId = 0;
    private string $date = '';
    private ?float $poids = null;
    private ?float $eau = null;
    private ?float $sommeil = null;
    private ?int $seances = null;
    private ?int $humeur = null;
    private string $note = '';

    public function getId(): int { return $this->id; }
    public function getProgrammeId(): int { return $this->programmeId; }
    public function getDate(): string { return $this->date; }
    public function getPoids(): ?float { return $this->poids; }
    public function getEau(): ?float { return $this->eau; }
    public function getSommeil(): ?float { return $this->sommeil; }
    public function getSeances(): ?int { return $this->seances; }
    public function getHumeur(): ?int { return $this->humeur; }
    public function getNote(): string { return $this->note; }

    public function setId(int $id): void { $this->id = $id; }
    public function setProgrammeId(int $id): void { $this->programmeId = $id; }
    public function setDate(string $date): void { $this->date = $date; }
    public function setPoids(?float $poids): void { $this->poids = $poids; }
    public function setEau(?float $eau): void { $this->eau = $eau; }
    public function setSommeil(?float $sommeil): void { $this->sommeil = $sommeil; }
    public function setSeances(?int $seances): void { $this->seances = $seances; }
    public function setHumeur(?int $humeur): void { $this->humeur = $humeur; }
    public function setNote(string $note): void { $this->note = $note; }

    public static function fromArray(array $row): self
    {
        $s = new self();
        $s->setId((int) $row['id']);
        $s->setProgrammeId((int) $row['programme_id']);
        $s->setDate((string) $row['date_suivi']);
        $s->setPoids(isset($row['poids']) ? (float) $row['poids'] : null);
        $s->setEau(isset($row['eau_l']) ? (float) $row['eau_l'] : null);
        $s->setSommeil(isset($row['sommeil_h']) ? (float) $row['sommeil_h'] : null);
        $s->setSeances(isset($row['seances']) ? (int) $row['seances'] : null);
        $s->setHumeur(isset($row['humeur']) ? (int) $row['humeur'] : null);
        $s->setNote((string) ($row['note'] ?? ''));
        return $s;
    }
}
