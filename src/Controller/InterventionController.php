<?php

namespace App\Controller;

use App\Entity\Intervention;
use App\Entity\User;
use App\Enum\Statut;
use App\Form\AffectationType;
use App\Form\DemandeType;
use App\Form\RapportType;
use App\Repository\InterventionRepository;
use App\Security\InterventionVoter;
use App\Service\CycleIntervention;
use App\Service\TransitionInterditeException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class InterventionController extends AbstractController
{
    public function __construct(private readonly CycleIntervention $cycle)
    {
    }

    #[Route('/demandeur', name: 'app_demandeur', methods: ['GET'])]
    public function mesDemandes(InterventionRepository $repository, #[CurrentUser] User $user): Response
    {
        return $this->render('intervention/liste.html.twig', [
            'titre' => 'Mes demandes',
            'interventions' => $repository->findPourListe(demandeur: $user),
        ]);
    }

    #[Route('/intervenant', name: 'app_intervenant', methods: ['GET'])]
    public function mesInterventions(InterventionRepository $repository, #[CurrentUser] User $user): Response
    {
        return $this->render('intervention/liste.html.twig', [
            'titre' => 'Mes interventions',
            'interventions' => $repository->findPourListe(intervenant: $user),
        ]);
    }

    #[Route('/admin/interventions', name: 'app_admin_intervention_liste', methods: ['GET'])]
    public function toutes(InterventionRepository $repository): Response
    {
        return $this->render('intervention/liste.html.twig', [
            'titre' => 'Interventions',
            'interventions' => $repository->findPourListe(),
        ]);
    }

    #[Route('/demandeur/nouvelle-demande', name: 'app_demande_nouvelle', methods: ['GET', 'POST'])]
    public function nouvelle(Request $request, #[CurrentUser] User $user): Response
    {
        $intervention = (new Intervention())->setDemandeur($user);
        $form = $this->createForm(DemandeType::class, $intervention);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->cycle->creer($intervention);
            $this->addFlash('success', sprintf('Votre demande %s a été enregistrée.', $intervention->getReference()));

            return $this->redirectToRoute('app_intervention', ['id' => $intervention->getId()]);
        }

        return $this->render('intervention/nouvelle.html.twig', ['form' => $form]);
    }

    #[Route('/interventions/{id}', name: 'app_intervention', requirements: ['id' => Requirement::DIGITS], methods: ['GET'])]
    #[IsGranted(InterventionVoter::VOIR, 'intervention')]
    public function detail(Intervention $intervention): Response
    {
        return $this->afficher($intervention);
    }

    #[Route('/interventions/{id}/affecter', name: 'app_intervention_affecter', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    #[IsGranted(InterventionVoter::GERER, 'intervention')]
    public function affecter(Request $request, Intervention $intervention, #[CurrentUser] User $user): Response
    {
        $form = $this->formulaireAffectation($intervention)->handleRequest($request);
        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->afficher($intervention, affectation: $form);
        }

        $intervenant = $form->get('intervenant')->getData();

        return $this->agir($intervention, fn () => $this->cycle->affecter($intervention, $intervenant, $user), sprintf('Intervention affectée à %s.', $intervenant));
    }

    #[Route('/interventions/{id}/demarrer', name: 'app_intervention_demarrer', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    #[IsGranted(InterventionVoter::REALISER, 'intervention')]
    #[IsCsrfTokenValid('intervention_action')]
    public function demarrer(Intervention $intervention, #[CurrentUser] User $user): Response
    {
        return $this->agir($intervention, fn () => $this->cycle->demarrer($intervention, $user), 'Intervention démarrée.');
    }

    #[Route('/interventions/{id}/terminer', name: 'app_intervention_terminer', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    #[IsGranted(InterventionVoter::REALISER, 'intervention')]
    public function terminer(Request $request, Intervention $intervention, #[CurrentUser] User $user): Response
    {
        $form = $this->formulaireRapport($intervention)->handleRequest($request);
        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->afficher($intervention, rapport: $form);
        }

        return $this->agir($intervention, fn () => $this->cycle->terminer($intervention, $form->get('rapport')->getData(), $user), 'Intervention terminée.');
    }

    #[Route('/interventions/{id}/cloturer', name: 'app_intervention_cloturer', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    #[IsGranted(InterventionVoter::GERER, 'intervention')]
    #[IsCsrfTokenValid('intervention_action')]
    public function cloturer(Intervention $intervention, #[CurrentUser] User $user): Response
    {
        return $this->agir($intervention, fn () => $this->cycle->cloturer($intervention, $user), 'Intervention clôturée.');
    }

    #[Route('/interventions/{id}/annuler', name: 'app_intervention_annuler', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    #[IsGranted(InterventionVoter::ANNULER, 'intervention')]
    #[IsCsrfTokenValid('intervention_action')]
    public function annuler(Intervention $intervention, #[CurrentUser] User $user): Response
    {
        return $this->agir($intervention, fn () => $this->cycle->annuler($intervention, $user), 'Demande annulée.');
    }

    private function agir(Intervention $intervention, callable $action, string $message): Response
    {
        try {
            $action();
            $this->addFlash('success', $message);
        } catch (TransitionInterditeException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirectToRoute('app_intervention', ['id' => $intervention->getId()], Response::HTTP_SEE_OTHER);
    }

    private function afficher(Intervention $intervention, ?FormInterface $affectation = null, ?FormInterface $rapport = null): Response
    {
        $statut = $intervention->getStatut();
        if ($this->isGranted(InterventionVoter::GERER, $intervention) && \in_array($statut, [Statut::EN_ATTENTE, Statut::AFFECTEE], true)) {
            $affectation ??= $this->formulaireAffectation($intervention);
        }
        if ($this->isGranted(InterventionVoter::REALISER, $intervention) && Statut::EN_COURS === $statut) {
            $rapport ??= $this->formulaireRapport($intervention);
        }

        return $this->render('intervention/detail.html.twig', [
            'intervention' => $intervention,
            'affectation' => $affectation,
            'rapport' => $rapport,
        ]);
    }

    private function formulaireAffectation(Intervention $intervention): FormInterface
    {
        return $this->createForm(AffectationType::class, ['intervenant' => $intervention->getIntervenant()], [
            'action' => $this->generateUrl('app_intervention_affecter', ['id' => $intervention->getId()]),
            'categorie' => $intervention->getCategorie(),
        ]);
    }

    private function formulaireRapport(Intervention $intervention): FormInterface
    {
        return $this->createForm(RapportType::class, null, [
            'action' => $this->generateUrl('app_intervention_terminer', ['id' => $intervention->getId()]),
        ]);
    }
}
