<?php
/**
 * models/ProgrammeModel.php
 * Entité "programme bien-être" du Coach IA (table etsi_programme) : le profil au moment
 * de la génération, les estimations calculées en PHP (calories, macros, eau, sommeil) et le
 * programme rédigé par l'IA (repas, sport, sommeil, tabac, étapes hebdomadaires).
 * Un programme appartient à un compte et possède un journal de suivi (etsi_suivi).
 */
class ProgrammeModel
{
    private int $id = 0;
    private int $userId = 0;
    private string $objectif = 'forme';
    private int $dureeSemaines = 12;
    /** Réponses du formulaire au moment de la préparation */
    private array $profil = [];
    /** Résultat de CoachCalculator::estimate() */
    private array $estimations = [];
    /** Programme préparé par Gemini ou par les règles (structure de ProgrammeGenerator::schema) */
    private array $contenu = [];
    /** Numéros des semaines cochées */
    private string $modele = '';
    private string $createdAt = '';
    private int $suivis = 0;

    public function getId(): int { return $this->id; }
    public function getUserId(): int { return $this->userId; }
    public function getObjectif(): string { return $this->objectif; }
    public function getDureeSemaines(): int { return $this->dureeSemaines; }
    public function getProfil(): array { return $this->profil; }
    public function getEstimations(): array { return $this->estimations; }
    public function getContenu(): array { return $this->contenu; }
    /**
     * Semaines terminées, liées au calendrier du défi : une semaine se termine automatiquement
     * le lendemain de son 7e jour (semaine 1 = jours 1 à 7). L'utilisateur ne les coche plus.
     * Jours comptés à l'heure de Tunis.
     */
    public function getSemainesFaites(?string $today = null): array
    {
        $start = substr($this->createdAt, 0, 10);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start)) {
            return [];
        }
        $days = max(0, WhatIfClock::daysBetween($start, $today ?? WhatIfClock::today()));
        $weeks = min($this->dureeSemaines, intdiv($days, 7));
        return $weeks > 0 ? range(1, $weeks) : [];
    }
    public function getModele(): string { return $this->modele; }
    public function getCreatedAt(): string { return $this->createdAt; }
    public function getSuivis(): int { return $this->suivis; }

    public function setId(int $id): void { $this->id = $id; }
    public function setUserId(int $userId): void { $this->userId = $userId; }
    public function setObjectif(string $objectif): void { $this->objectif = $objectif; }
    public function setDureeSemaines(int $duree): void { $this->dureeSemaines = $duree; }
    public function setProfil(array $profil): void { $this->profil = $profil; }
    public function setEstimations(array $estimations): void { $this->estimations = $estimations; }
    public function setContenu(array $contenu): void { $this->contenu = $contenu; }
    public function setModele(string $modele): void { $this->modele = $modele; }
    public function setCreatedAt(string $date): void { $this->createdAt = $date; }
    public function setSuivis(int $n): void { $this->suivis = $n; }

    /** Semaine du programme en cours (1 = première), jamais au-delà de la durée ; jours comptés à l'heure de Tunis */
    public function getSemaineCourante(?string $today = null): int
    {
        $start = substr($this->createdAt, 0, 10);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start)) {
            return 1;
        }
        $days = max(0, WhatIfClock::daysBetween($start, $today ?? WhatIfClock::today()));
        return max(1, min($this->dureeSemaines, intdiv($days, 7) + 1));
    }

    /** Dernier jour du programme (Y-m-d), ou null si la date de création est illisible */
    public function getDateFin(): ?string
    {
        $start = substr($this->createdAt, 0, 10);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start)) {
            return null;
        }
        return (new DateTimeImmutable($start, WhatIfClock::zone()))->modify('+' . ($this->dureeSemaines * 7 - 1) . ' days')->format('Y-m-d');
    }

    /** Le programme est-il terminé (son dernier jour est passé) ? Jours comptés à l'heure de Tunis */
    public function isTermine(?string $today = null): bool
    {
        $end = $this->getDateFin();
        return $end !== null && ($today ?? WhatIfClock::today()) > $end;
    }

    /** Pourcentage de semaines terminées (selon le calendrier du défi) */
    public function getProgression(): int
    {
        return $this->dureeSemaines > 0 ? (int) round(count($this->getSemainesFaites()) * 100 / $this->dureeSemaines) : 0;
    }

    /**
     * Chiffres globaux des programmes et du catalogue pour le backoffice (CoachAdminController),
     * comme ConversationService::stats() pour l'assistant : jamais les réponses ni le suivi d'un patient.
     */
    public static function stats(PDO $db): array
    {
        $count = fn(string $sql): int => (int) $db->query($sql)->fetchColumn();
        $goals = array_fill_keys(['perte', 'muscle', 'maintien', 'forme'], 0);
        foreach ($db->query('SELECT objectif, COUNT(*) n FROM etsi_programme GROUP BY objectif')->fetchAll() as $row) {
            $goals[$row['objectif']] = (int) $row['n'];
        }
        return [
            'programmes'    => $count('SELECT COUNT(*) FROM etsi_programme'),
            'programmes_ai' => $count("SELECT COUNT(*) FROM etsi_programme WHERE modele <> 'regles'"),
            'users'         => $count('SELECT COUNT(DISTINCT user_id) FROM etsi_programme'),
            'avg_weeks'     => (int) round((float) $db->query('SELECT COALESCE(AVG(duree_semaines), 0) FROM etsi_programme')->fetchColumn()),
            'suivis'        => $count('SELECT COUNT(*) FROM etsi_suivi'),
            'goals'         => $goals,
            'categories'    => $count('SELECT COUNT(*) FROM etsi_categorie'),
            'aliments'      => $count('SELECT COUNT(*) FROM etsi_aliment'),
            'aliments_on'   => $count('SELECT COUNT(*) FROM etsi_aliment WHERE actif = 1'),
        ];
    }

    public static function fromArray(array $row): self
    {
        $p = new self();
        $p->setId((int) $row['id']);
        $p->setUserId((int) $row['user_id']);
        $p->setObjectif((string) $row['objectif']);
        $p->setDureeSemaines((int) $row['duree_semaines']);
        $p->setProfil((array) (json_decode((string) ($row['profil'] ?? '{}'), true) ?: []));
        $p->setEstimations((array) (json_decode((string) ($row['estimations'] ?? '{}'), true) ?: []));
        $p->setContenu((array) (json_decode((string) ($row['contenu'] ?? '{}'), true) ?: []));
        $p->setModele((string) ($row['modele'] ?? ''));
        $p->setCreatedAt((string) ($row['created_at'] ?? ''));
        $p->setSuivis((int) ($row['suivis'] ?? 0));
        return $p;
    }
}
