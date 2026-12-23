<?php

namespace App\Repository;

use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;

/**
 * @extends ServiceEntityRepository<User>
 */
class UserRepository extends ServiceEntityRepository implements PasswordUpgraderInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    /** Remplace automatiquement un ancien hachage par un plus récent à la connexion. */
    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if (!$user instanceof User) {
            throw new UnsupportedUserException(sprintf('Instances of "%s" are not supported.', $user::class));
        }

        $user->setPassword($newHashedPassword);
        $this->getEntityManager()->flush();
    }

    /** @return list<User> */
    public function findIntervenantsActifs(): array
    {
        return $this->createQueryBuilder('u')
            ->addSelect('s')
            ->leftJoin('u.specialite', 's')
            ->where('u.isActive = true')
            ->andWhere('u.roles LIKE :role')
            ->setParameter('role', '%"'.User::ROLE_INTERVENANT.'"%')
            ->orderBy('u.nom')
            ->addOrderBy('u.prenom')
            ->getQuery()
            ->getResult();
    }
}
