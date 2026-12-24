<?php
declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Repository\AdminUsers;
use App\Service\SpecialiteManager;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\{CurrentUser, IsGranted};

#[IsGranted('ROLE_ADMIN')]
final class AdminSpecialiteController extends AbstractController
{
    #[Route('/admin/specialites', name: 'admin_specialites', methods: ['GET', 'POST'])]
    public function index(Request $request, #[CurrentUser] User $actor, SpecialiteManager $manager, AdminUsers $users): Response
    {
        if ($request->isMethod('POST')) {
            $input = $request->request->all();
            $id = isset($input['id']) && ctype_digit((string) $input['id']) ? (int) $input['id'] : null;
            $tokenId = $id === null ? 'specialite.create' : 'specialite.edit.'.$id;
            if (!$this->isCsrfTokenValid($tokenId, is_string($input['_token'] ?? null) ? $input['_token'] : '')) {
                return new Response('Formulaire expiré. Actualisez la page.', 403, ['Cache-Control' => 'no-store']);
            }
            $errors = $manager->save($id, $input['nom'] ?? null, $input['description'] ?? null, (int) $actor->getId());
            if (!$errors) {
                $this->addFlash('success', $id === null ? 'Spécialité créée.' : 'Spécialité mise à jour.');
                return $this->redirectToRoute('admin_specialites', [], 303);
            }
            $form = ['id' => $id, 'nom' => $input['nom'] ?? '', 'description' => $input['description'] ?? ''];
            return $this->renderIndex($request, $manager, $users, $actor, $errors, $form, true, 422);
        }

        return $this->renderIndex($request, $manager, $users, $actor);
    }

    #[Route('/admin/specialites/{id}/{action}', name: 'admin_specialite_action', requirements: ['id' => '\d+', 'action' => 'activate|deactivate|archive|restore'], methods: ['POST'])]
    public function change(int $id, string $action, Request $request, #[CurrentUser] User $actor, SpecialiteManager $manager): Response
    {
        if (!$this->isCsrfTokenValid("specialite.$action.$id", (string) $request->request->get('_token'))) {
            return new Response('Formulaire expiré. Actualisez la page.', 403, ['Cache-Control' => 'no-store']);
        }
        try {
            $manager->changeState($id, $action, (int) $actor->getId());
            $this->addFlash('success', match ($action) {
                'activate' => 'Spécialité activée.',
                'deactivate' => 'Spécialité désactivée.',
                'archive' => 'Spécialité archivée.',
                'restore' => 'Spécialité restaurée, elle reste désactivée.',
            });
        } catch (\DomainException $e) {
            $this->addFlash('error', $e->getMessage());
        }
        return $this->redirectToRoute('admin_specialites', $request->query->all(), 303);
    }

    #[Route('/admin/techniciens/{id}/specialites', name: 'admin_technician_specialties', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function technicianSpecialties(int $id, Request $request, #[CurrentUser] User $actor, SpecialiteManager $manager): Response
    {
        $technician = $manager->technician($id);
        if (!$technician) {
            throw $this->createNotFoundException();
        }
        $options = $manager->options(true);
        $selected = $manager->technicianSpecialties($id);
        $errors = [];
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid("technician.specialties.$id", (string) $request->request->get('_token'))) {
                return new Response('Formulaire expiré. Actualisez la page.', 403, ['Cache-Control' => 'no-store']);
            }
            $raw = $request->request->all('specialites');
            try {
                if (!$technician['actif'] || $technician['archived_at'] !== null) {
                    throw new \DomainException('Un compte désactivé ou archivé ne peut pas recevoir de nouvelles spécialités.');
                }
                $manager->updateTechnicianSpecialties($id, $raw, (int) $actor->getId());
                $this->addFlash('success', 'Spécialités du technicien mises à jour.');
                return $this->redirectToRoute('admin_technician_specialties', ['id' => $id], 303);
            } catch (\DomainException $e) {
                $errors['_'] = $e->getMessage();
                $selected = $raw;
            }
        }

        return $this->render('admin/techniciens/specialites.html.twig', [
            'title' => 'Spécialités du technicien',
            'technician' => $technician,
            'options' => $options,
            'selected' => array_map('intval', $selected),
            'errors' => $errors,
            'name' => trim(($technician['prenom'] ?? '').' '.($technician['nom'] ?? '')) ?: $technician['matricule'],
        ]);
    }

    private function renderIndex(
        Request $request,
        SpecialiteManager $manager,
        AdminUsers $users,
        User $actor,
        array $errors = [],
        array $form = [],
        bool $open = false,
        int $status = 200
    ): Response
    {
        try {
            $listing = $manager->listing(
                $request->query->getString('q'),
                $request->query->getString('status'),
                $request->query->getString('sort', 'name'),
                $request->query->getInt('page', 1)
            );
        } catch (\InvalidArgumentException $e) {
            throw $this->createBadRequestException($e->getMessage());
        }
        return $this->render('admin/specialites/index.html.twig', $listing + [
            'title' => 'Gestion des spécialités',
            'statuses' => SpecialiteManager::STATUSES,
            'form' => $form,
            'errors' => $errors,
            'openForm' => $open,
            'unread' => $users->summary((int) $actor->getId())['unread'],
            'name' => trim(($actor->getPrenom() ?? '').' '.($actor->getNom() ?? '')) ?: 'Administrateur',
        ], new Response('', $status))->setPrivate()->setCache(['no_store' => true]);
    }
}
