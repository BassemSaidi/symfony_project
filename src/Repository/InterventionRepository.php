<?php

namespace App\Repository;

use App\Entity\Intervention;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Intervention>
 */
class InterventionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Intervention::class);
    }

    /** @return list<Intervention> */
    public function findPourListe(?User $demandeur = null, ?User $intervenant = null): array
    {
        $qb = $this->createQueryBuilder('i')
            ->addSelect('c', 'd', 't')
            ->join('i.categorie', 'c')
            ->join('i.demandeur', 'd')
            ->leftJoin('i.intervenant', 't')
            ->orderBy('i.dateDemande', 'DESC')
            ->addOrderBy('i.id', 'DESC');

        if ($demandeur) {
            $qb->andWhere('i.demandeur = :demandeur')->setParameter('demandeur', $demandeur);
        }
        if ($intervenant) {
            $qb->andWhere('i.intervenant = :intervenant')->setParameter('intervenant', $intervenant);
        }

        return $qb->getQuery()->getResult();
    }
}
