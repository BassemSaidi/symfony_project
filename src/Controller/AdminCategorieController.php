<?php
declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Repository\AdminUsers;
use App\Service\{CategorieInterventionManager, PriorityLevels, SpecialiteManager};
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\{CurrentUser, IsGranted};

#[IsGranted('ROLE_ADMIN')]
final class AdminCategorieController extends AbstractController
{
    #[Route('/admin/categories', name: 'admin_categories', methods: ['GET', 'POST'])]
    public function index(
        Request $request,
        #[CurrentUser] User $actor,
        AdminUsers $users,
        CategorieInterventionManager $manager,
        SpecialiteManager $specialites
    ): Response {
        if ($request->isMethod('POST')) {
            $input = $request->request->all();
            $id = isset($input['id']) && ctype_digit((string) $input['id']) ? (int) $input['id'] : null;
            $tokenId = $id === null ? 'categorie.create' : 'categorie.edit.'.$id;
            if (!$this->isCsrfTokenValid($tokenId, is_string($input['_token'] ?? null) ? $input['_token'] : '')) {
                return new Response('Formulaire expiré. Actualisez la page.', 403, ['Cache-Control' => 'no-store']);
            }
            $errors = $manager->save($id, $input, (int) $actor->getId());
            if (!$errors) {
                $this->addFlash('success', $id === null ? 'Catégorie créée.' : 'Catégorie mise à jour.');
                return $this->redirectToRoute('admin_categories', [], 303);
            }
            $form = $input;
            $form['id'] = $id;
            return $this->renderIndex($request, $manager, $specialites, $users, $actor, $errors, $form, true, 422);
        }

        return $this->renderIndex($request, $manager, $specialites, $users, $actor);
    }

    #[Route('/admin/categories/{id}/{action}', name: 'admin_category_action', requirements: ['id' => '\d+', 'action' => 'activate|deactivate|archive|restore'], methods: ['POST'])]
    public function change(int $id, string $action, Request $request, #[CurrentUser] User $actor, CategorieInterventionManager $manager): Response
    {
        if (!$this->isCsrfTokenValid("categorie.$action.$id", (string) $request->request->get('_token'))) {
            return new Response('Formulaire expiré. Actualisez la page.', 403, ['Cache-Control' => 'no-store']);
        }
        try {
            $manager->changeState($id, $action, (int) $actor->getId());
            $this->addFlash('success', match ($action) {
                'activate' => 'Catégorie activée.',
                'deactivate' => 'Catégorie désactivée.',
                'archive' => 'Catégorie archivée. Son historique est conservé.',
                'restore' => 'Catégorie restaurée, elle reste désactivée.',
            });
        } catch (\DomainException $e) {
            $this->addFlash('error', $e->getMessage());
        }
        return $this->redirectToRoute('admin_categories', $request->query->all(), 303);
    }

    private function renderIndex(
        Request $request,
        CategorieInterventionManager $manager,
        SpecialiteManager $specialites,
        AdminUsers $users,
        User $actor,
        array $errors = [],
        array $form = [],
        bool $open = false,
        int $status = 200
    ): Response {
        if (isset($form['specialites']) && !is_array($form['specialites'])) {
            $form['specialites'] = [];
        }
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
        return $this->render('admin/categories/index.html.twig', $listing + [
            'title' => 'Gestion des catégories',
            'statuses' => CategorieInterventionManager::STATUSES,
            'specialties' => $specialites->options(true),
            'priorities' => PriorityLevels::LEVELS,
            'form' => $form,
            'errors' => $errors,
            'openForm' => $open,
            'unread' => $users->summary((int) $actor->getId())['unread'],
            'name' => trim(($actor->getPrenom() ?? '').' '.($actor->getNom() ?? '')) ?: 'Administrateur',
        ], new Response('', $status))->setPrivate()->setCache(['no_store' => true]);
    }
}
