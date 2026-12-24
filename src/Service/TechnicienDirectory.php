<?php
declare(strict_types=1);

namespace App\Service;

use Doctrine\DBAL\Connection;

final readonly class TechnicienDirectory
{
    public function __construct(private Connection $db) {}

    public function listing(array $filters): array
    {
        $query = mb_substr(trim(is_string($filters['q'] ?? null) ? $filters['q'] : ''), 0, 100);
        $department = mb_substr(trim(is_string($filters['department'] ?? null) ? $filters['department'] : ''), 0, 80);
        $specialty = filter_var($filters['specialty'] ?? '', FILTER_VALIDATE_INT);
        $status = is_string($filters['status'] ?? null) ? $filters['status'] : '';
        $sort = is_string($filters['sort'] ?? null) ? $filters['sort'] : 'name';
        $direction = is_string($filters['dir'] ?? null) ? $filters['dir'] : 'asc';
        $pageSize = filter_var($filters['size'] ?? 10, FILTER_VALIDATE_INT);
        if (!in_array($status, ['', 'available', 'busy', 'unavailable', 'leave', 'training', 'absent', 'inactive'], true)
            || !in_array($sort, ['name', 'matricule', 'department'], true)
            || !in_array($direction, ['asc', 'desc'], true)
            || !in_array($pageSize, [10, 25, 50], true)
            || ($specialty === false && ($filters['specialty'] ?? '') !== '')) {
            throw new \InvalidArgumentException('Filtres de techniciens invalides.');
        }

        $now = (new \DateTimeImmutable('now', new \DateTimeZone('Africa/Tunis')))->format('Y-m-d H:i:s');
        $availability = $this->availabilitySql($this->db->quote($now));
        $where = ['1=1'];
        $params = [];
        if ($query !== '') {
            $where[] = "LOCATE(LOWER(?),LOWER(CONCAT_WS(' ',u.nom,u.prenom,u.email,t.matricule,u.departement)))>0 OR EXISTS (
                SELECT 1 FROM technicien_specialite qts JOIN specialite qs ON qs.id=qts.specialite_id
                WHERE qts.technicien_id=t.id AND LOCATE(LOWER(?),LOWER(qs.nom))>0
            )";
            $params[] = $query;
            $params[] = $query;
        }
        if ($department !== '') {
            $where[] = 'u.departement=?';
            $params[] = $department;
        }
        if ($specialty !== false && $specialty > 0) {
            $where[] = 'EXISTS (SELECT 1 FROM technicien_specialite tsf WHERE tsf.technicien_id=t.id AND tsf.specialite_id=?)';
            $params[] = $specialty;
        }
        if ($status === 'inactive') {
            $where[] = '(u.actif=0 OR u.archived_at IS NOT NULL)';
        } elseif ($status !== '') {
            $where[] = "($availability)=?";
            $params[] = $status;
        }
        $predicate = implode(' AND ', array_map(static fn(string $part): string => "($part)", $where));

        $count = (int) $this->db->fetchOne("SELECT COUNT(*) FROM technicien t JOIN app_user u ON u.id=t.user_id WHERE $predicate", $params);
        $pages = max(1, (int) ceil($count / $pageSize));
        $page = min($pages, max(1, (int) ($filters['page'] ?? 1)));
        $offset = ($page - 1) * $pageSize;
        $sortColumn = ['name' => 'u.nom', 'matricule' => 't.matricule', 'department' => 'u.departement'][$sort];
        $rows = $this->db->fetchAllAssociative(<<<SQL
            SELECT t.id technician_id,t.matricule,t.specialite legacy_specialite,t.disponible,
                u.id user_id,u.nom,u.prenom,u.email,u.telephone,u.departement,u.actif,u.archived_at,
                ($availability) availability,
                (SELECT i.titre FROM intervention i WHERE i.technicien_id=t.id AND i.statut IN ('planifiee','affectee')
                    AND i.date_planifiee>=? ORDER BY i.date_planifiee LIMIT 1) next_title,
                (SELECT i.date_planifiee FROM intervention i WHERE i.technicien_id=t.id AND i.statut IN ('planifiee','affectee')
                    AND i.date_planifiee>=? ORDER BY i.date_planifiee LIMIT 1) next_start,
                (SELECT COUNT(*) FROM intervention i WHERE i.technicien_id=t.id) assigned_count,
                (SELECT COUNT(*) FROM intervention i WHERE i.technicien_id=t.id AND i.statut='en_cours') in_progress_count,
                (SELECT COUNT(*) FROM intervention i WHERE i.technicien_id=t.id AND i.statut IN ('terminee','cloturee')) completed_count,
                (SELECT GROUP_CONCAT(s.nom ORDER BY s.nom SEPARATOR '|||')
                    FROM technicien_specialite ts JOIN specialite s ON s.id=ts.specialite_id
                    WHERE ts.technicien_id=t.id AND s.active=1 AND s.archived_at IS NULL) specialties
            FROM technicien t JOIN app_user u ON u.id=t.user_id
            WHERE $predicate
            ORDER BY $sortColumn $direction,t.id
            LIMIT $pageSize OFFSET $offset
            SQL, [$now, $now, ...$params]);

        $stats = $this->db->fetchAssociative(<<<SQL
            SELECT COUNT(*) total,
                COUNT(CASE WHEN ($availability)='available' THEN 1 END) available,
                COUNT(CASE WHEN ($availability)='busy' THEN 1 END) busy,
                COUNT(CASE WHEN ($availability) IN ('unavailable','leave','training','absent') THEN 1 END) unavailable,
                COUNT(CASE WHEN ($availability)='inactive' THEN 1 END) inactive,
                COUNT(CASE WHEN NOT EXISTS (
                    SELECT 1 FROM technicien_specialite ts JOIN specialite s ON s.id=ts.specialite_id
                    WHERE ts.technicien_id=t.id AND s.active=1 AND s.archived_at IS NULL
                ) THEN 1 END) without_specialty
            FROM technicien t JOIN app_user u ON u.id=t.user_id
            SQL);
        $departments = $this->db->fetchFirstColumn("SELECT DISTINCT departement FROM app_user WHERE departement IS NOT NULL AND departement<>'' ORDER BY departement");
        $filters = compact('query', 'department', 'specialty', 'status', 'sort', 'direction', 'pageSize');
        return compact('rows', 'count', 'page', 'pages', 'stats', 'departments', 'filters');
    }

    public function history(int $technicianId): ?array
    {
        $technician = $this->db->fetchAssociative(<<<'SQL'
            SELECT t.id,t.matricule,u.nom,u.prenom,u.email
            FROM technicien t JOIN app_user u ON u.id=t.user_id WHERE t.id=?
            SQL, [$technicianId]);
        if (!$technician) {
            return null;
        }
        $interventions = $this->db->fetchAllAssociative(<<<'SQL'
            SELECT i.id,i.titre,i.statut,i.date_demande,i.date_planifiee,i.date_fin_planifiee,
                c.nom categorie
            FROM intervention i JOIN categorie_intervention c ON c.id=i.categorie_id
            WHERE i.technicien_id=?
            ORDER BY COALESCE(i.date_planifiee,i.date_demande) DESC,i.id DESC
            LIMIT 100
            SQL, [$technicianId]);
        return compact('technician', 'interventions');
    }

    private function availabilitySql(string $now): string
    {
        return "(CASE
            WHEN u.actif=0 OR u.archived_at IS NOT NULL THEN 'inactive'
            WHEN EXISTS (SELECT 1 FROM indisponibilite d WHERE d.technicien_id=t.id AND d.statut='active'
                AND d.motif='conge' AND d.date_debut<=$now AND d.date_fin>$now) THEN 'leave'
            WHEN EXISTS (SELECT 1 FROM indisponibilite d WHERE d.technicien_id=t.id AND d.statut='active'
                AND d.motif='formation' AND d.date_debut<=$now AND d.date_fin>$now) THEN 'training'
            WHEN EXISTS (SELECT 1 FROM indisponibilite d WHERE d.technicien_id=t.id AND d.statut='active'
                AND d.motif IN ('absence','maladie') AND d.date_debut<=$now AND d.date_fin>$now) THEN 'absent'
            WHEN EXISTS (SELECT 1 FROM indisponibilite d WHERE d.technicien_id=t.id AND d.statut='active'
                AND d.date_debut<=$now AND d.date_fin>$now) THEN 'unavailable'
            WHEN EXISTS (SELECT 1 FROM intervention i WHERE i.technicien_id=t.id AND i.statut IN ('planifiee','affectee','en_cours')
                AND COALESCE(i.date_planifiee,i.date_debut)<=$now
                AND COALESCE(i.date_fin_planifiee,i.date_fin)>$now) THEN 'busy'
            WHEN t.disponible=0 THEN 'unavailable'
            ELSE 'available'
        END)";
    }
}
