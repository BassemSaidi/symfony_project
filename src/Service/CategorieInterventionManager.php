<?php
declare(strict_types=1);

namespace App\Service;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Psr\Log\LoggerInterface;

final readonly class CategorieInterventionManager
{
    public const STATUSES = ['active' => 'Actives', 'inactive' => 'Désactivées', 'archived' => 'Archivées'];

    public function __construct(private Connection $db, private LoggerInterface $logger) {}

    public function listing(string $query, string $status, string $sort, int $page): array
    {
        if ($status !== '' && !isset(self::STATUSES[$status])) {
            throw new \InvalidArgumentException('Filtre de statut invalide.');
        }
        $sortColumns = ['id' => 'c.id', 'name' => 'c.nom', 'priority' => 'c.priorite_defaut', 'interventions' => 'intervention_count'];
        if (!isset($sortColumns[$sort])) {
            throw new \InvalidArgumentException('Tri invalide.');
        }
        $query = mb_substr(trim($query), 0, 100);
        $where = '1=1';
        $params = [];
        if ($status === 'archived') {
            $where .= ' AND c.archived_at IS NOT NULL';
        } else {
            $where .= ' AND c.archived_at IS NULL';
            if ($status === 'active') {
                $where .= ' AND c.active=1';
            } elseif ($status === 'inactive') {
                $where .= ' AND c.active=0';
            }
        }
        if ($query !== '') {
            $where .= ' AND (LOCATE(LOWER(?),LOWER(c.nom))>0 OR LOCATE(LOWER(?),LOWER(COALESCE(c.description, \'\')))>0)';
            $params[] = $query;
            $params[] = $query;
        }
        $total = (int) $this->db->fetchOne("SELECT COUNT(*) FROM categorie_intervention c WHERE $where", $params);
        $pages = max(1, (int) ceil($total / 20));
        $page = min($pages, max(1, $page));
        $offset = ($page - 1) * 20;
        $rows = $this->db->fetchAllAssociative(<<<SQL
            SELECT c.id,c.nom,c.description,c.priorite_defaut,c.active,c.created_at,c.updated_at,c.archived_at,
                (SELECT COUNT(*) FROM intervention i WHERE i.categorie_id=c.id) intervention_count,
                (SELECT COUNT(*) FROM categorie_intervention_specialite cs WHERE cs.categorie_id=c.id) required_specialties,
                (SELECT COUNT(*) FROM categorie_intervention_specialite cs
                    JOIN specialite s ON s.id=cs.specialite_id
                    WHERE cs.categorie_id=c.id AND s.active=1 AND s.archived_at IS NULL) active_specialties,
                (SELECT GROUP_CONCAT(s.nom ORDER BY s.nom SEPARATOR '|||')
                    FROM categorie_intervention_specialite cs JOIN specialite s ON s.id=cs.specialite_id
                    WHERE cs.categorie_id=c.id) specialties,
                (SELECT GROUP_CONCAT(cs.specialite_id ORDER BY cs.specialite_id SEPARATOR ',')
                    FROM categorie_intervention_specialite cs WHERE cs.categorie_id=c.id) specialty_ids,
                (SELECT i.titre FROM intervention i WHERE i.categorie_id=c.id ORDER BY i.id DESC LIMIT 1) latest_intervention,
                (SELECT i.statut FROM intervention i WHERE i.categorie_id=c.id ORDER BY i.id DESC LIMIT 1) latest_intervention_status,
                (SELECT COALESCE(i.date_planifiee,i.date_demande) FROM intervention i WHERE i.categorie_id=c.id ORDER BY i.id DESC LIMIT 1) latest_intervention_date
            FROM categorie_intervention c
            WHERE $where
            ORDER BY {$sortColumns[$sort]} DESC,c.id DESC
            LIMIT 20 OFFSET $offset
            SQL, $params);

        $stats = $this->db->fetchAssociative(<<<'SQL'
            SELECT COUNT(*) total,
                COUNT(CASE WHEN archived_at IS NULL AND active=1 THEN 1 END) active,
                COUNT(CASE WHEN archived_at IS NULL AND active=0 THEN 1 END) inactive,
                COUNT(CASE WHEN archived_at IS NOT NULL THEN 1 END) archived
            FROM categorie_intervention
            SQL);
        $stats['without_specialty'] = (int) $this->db->fetchOne(<<<'SQL'
            SELECT COUNT(*) FROM categorie_intervention c
            WHERE c.archived_at IS NULL AND NOT EXISTS (
                SELECT 1 FROM categorie_intervention_specialite cs WHERE cs.categorie_id=c.id
            )
            SQL);
        $stats['most_requested'] = $this->db->fetchAssociative(<<<'SQL'
            SELECT c.nom,COUNT(i.id) count
            FROM categorie_intervention c JOIN intervention i ON i.categorie_id=c.id
            GROUP BY c.id,c.nom ORDER BY count DESC,c.nom LIMIT 1
            SQL) ?: null;

        return compact('rows', 'total', 'page', 'pages', 'stats', 'query', 'status', 'sort');
    }

    public function save(?int $id, array $input, int $actor): array
    {
        if (array_diff(array_keys($input), ['id', 'nom', 'description', 'priorite_defaut', 'specialites', '_token'])) {
            return ['_' => 'Le formulaire contient des champs non autorisés.'];
        }
        $name = is_string($input['nom'] ?? null) ? preg_replace('/\s+/u', ' ', trim($input['nom'])) : '';
        $description = is_string($input['description'] ?? null) ? trim($input['description']) : '';
        $priority = filter_var($input['priorite_defaut'] ?? null, FILTER_VALIDATE_INT);
        $specialtyIds = $input['specialites'] ?? [];
        $errors = [];
        if (!is_string($name) || $name === '' || mb_strlen($name) > 120 || preg_match('/[\p{Cc}<>]/u', $name)) {
            $errors['nom'] = 'Saisissez un nom valide de 1 à 120 caractères.';
        }
        if (mb_strlen($description) > 5000 || preg_match('/[\p{Cc}]/u', $description)) {
            $errors['description'] = 'La description ne peut pas dépasser 5 000 caractères.';
        }
        if (!is_int($priority) || !PriorityLevels::isValid($priority)) {
            $errors['priorite_defaut'] = 'Choisissez un niveau de priorité valide.';
        }
        if (!is_array($specialtyIds) || count($specialtyIds) > 100) {
            $errors['specialites'] = 'Sélection de spécialités invalide.';
            $specialtyIds = [];
        } else {
            foreach ($specialtyIds as $specialtyId) {
                if ((!is_string($specialtyId) && !is_int($specialtyId))
                    || !ctype_digit((string) $specialtyId)
                    || (int) $specialtyId < 1) {
                    $errors['specialites'] = 'La sélection contient un identifiant de spécialité invalide.';
                    break;
                }
            }
            $specialtyIds = array_values(array_unique(array_map('intval', $specialtyIds)));
        }
        if ($errors) {
            return $errors;
        }

        try {
            $this->db->transactional(function (Connection $db) use ($id, $name, $description, $priority, $specialtyIds, $actor): void {
                $normalizedName = self::normalizeName($name);
                foreach ($db->fetchAllAssociative('SELECT id,nom FROM categorie_intervention FOR UPDATE') as $existing) {
                    if ((int) $existing['id'] !== $id && self::normalizeName((string) $existing['nom']) === $normalizedName) {
                        throw new \DomainException('Une catégorie portant ce nom existe déjà.');
                    }
                }
                $currentIds = $id === null ? [] : array_map('strval', $db->fetchFirstColumn(
                    'SELECT specialite_id FROM categorie_intervention_specialite WHERE categorie_id=?',
                    [$id]
                ));
                if ($specialtyIds) {
                    $marks = implode(',', array_fill(0, count($specialtyIds), '?'));
                    $count = (int) $db->fetchOne("SELECT COUNT(*) FROM specialite WHERE id IN ($marks) AND (active=1 AND archived_at IS NULL OR id IN (".implode(',', array_map('intval', $currentIds ?: [0]))."))", array_map('intval', $specialtyIds));
                    if ($count !== count($specialtyIds)) {
                        throw new \DomainException('Une spécialité sélectionnée est désactivée ou archivée.');
                    }
                }
                $now = date('Y-m-d H:i:s');
                if ($id === null) {
                    $db->insert('categorie_intervention', [
                        'nom' => $name, 'description' => $description ?: null, 'priorite_defaut' => $priority,
                        'active' => 1, 'created_at' => $now, 'updated_at' => $now,
                    ]);
                    $id = (int) $db->lastInsertId();
                    $action = 'create';
                } else {
                    $category = $db->fetchAssociative('SELECT id,archived_at FROM categorie_intervention WHERE id=? FOR UPDATE', [$id]);
                    if (!$category || $category['archived_at'] !== null) {
                        throw new \DomainException('Cette catégorie est absente ou archivée.');
                    }
                    $db->update('categorie_intervention', [
                        'nom' => $name, 'description' => $description ?: null, 'priorite_defaut' => $priority, 'updated_at' => $now,
                    ], ['id' => $id]);
                    $action = 'update';
                }
                $db->delete('categorie_intervention_specialite', ['categorie_id' => $id]);
                foreach ($specialtyIds as $specialtyId) {
                    $db->insert('categorie_intervention_specialite', ['categorie_id' => $id, 'specialite_id' => (int) $specialtyId]);
                }
                $this->audit($actor, $id, $action, 'succès');
            });
        } catch (\DomainException $e) {
            return ['_' => $e->getMessage()];
        } catch (UniqueConstraintViolationException) {
            return ['nom' => 'Une catégorie portant ce nom existe déjà.'];
        }
        return [];
    }

    public function changeState(int $id, string $action, int $actor): void
    {
        $this->db->transactional(function (Connection $db) use ($id, $action, $actor): void {
            $category = $db->fetchAssociative('SELECT id,active,archived_at FROM categorie_intervention WHERE id=? FOR UPDATE', [$id]);
            if (!$category) {
                throw new \DomainException('Catégorie introuvable.');
            }
            $now = date('Y-m-d H:i:s');
            if ($action === 'archive' && $category['archived_at'] === null) {
                $db->update('categorie_intervention', ['active' => 0, 'archived_at' => $now, 'updated_at' => $now], ['id' => $id]);
            } elseif ($action === 'restore' && $category['archived_at'] !== null) {
                $db->update('categorie_intervention', ['active' => 0, 'archived_at' => null, 'updated_at' => $now], ['id' => $id]);
            } elseif ($action === 'activate' && $category['archived_at'] === null && !(bool) $category['active']) {
                $db->update('categorie_intervention', ['active' => 1, 'updated_at' => $now], ['id' => $id]);
            } elseif ($action === 'deactivate' && $category['archived_at'] === null && (bool) $category['active']) {
                $db->update('categorie_intervention', ['active' => 0, 'updated_at' => $now], ['id' => $id]);
            } else {
                throw new \DomainException('Cette action ne correspond pas au statut actuel.');
            }
            $this->audit($actor, $id, $action, 'succès');
        });
    }

    public function options(bool $includeArchived = false): array
    {
        return $this->db->fetchAllAssociative(
            'SELECT id,nom,description,priorite_defaut,active,archived_at FROM categorie_intervention '
            .($includeArchived ? '' : 'WHERE archived_at IS NULL ')
            .'ORDER BY active DESC,nom'
        );
    }

    private function audit(int $actor, int $target, string $action, string $result): void
    {
        $this->logger->notice(sprintf('admin.categories actor=%d target=%d action=%s result=%s', $actor, $target, $action, $result));
    }

    private static function normalizeName(string $name): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim($name)) ?? '');
    }
}
