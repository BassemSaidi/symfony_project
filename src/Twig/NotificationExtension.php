<?php

namespace App\Twig;

use App\Entity\User;
use App\Repository\NotificationRepository;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class NotificationExtension extends AbstractExtension
{
    public function __construct(
        private readonly Security $security,
        private readonly NotificationRepository $notifications,
    ) {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('notifications_non_lues', $this->nonLues(...))];
    }

    public function nonLues(): int
    {
        $user = $this->security->getUser();

        return $user instanceof User ? $this->notifications->compterNonLues($user) : 0;
    }
}
