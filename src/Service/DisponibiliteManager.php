<?php
declare(strict_types=1);

namespace App\Service;

use App\Entity\Indisponibilite;
use App\Entity\Technicien;
use App\Entity\User;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

final readonly class DisponibiliteManager
{
    private const TIMEZONE = 'Africa/Tunis';

    public function __construct(
        private Connection $db,
        private EntityManagerInterface $em,
        private PlanningConflictService $conflicts,
        private LoggerInterface $logger
    ) {}

    public function technicians(): array
    {
        return $this->db->fetchAllAssociative(<<<'SQL'
            SELECT t.id,t.matricule,u.prenom,u.nom
            FROM technicien t JOIN app_user u ON u.id=t.user_id
            WHERE u.actif=1 AND u.archived_at IS NULL
            ORDER BY u.nom,u.prenom,t.matricule
            SQL);
    }

    public function listing(?int $technicianId = null): array
    {
        $where = '';
        $params = [];
        if ($technicianId !== null) {
            $where = 'WHERE d.technicien_id=?';
            $params[] = $technicianId;
        }

        return $this->db->fetchAllAssociative(<<<SQL
            SELECT d.id,d.technicien_id,d.date_debut,d.date_fin,d.motif,d.observation,d.statut,d.created_at,d.updated_at,
                t.matricule,u.prenom,u.nom,creator.email created_by_email
            FROM indisponibilite d
            JOIN technicien t ON t.id=d.technicien_id
            JOIN app_user u ON u.id=t.user_id
            JOIN app_user creator ON creator.id=d.created_by
            $where
            ORDER BY d.date_debut DESC,d.id DESC
            LIMIT 200
            SQL, $params);
    }

    public function find(int $id): ?array
    {
            return $this->db->fetchAssociative(<<<'SQL'
                SELECT d.id,d.technicien_id,d.date_debut,d.date_fin,d.motif,d.observation,d.statut,
                    t.matricule,u.prenom,u.nom
                FROM indisponibilite d
                JOIN technicien t ON t.id=d.technicien_id
                JOIN app_user u ON u.id=t.user_id
                WHERE d.id=?
                SQL, [$id]) ?: null;
    }

    public function save(?int $id, array $input, User $actor): array
    {
        $allowed = ['technicien_id', 'date_debut', 'date_fin', 'motif', 'observation', '_token'];
        if (array_diff(array_keys($input), $allowed)) {
            return ['_' => 'Le formulaire contient des champs non autorisés.'];
        }
        $technicianId = filter_var($input['technicien_id'] ?? null, FILTER_VALIDATE_INT);
        $start = self::parseInput($input['date_debut'] ?? null);
        $end = self::parseInput($input['date_fin'] ?? null);
        $motif = is_string($input['motif'] ?? null) ? $input['motif'] : '';
        $observation = is_string($input['observation'] ?? null) ? trim($input['observation']) : '';
        $errors = [];
        if ($technicianId === false || $technicianId < 1) {
            $errors['technicien_id'] = 'Sélectionnez un technicien valide.';
        }
        if (!$start || !$end || $end <= $start) {
            $errors['date_fin'] = 'La fin doit être strictement postérieure au début.';
        }
        if (!in_array($motif, Indisponibilite::MOTIFS, true)) {
            $errors['motif'] = 'Sélectionnez un motif valide.';
        }
        if (mb_strlen($observation) > 500 || preg_match('/[\p{Cc}]/u', $observation)) {
            $errors['observation'] = 'L’observation ne peut pas dépasser 500 caractères.';
        }
        if ($errors) {
            return $errors;
        }

        try {
            $this->em->wrapInTransaction(function (EntityManagerInterface $em) use ($id, $technicianId, $start, $end, $motif, $observation, $actor): void {
                $conflict = $this->conflicts->checkAndLock((int) $technicianId, $start, $end, null, null, true, $id);
                if (!$conflict['available']) {
                    throw new \DomainException($conflict['message']);
                }
                $technician = $em->getRepository(Technicien::class)->find((int) $technicianId);
                if (!$technician) {
                    throw new \DomainException('Technicien introuvable.');
                }
                if ($id === null) {
                    $absence = new Indisponibilite($technician, $actor, $start, $end, $motif, $observation);
                    $em->persist($absence);
                } else {
                    $absence = $em->find(Indisponibilite::class, $id);
                    if (!$absence || $absence->getStatut() !== Indisponibilite::STATUT_ACTIVE
                        || $absence->getTechnicien()->getId() !== $technician->getId()) {
                        throw new \DomainException('Cette indisponibilité ne peut plus être modifiée.');
                    }
                    $absence->setInterval($start, $end)->setMotif($motif)->setObservation($observation);
                }
                $em->flush();
                $this->audit($actor->getId(), $id ?? (int) $absence->getId(), $id === null ? 'create' : 'update', 'succès');
            });
        } catch (\DomainException $e) {
            return ['_' => $e->getMessage()];
        } catch (\Throwable $e) {
            $this->logger->error('admin.disponibilites operation failed', ['exception' => $e]);
            return ['_' => 'Enregistrement impossible. Vérifiez le créneau et réessayez.'];
        }
        return [];
    }

    public function cancel(int $id, User $actor): void
    {
        $this->em->wrapInTransaction(function (EntityManagerInterface $em) use ($id, $actor): void {
            $row = $this->db->fetchAssociative('SELECT technicien_id FROM indisponibilite WHERE id=?', [$id]);
            if (!$row) {
                throw new \DomainException('Indisponibilité introuvable.');
            }
            $technicianId = (int) $row['technicien_id'];
            $this->db->fetchOne('SELECT id FROM technicien WHERE id=? FOR UPDATE', [$technicianId]);
            $row = $this->db->fetchAssociative('SELECT technicien_id FROM indisponibilite WHERE id=? FOR UPDATE', [$id]);
            if (!$row || (int) $row['technicien_id'] !== $technicianId) {
                throw new \DomainException('Indisponibilité introuvable.');
            }
            $absence = $em->find(Indisponibilite::class, $id);
            if (!$absence || $absence->getStatut() !== Indisponibilite::STATUT_ACTIVE) {
                throw new \DomainException('Cette indisponibilité est déjà annulée.');
            }
            $absence->cancel();
            $em->flush();
            $this->audit($actor->getId(), $id, 'cancel', 'succès');
        });
    }

    private static function parseInput(mixed $value): ?\DateTimeImmutable
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/D', $value)) {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value, new \DateTimeZone(self::TIMEZONE));
        $errors = \DateTimeImmutable::getLastErrors();
        return $date && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
            && $date->format('Y-m-d\TH:i') === $value ? $date : null;
    }

    private function audit(int $actor, int $target, string $action, string $result): void
    {
        $this->logger->notice(sprintf('admin.disponibilites actor=%d target=%d action=%s result=%s', $actor, $target, $action, $result));
    }
}
