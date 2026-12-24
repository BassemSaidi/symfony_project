<?php
declare(strict_types=1);

namespace App\Service;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Psr\Log\LoggerInterface;

final readonly class SpecialiteManager
{
    public const STATUSES = [
        'active' => 'Actives',
        'inactive' => 'Désactivées',
        'archived' => 'Archivées',
    ];

    public function __construct(private Connection $db, private LoggerInterface $logger) {}

    public function listing(string $query, string $status, string $sort, int $page): array
    {
        if ($status !== '' && !isset(self::STATUSES[$status])) {
            throw new \InvalidArgumentException('Filtre de statut invalide.');
        }
        $sortColumns = ['id' => 's.id', 'name' => 's.nom', 'created' => 's.created_at', 'technicians' => 'technician_count'];
        if (!isset($sortColumns[$sort])) {
            throw new \InvalidArgumentException('Tri invalide.');
        }
        $query = mb_substr(trim($query), 0, 100);
        $where = '1=1';
        $params = [];
        if ($status === 'archived') {
            $where .= ' AND s.archived_at IS NOT NULL';
        } else {
            $where .= ' AND s.archived_at IS NULL';
            if ($status === 'active') {
                $where .= ' AND s.active=1';
            } elseif ($status === 'inactive') {
                $where .= ' AND s.active=0';
            }
        }
        if ($query !== '') {
            $where .= ' AND (LOCATE(LOWER(?), LOWER(s.nom))>0 OR LOCATE(LOWER(?), LOWER(COALESCE(s.description, \'\')))>0)';
            $params[] = $query;
            $params[] = $query;
        }

        $total = (int) $this->db->fetchOne("SELECT COUNT(*) FROM specialite s WHERE $where", $params);
        $pages = max(1, (int) ceil($total / 20));
        $page = min($pages, max(1, $page));
        $offset = ($page - 1) * 20;
        $direction = $sort === 'name' ? 'ASC' : 'DESC';
        $rows = $this->db->fetchAllAssociative(<<<SQL
            SELECT s.id,s.nom,s.description,s.active,s.created_at,s.updated_at,s.archived_at,
                (SELECT COUNT(*) FROM technicien_specialite ts WHERE ts.specialite_id=s.id) technician_count,
                (SELECT COUNT(*) FROM categorie_intervention_specialite cs WHERE cs.specialite_id=s.id) category_count
            FROM specialite s
            WHERE $where
            ORDER BY {$sortColumns[$sort]} $direction, s.id DESC
            LIMIT 20 OFFSET $offset
            SQL, $params);

        $stats = $this->db->fetchAssociative(<<<'SQL'
            SELECT COUNT(*) total,
                COUNT(CASE WHEN archived_at IS NULL AND active=1 THEN 1 END) active,
                COUNT(CASE WHEN archived_at IS NULL AND active=0 THEN 1 END) inactive,
                COUNT(CASE WHEN archived_at IS NOT NULL THEN 1 END) archived
            FROM specialite
            SQL);
        $stats['technicians_without_specialty'] = (int) $this->db->fetchOne(<<<'SQL'
            SELECT COUNT(*) FROM technicien t
            JOIN app_user u ON u.id=t.user_id
            WHERE u.archived_at IS NULL AND u.actif=1
            AND NOT EXISTS (
                SELECT 1 FROM technicien_specialite ts JOIN specialite s ON s.id=ts.specialite_id
                WHERE ts.technicien_id=t.id AND s.active=1 AND s.archived_at IS NULL
            )
            SQL);

        return compact('rows', 'total', 'page', 'pages', 'stats', 'query', 'status', 'sort');
    }

    public function options(bool $includeArchived = false): array
    {
        return $this->db->fetchAllAssociative(
            'SELECT id,nom,active,archived_at FROM specialite '.($includeArchived ? '' : 'WHERE archived_at IS NULL').' ORDER BY active DESC, nom'
        );
    }

    public function save(?int $id, mixed $rawName, mixed $rawDescription, int $actor): array
    {
        $name = is_string($rawName) ? preg_replace('/\s+/u', ' ', trim($rawName)) : '';
        $description = is_string($rawDescription) ? trim($rawDescription) : '';
        $errors = [];
        if (!is_string($name) || $name === '' || mb_strlen($name) > 255 || preg_match('/[\p{Cc}<>]/u', $name)) {
            $errors['nom'] = 'Saisissez un nom valide de 1 à 255 caractères.';
        }
        if (mb_strlen($description) > 5000 || preg_match('/[\p{Cc}]/u', $description)) {
            $errors['description'] = 'La description ne peut pas dépasser 5 000 caractères.';
        }
        if ($errors) {
            return $errors;
        }

        try {
            $this->db->transactional(function (Connection $db) use ($id, $name, $description, $actor): void {
                $normalizedName = self::normalizeName($name);
                foreach ($db->fetchAllAssociative('SELECT id,nom FROM specialite FOR UPDATE') as $existing) {
                    if ((int) $existing['id'] !== $id && self::normalizeName((string) $existing['nom']) === $normalizedName) {
                        throw new \DomainException('Une spécialité portant ce nom existe déjà.');
                    }
                }
                if ($id === null) {
                    $db->insert('specialite', ['nom' => $name, 'description' => $description ?: null, 'created_at' => date('Y-m-d H:i:s')]);
                    $id = (int) $db->lastInsertId();
                    $action = 'create';
                } else {
                    $record = $db->fetchAssociative('SELECT id,archived_at FROM specialite WHERE id=? FOR UPDATE', [$id]);
                    if (!$record || $record['archived_at'] !== null) {
                        throw new \DomainException('Cette spécialité est absente ou archivée.');
                    }
                    $db->update('specialite', ['nom' => $name, 'description' => $description ?: null, 'updated_at' => date('Y-m-d H:i:s')], ['id' => $id]);
                    $action = 'update';
                }
                $this->audit($actor, $id, $action, 'succès');
            });
        } catch (\DomainException $e) {
            return ['nom' => $e->getMessage()];
        } catch (UniqueConstraintViolationException) {
            return ['nom' => 'Une spécialité portant ce nom existe déjà.'];
        }
        return [];
    }

    public function changeState(int $id, string $action, int $actor): void
    {
        $this->db->transactional(function (Connection $db) use ($id, $action, $actor): void {
            $item = $db->fetchAssociative('SELECT id,active,archived_at FROM specialite WHERE id=? FOR UPDATE', [$id]);
            if (!$item) {
                throw new \DomainException('Spécialité introuvable.');
            }
            $now = date('Y-m-d H:i:s');
            if ($action === 'archive' && $item['archived_at'] === null) {
                $db->update('specialite', ['active' => 0, 'archived_at' => $now, 'updated_at' => $now], ['id' => $id]);
            } elseif ($action === 'restore' && $item['archived_at'] !== null) {
                $db->update('specialite', ['active' => 0, 'archived_at' => null, 'updated_at' => $now], ['id' => $id]);
            } elseif ($action === 'activate' && $item['archived_at'] === null && !(bool) $item['active']) {
                $db->update('specialite', ['active' => 1, 'updated_at' => $now], ['id' => $id]);
            } elseif ($action === 'deactivate' && $item['archived_at'] === null && (bool) $item['active']) {
                $db->update('specialite', ['active' => 0, 'updated_at' => $now], ['id' => $id]);
            } else {
                throw new \DomainException('Cette action ne correspond pas au statut actuel.');
            }
            $this->audit($actor, $id, $action, 'succès');
        });
    }

    public function technician(int $technicianId): ?array
    {
        return $this->db->fetchAssociative(<<<'SQL'
            SELECT t.id,t.matricule,t.specialite legacy_specialite,u.id user_id,u.nom,u.prenom,u.email,u.actif,u.archived_at
            FROM technicien t JOIN app_user u ON u.id=t.user_id WHERE t.id=?
            SQL, [$technicianId]) ?: null;
    }

    public function technicianSpecialties(int $technicianId): array
    {
        return $this->db->fetchFirstColumn('SELECT specialite_id FROM technicien_specialite WHERE technicien_id=?', [$technicianId]);
    }

    public function updateTechnicianSpecialties(int $technicianId, array $ids, int $actor): void
    {
        foreach ($ids as $id) {
            if ((!is_int($id) && (!is_string($id) || !ctype_digit($id))) || (int) $id < 1) {
                throw new \DomainException('La sélection de spécialités contient un identifiant invalide.');
            }
        }
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $this->db->transactional(function (Connection $db) use ($technicianId, $ids, $actor): void {
            $tech = $db->fetchAssociative('SELECT t.id,u.actif,u.archived_at FROM technicien t JOIN app_user u ON u.id=t.user_id WHERE t.id=? FOR UPDATE', [$technicianId]);
            if (!$tech || !(bool) $tech['actif'] || $tech['archived_at'] !== null) {
                throw new \DomainException('Ce technicien est introuvable, désactivé ou archivé.');
            }
            $currentIds = array_map('strval', $db->fetchFirstColumn(
                'SELECT specialite_id FROM technicien_specialite WHERE technicien_id=?',
                [$technicianId]
            ));
            if ($ids) {
                $marks = implode(',', array_fill(0, count($ids), '?'));
                $count = (int) $db->fetchOne("SELECT COUNT(*) FROM specialite WHERE id IN ($marks) AND (active=1 AND archived_at IS NULL OR id IN (".implode(',', array_map('intval', $currentIds ?: [0]))."))", $ids);
                if ($count !== count($ids)) {
                    throw new \DomainException('Une spécialité sélectionnée est désactivée ou archivée.');
                }
            }
            $db->delete('technicien_specialite', ['technicien_id' => $technicianId]);
            foreach ($ids as $specialtyId) {
                $db->insert('technicien_specialite', ['technicien_id' => $technicianId, 'specialite_id' => $specialtyId]);
            }
            $this->audit($actor, $technicianId, 'assign_specialties', 'succès');
        });
    }

    private function audit(int $actor, int $target, string $action, string $result): void
    {
        $this->logger->notice(sprintf('admin.specialites actor=%d target=%d action=%s result=%s', $actor, $target, $action, $result));
    }

    private static function normalizeName(string $name): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim($name)) ?? '');
    }
}
