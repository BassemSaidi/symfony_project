<?php
namespace App\Repository;

use Doctrine\DBAL\Connection;

final readonly class DashboardInterventions
{
    public function __construct(private Connection $db) {}

    public function search(string $q, string $status, string $sort, int $page): array
    {
        $query = $this->db->createQueryBuilder()
            ->from('intervention', 'i')
            ->join('i', 'client', 'c', 'c.id=i.client_id')
            ->join('c', 'app_user', 'u', 'u.id=c.user_id')
            ->join('i', 'categorie_intervention', 'k', 'k.id=i.categorie_id')
            ->leftJoin('i', 'technicien', 't', 't.id=i.technicien_id')
            ->leftJoin('t', 'app_user', 'a', 'a.id=t.user_id');
        if ($q !== '') {
            $query->andWhere("LOCATE(:q, CONCAT_WS(' ', CONCAT('INT-',i.id), i.titre, u.prenom, u.nom, k.nom, a.prenom, a.nom, t.matricule)) > 0")
                ->setParameter('q', $q);
        }
        if ($status !== '') {
            $query->andWhere('i.statut=:status')->setParameter('status', $status);
        }
        $total = (int) $query->select('COUNT(*)')->fetchOne();
        $pages = max(1, (int) ceil($total / 8));
        $page = max(1, min($page, $pages));
        $direction = $sort === 'asc' ? 'ASC' : 'DESC';
        $rows = $query->select("i.id, i.titre, i.date_demande, i.statut, i.priorite, k.nom categorie,
            TRIM(CONCAT_WS(' ',u.prenom,u.nom)) client,
            COALESCE(NULLIF(TRIM(CONCAT_WS(' ',a.prenom,a.nom)),''),t.matricule) technicien")
            ->orderBy('i.date_demande', $direction)->addOrderBy('i.id', $direction)
            ->setFirstResult(($page - 1) * 8)->setMaxResults(8)->fetchAllAssociative();

        return compact('rows', 'total', 'page', 'pages');
    }
}
