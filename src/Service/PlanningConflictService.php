<?php
declare(strict_types=1);

namespace App\Service;

use Doctrine\DBAL\Connection;

final readonly class PlanningConflictService
{
    private const TIMEZONE = 'Africa/Tunis';
    private const CLOSED_STATUSES = ['annulee', 'refusee', 'terminee', 'cloturee'];

    public function __construct(private Connection $db) {}

    public static function overlaps(\DateTimeImmutable $start, \DateTimeImmutable $end, \DateTimeImmutable $otherStart, \DateTimeImmutable $otherEnd): bool
    {
        return $otherStart < $end && $otherEnd > $start;
    }

    public function checkSlot(
        int $technicianId,
        \DateTimeImmutable $start,
        \DateTimeImmutable $end,
        ?int $categoryId = null,
        ?int $excludeInterventionId = null,
        bool $forAbsence = false,
        ?int $excludeAbsenceId = null
    ): array {
        $interval = ['start' => $start->format(DATE_ATOM), 'end' => $end->format(DATE_ATOM)];
        if ($technicianId < 1 || $end <= $start) {
            return $this->result(false, 'invalid_interval', 'Le créneau demandé est invalide.', $interval);
        }

        $technician = $this->db->fetchAssociative(<<<'SQL'
            SELECT t.id,t.disponible,u.actif,u.archived_at
            FROM technicien t JOIN app_user u ON u.id=t.user_id
            WHERE t.id=?
            SQL, [$technicianId]);
        if (!$technician) {
            return $this->result(false, 'technician_not_found', 'Technicien introuvable.', $interval);
        }
        if (!(bool) $technician['actif'] || $technician['archived_at'] !== null) {
            return $this->result(false, 'account_inactive', 'Le compte du technicien est désactivé ou archivé.', $interval);
        }
        if (!$forAbsence && !(bool) $technician['disponible']) {
            return $this->result(false, 'declared_unavailable', 'Ce technicien est déclaré indisponible.', $interval);
        }

        if (!$forAbsence && $categoryId !== null) {
            $category = $this->db->fetchAssociative('SELECT active,archived_at FROM categorie_intervention WHERE id=?', [$categoryId]);
            if (!$category || !(bool) $category['active'] || $category['archived_at'] !== null) {
                return $this->result(false, 'category_inactive', 'Cette catégorie est désactivée ou archivée.', $interval);
            }
            $required = (int) $this->db->fetchOne('SELECT COUNT(*) FROM categorie_intervention_specialite WHERE categorie_id=?', [$categoryId]);
            if ($required > 0) {
                $matches = (int) $this->db->fetchOne(<<<'SQL'
                    SELECT COUNT(*) FROM technicien_specialite ts
                    JOIN specialite s ON s.id=ts.specialite_id
                    JOIN categorie_intervention_specialite cs ON cs.specialite_id=s.id
                    WHERE ts.technicien_id=? AND cs.categorie_id=? AND s.active=1 AND s.archived_at IS NULL
                    SQL, [$technicianId, $categoryId]);
                if ($matches === 0) {
                    return $this->result(false, 'specialty_mismatch', 'Aucune spécialité active du technicien ne correspond à cette catégorie.', $interval);
                }
            }
        }

        $absenceSql = <<<'SQL'
            SELECT id,motif,date_debut,date_fin
            FROM indisponibilite
            WHERE technicien_id=? AND statut='active' AND date_debut<? AND date_fin>?
        SQL;
        $absenceParams = [$technicianId, $end->format('Y-m-d H:i:s'), $start->format('Y-m-d H:i:s')];
        if ($excludeAbsenceId !== null) {
            $absenceSql .= ' AND id<>?';
            $absenceParams[] = $excludeAbsenceId;
        }
        $overlap = $this->db->fetchAssociative($absenceSql.' ORDER BY date_debut LIMIT 1', $absenceParams);
        if ($overlap) {
            $motif = self::motifLabel($overlap['motif']);
            return $this->result(false, 'unavailability', "Ce technicien a une indisponibilité ($motif) sur le créneau demandé.", $interval, [
                'id' => (int) $overlap['id'],
                'start' => $overlap['date_debut'],
                'end' => $overlap['date_fin'],
            ]);
        }

        $closed = implode(',', array_fill(0, count(self::CLOSED_STATUSES), '?'));
        $params = [$technicianId, ...self::CLOSED_STATUSES];
        $sql = "SELECT id,titre,statut,date_planifiee,date_fin_planifiee,date_debut,date_fin
            FROM intervention WHERE technicien_id=? AND statut NOT IN ($closed)";
        if ($excludeInterventionId !== null) {
            $sql .= ' AND id<>?';
            $params[] = $excludeInterventionId;
        }
        $events = $this->db->fetchAllAssociative($sql, $params);
        $zone = new \DateTimeZone(self::TIMEZONE);
        foreach ($events as $event) {
            $existingStart = self::parseDate($event['date_planifiee'] ?: ($event['statut'] === 'en_cours' ? $event['date_debut'] : null), $zone);
            $existingEnd = self::parseDate($event['date_fin_planifiee'] ?: ($event['statut'] === 'en_cours' ? $event['date_fin'] : null), $zone);
            if (!$existingStart) {
                continue;
            }
            if (!$existingEnd) {
                if ($end > $existingStart) {
                    return $this->result(false, 'missing_end_time', 'Une intervention active ne possède pas de fin planifiée vérifiable. Complétez son créneau avant toute nouvelle planification.', $interval, [
                        'id' => (int) $event['id'],
                        'start' => $existingStart->format(DATE_ATOM),
                        'end' => null,
                    ]);
                }
                continue;
            }
            if (self::overlaps($start, $end, $existingStart, $existingEnd)) {
                return $this->result(false, 'intervention', sprintf(
                    'Ce technicien est déjà affecté à « %s » entre %s et %s.',
                    $event['titre'],
                    $existingStart->format('H:i d/m/Y'),
                    $existingEnd->format('H:i d/m/Y')
                ), $interval, [
                    'id' => (int) $event['id'],
                    'start' => $existingStart->format(DATE_ATOM),
                    'end' => $existingEnd->format(DATE_ATOM),
                ]);
            }
        }

        return $this->result(true, null, 'Aucun conflit détecté pour ce créneau.', $interval);
    }

    public function checkAndLock(
        int $technicianId,
        \DateTimeImmutable $start,
        \DateTimeImmutable $end,
        ?int $categoryId = null,
        ?int $excludeInterventionId = null,
        bool $forAbsence = false,
        ?int $excludeAbsenceId = null
    ): array {
        if (!$this->db->isTransactionActive()) {
            throw new \LogicException('La vérification verrouillée doit être exécutée dans une transaction.');
        }
        $this->db->fetchOne('SELECT id FROM technicien WHERE id=? FOR UPDATE', [$technicianId]);
        return $this->checkSlot($technicianId, $start, $end, $categoryId, $excludeInterventionId, $forAbsence, $excludeAbsenceId);
    }

    public static function motifLabel(string $motif): string
    {
        return [
            'conge' => 'congé',
            'maladie' => 'absence',
            'formation' => 'formation',
            'absence' => 'absence',
            'reunion' => 'réunion',
            'autre' => 'indisponibilité',
        ][$motif] ?? 'indisponibilité';
    }

    private static function parseDate(?string $value, \DateTimeZone $zone): ?\DateTimeImmutable
    {
        return $value ? new \DateTimeImmutable($value, $zone) : null;
    }

    private function result(bool $available, ?string $type, string $message, array $interval, ?array $conflict = null): array
    {
        return [
            'available' => $available,
            'hasConflict' => !$available,
            'type' => $type,
            'message' => $message,
            'interval' => $interval,
            'conflict' => $conflict,
            'alternatives' => [],
        ];
    }
}
