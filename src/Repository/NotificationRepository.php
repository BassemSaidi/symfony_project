<?php

namespace App\Repository;

use App\Entity\Notification;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Notification>
 */
class NotificationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Notification::class);
    }

    /** @return list<Notification> */
    public function findRecentes(User $user, int $limite = 50): array
    {
        return $this->createQueryBuilder('n')
            ->addSelect('i')
            ->join('n.intervention', 'i')
            ->where('n.destinataire = :user')
            ->setParameter('user', $user)
            ->orderBy('n.id', 'DESC')
            ->setMaxResults($limite)
            ->getQuery()
            ->getResult();
    }

    public function compterNonLues(User $user): int
    {
        return $this->count(['destinataire' => $user, 'estLue' => false]);
    }

    public function toutMarquerLu(User $user): void
    {
        $this->createQueryBuilder('n')
            ->update()
            ->set('n.estLue', 'true')
            ->where('n.destinataire = :user')
            ->setParameter('user', $user)
            ->getQuery()
            ->execute();
    }
}
