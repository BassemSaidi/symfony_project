<?php

namespace App\Controller;

use App\Entity\Notification;
use App\Entity\User;
use App\Repository\NotificationRepository;
use App\Security\InterventionVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[Route('/notifications', name: 'app_notification')]
final class NotificationController extends AbstractController
{
    #[Route('', name: 's', methods: ['GET'])]
    public function liste(NotificationRepository $repository, #[CurrentUser] User $user): Response
    {
        return $this->render('notification/liste.html.twig', ['notifications' => $repository->findRecentes($user)]);
    }

    /** Marque la notification comme lue, puis ouvre l'intervention. */
    #[Route('/{id}', name: '_ouvrir', requirements: ['id' => Requirement::DIGITS], methods: ['GET'])]
    public function ouvrir(Notification $notification, EntityManagerInterface $em, #[CurrentUser] User $user): Response
    {
        if ($notification->getDestinataire()->getId() !== $user->getId()) {
            throw $this->createNotFoundException();
        }

        $notification->setEstLue(true);
        $em->flush();

        // Un intervenant remplacé n'a plus accès à l'intervention.
        if (!$this->isGranted(InterventionVoter::VOIR, $notification->getIntervention())) {
            $this->addFlash('warning', 'Vous n\'avez plus accès à cette intervention.');

            return $this->redirectToRoute('app_notifications');
        }

        return $this->redirectToRoute('app_intervention', ['id' => $notification->getIntervention()->getId()]);
    }

    #[Route('/tout-lire', name: '_tout_lire', methods: ['POST'])]
    #[IsCsrfTokenValid('notifications')]
    public function toutLire(NotificationRepository $repository, #[CurrentUser] User $user): Response
    {
        $repository->toutMarquerLu($user);

        return $this->redirectToRoute('app_notifications', status: Response::HTTP_SEE_OTHER);
    }
}
