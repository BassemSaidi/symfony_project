<?php

namespace App\Repository;

use App\Dto\FiltreIntervention;
use App\Entity\Intervention;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Intervention>
 */
class InterventionRepository extends ServiceEntityRepository
{
    public const PAR_PAGE = 20;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Intervention::class);
    }

    /** @return list<Intervention> */
    public function findPourListe(?User $demandeur = null, ?User $intervenant = null): array
    {
        $qb = $this->recentesDAbord();
        if ($demandeur) {
            $qb->andWhere('i.demandeur = :demandeur')->setParameter('demandeur', $demandeur);
        }
        if ($intervenant) {
            $qb->andWhere('i.intervenant = :intervenant')->setParameter('intervenant', $intervenant);
        }

        return $qb->getQuery()->getResult();
    }

    /** @return Paginator<Intervention> */
    public function paginer(FiltreIntervention $filtre, int $page): Paginator
    {
        $query = $this->filtrer($filtre)
            ->setFirstResult(($page - 1) * self::PAR_PAGE)
            ->setMaxResults(self::PAR_PAGE)
            ->getQuery();

        return new Paginator($query, fetchJoinCollection: false);
    }

    /** @return list<Intervention> */
    public function findFiltrees(FiltreIntervention $filtre): array
    {
        return $this->filtrer($filtre)
            ->addSelect('e', 'dep')
            ->leftJoin('i.equipement', 'e')
            ->join('d.departement', 'dep')
            ->getQuery()
            ->getResult();
    }

    private function filtrer(FiltreIntervention $filtre): QueryBuilder
    {
        $qb = $this->recentesDAbord();
        foreach (['statut', 'priorite', 'categorie', 'intervenant'] as $champ) {
            if (null !== $filtre->$champ) {
                $qb->andWhere("i.$champ = :$champ")->setParameter($champ, $filtre->$champ);
            }
        }
        if ($filtre->du) {
            $qb->andWhere('i.dateDemande >= :du')->setParameter('du', $filtre->du->setTime(0, 0));
        }
        if ($filtre->au) {
            $qb->andWhere('i.dateDemande < :lendemain')->setParameter('lendemain', $filtre->au->setTime(0, 0)->modify('+1 day'));
        }

        return $qb;
    }

    private function recentesDAbord(): QueryBuilder
    {
        return $this->createQueryBuilder('i')
            ->addSelect('c', 'd', 't')
            ->join('i.categorie', 'c')
            ->join('i.demandeur', 'd')
            ->leftJoin('i.intervenant', 't')
            ->orderBy('i.dateDemande', 'DESC')
            ->addOrderBy('i.id', 'DESC');
    }
}
