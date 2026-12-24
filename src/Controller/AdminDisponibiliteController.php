<?php
declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Repository\AdminUsers;
use App\Service\DisponibiliteManager;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\{CurrentUser, IsGranted};

#[IsGranted('ROLE_ADMIN')]
final class AdminDisponibiliteController extends AbstractController
{
    #[Route('/admin/disponibilites', name: 'admin_disponibilites', methods: ['GET', 'POST'])]
    public function index(
        Request $request,
        #[CurrentUser] User $actor,
        DisponibiliteManager $manager,
        AdminUsers $users
    ): Response {
        $errors = [];
        $form = [];
        $date = $request->query->getString('date');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)
            && \DateTimeImmutable::createFromFormat('!Y-m-d', $date, new \DateTimeZone('Africa/Tunis'))?->format('Y-m-d') === $date) {
            $form['date_debut'] = $date.'T09:00';
        }
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('indisponibilite.create', (string) $request->request->get('_token'))) {
                return new Response('Formulaire expiré. Actualisez la page.', 403, ['Cache-Control' => 'no-store']);
            }
            $form = $request->request->all();
            $errors = $manager->save(null, $form, $actor);
            if (!$errors) {
                $this->addFlash('success', 'Indisponibilité enregistrée.');
                return $this->redirectToRoute('admin_disponibilites', [], 303);
            }
        }
        return $this->renderPage($request, $actor, $manager, $users, $errors, $form, $errors ? 422 : 200);
    }

    #[Route('/admin/disponibilites/{id}/modifier', name: 'admin_disponibilite_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(
        int $id,
        Request $request,
        #[CurrentUser] User $actor,
        DisponibiliteManager $manager,
        AdminUsers $users
    ): Response {
        $absence = $manager->find($id);
        if (!$absence) {
            throw $this->createNotFoundException();
        }
        $form = self::formValues($absence);
        $errors = [];
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid("indisponibilite.edit.$id", (string) $request->request->get('_token'))) {
                return new Response('Formulaire expiré. Actualisez la page.', 403, ['Cache-Control' => 'no-store']);
            }
            $form = $request->request->all();
            $errors = $manager->save($id, $form, $actor);
            if (!$errors) {
                $this->addFlash('success', 'Indisponibilité mise à jour.');
                return $this->redirectToRoute('admin_disponibilites', [], 303);
            }
        }
        return $this->renderPage($request, $actor, $manager, $users, $errors, $form, $errors ? 422 : 200, $id);
    }

    #[Route('/admin/disponibilites/{id}/annuler', name: 'admin_disponibilite_cancel', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function cancel(int $id, Request $request, #[CurrentUser] User $actor, DisponibiliteManager $manager): Response
    {
        if (!$this->isCsrfTokenValid("indisponibilite.cancel.$id", (string) $request->request->get('_token'))) {
            return new Response('Formulaire expiré. Actualisez la page.', 403, ['Cache-Control' => 'no-store']);
        }
        try {
            $manager->cancel($id, $actor);
            $this->addFlash('success', 'Indisponibilité annulée. Elle ne bloque plus le planning.');
        } catch (\DomainException $e) {
            $this->addFlash('error', $e->getMessage());
        }
        return $this->redirectToRoute('admin_disponibilites', [], 303);
    }

    private function renderPage(
        Request $request,
        User $actor,
        DisponibiliteManager $manager,
        AdminUsers $users,
        array $errors = [],
        array $form = [],
        int $status = 200,
        ?int $editing = null
    ): Response {
        $technicianFilter = $request->query->getInt('technicien') ?: null;
        return $this->render('admin/disponibilites/index.html.twig', [
            'title' => 'Disponibilités',
            'rows' => $manager->listing($technicianFilter),
            'technicians' => $manager->technicians(),
            'technicianFilter' => $technicianFilter,
            'errors' => $errors,
            'form' => $form,
            'editing' => $editing,
            'motifs' => [
                'conge' => 'Congé',
                'maladie' => 'Maladie',
                'formation' => 'Formation',
                'absence' => 'Absence',
                'reunion' => 'Réunion',
                'autre' => 'Autre',
            ],
            'unread' => $users->summary((int) $actor->getId())['unread'],
            'name' => trim(($actor->getPrenom() ?? '').' '.($actor->getNom() ?? '')) ?: 'Administrateur',
        ], new Response('', $status))->setPrivate()->setCache(['no_store' => true]);
    }

    private static function formValues(array $absence): array
    {
        $zone = new \DateTimeZone('Africa/Tunis');
        return [
            'technicien_id' => (string) $absence['technicien_id'],
            'date_debut' => (new \DateTimeImmutable($absence['date_debut'], $zone))->format('Y-m-d\TH:i'),
            'date_fin' => (new \DateTimeImmutable($absence['date_fin'], $zone))->format('Y-m-d\TH:i'),
            'motif' => $absence['motif'],
            'observation' => $absence['observation'] ?? '',
        ];
    }
}
