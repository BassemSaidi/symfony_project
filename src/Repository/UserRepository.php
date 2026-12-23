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
    public function findIntervenants(bool $actifsSeulement = false): array
    {
        return $this->findParRole(User::ROLE_INTERVENANT, $actifsSeulement);
    }

    /** @return list<User> */
    public function findAdministrateursActifs(): array
    {
        return $this->findParRole(User::ROLE_ADMIN, true);
    }

    /** @return list<User> */
    private function findParRole(string $role, bool $actifsSeulement): array
    {
        $qb = $this->createQueryBuilder('u')
            ->addSelect('s')
            ->leftJoin('u.specialite', 's')
            ->where('u.roles LIKE :role')
            ->setParameter('role', '%"'.$role.'"%')
            ->orderBy('u.nom')
            ->addOrderBy('u.prenom');
        if ($actifsSeulement) {
            $qb->andWhere('u.isActive = true');
        }

        return $qb->getQuery()->getResult();
    }
}
