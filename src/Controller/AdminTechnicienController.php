<?php
declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Repository\AdminUsers;
use App\Service\TechnicienDirectory;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\{CurrentUser, IsGranted};

#[IsGranted('ROLE_ADMIN')]
final class AdminTechnicienController extends AbstractController
{
    #[Route('/admin/techniciens/{id}/historique', name: 'admin_technician_history', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function history(int $id, TechnicienDirectory $directory, AdminUsers $users, #[CurrentUser] User $actor): Response
    {
        $data = $directory->history($id);
        if (!$data) {
            throw $this->createNotFoundException();
        }
        return $this->render('admin/techniciens/historique.html.twig', $data + [
            'title' => 'Historique des interventions',
            'name' => trim(($actor->getPrenom() ?? '').' '.($actor->getNom() ?? '')) ?: 'Administrateur',
            'unread' => $users->summary((int) $actor->getId())['unread'],
        ])->setPrivate()->setCache(['no_store' => true]);
    }
}
