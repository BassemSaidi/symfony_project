<?php
namespace App\Service;

use App\Entity\{Client, Technicien, User};
use Doctrine\ORM\EntityManagerInterface;

final class Profiles
{
    public function __construct(private EntityManagerInterface $em) {}

    public function ensure(User $user): Client|Technicien|null
    {
        $key = ['user' => $user];
        if (in_array('ROLE_CLIENT', $user->getRoles(), true)) {
            $profile = $this->em->getRepository(Client::class)->findOneBy($key) ?? new Client($user);
        } elseif (in_array('ROLE_TECHNICIEN', $user->getRoles(), true)) {
            $profile = $this->em->getRepository(Technicien::class)->findOneBy($key)
                ?? new Technicien($user, sprintf('INT-%06d', $user->getId()));
        } else {
            return null;
        }
        $this->em->persist($profile);
        return $profile;
    }
}
