<?php

namespace App\Controller\Admin;

use App\Dto\FiltreIntervention;
use App\Form\FiltreInterventionType;
use App\Repository\InterventionRepository;
use App\Service\ServiceExportExcel;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/admin/interventions', name: 'app_admin_intervention_')]
final class InterventionController extends AbstractController
{
    #[Route('', name: 'liste', methods: ['GET'])]
    public function liste(Request $request, InterventionRepository $repository): Response
    {
        $filtre = new FiltreIntervention();
        $form = $this->createForm(FiltreInterventionType::class, $filtre)->handleRequest($request);

        $page = max(1, $request->query->getInt('page', 1));
        $interventions = $repository->paginer($filtre, $page);
        $pages = max(1, (int) ceil(\count($interventions) / InterventionRepository::PAR_PAGE));
        $criteres = array_filter($request->query->all(), static fn ($v) => \is_string($v) && '' !== $v);
        unset($criteres['page']);
        if ($page > $pages) {
            return $this->redirectToRoute('app_admin_intervention_liste', ['page' => $pages] + $criteres);
        }

        return $this->render('admin/intervention/liste.html.twig', [
            'form' => $form,
            'interventions' => $interventions,
            'total' => \count($interventions),
            'page' => $page,
            'pages' => $pages,
            'criteres' => $criteres,
        ]);
    }

    /** Exporte toutes les interventions qui correspondent aux filtres, sans pagination. */
    #[Route('/export', name: 'export', methods: ['GET'])]
    public function export(Request $request, InterventionRepository $repository, ServiceExportExcel $export): Response
    {
        $filtre = new FiltreIntervention();
        $form = $this->createForm(FiltreInterventionType::class, $filtre)->handleRequest($request);
        if ($form->isSubmitted() && !$form->isValid()) {
            $this->addFlash('danger', 'Un filtre est incorrect : le fichier n\'a pas été généré.');

            return $this->redirectToRoute('app_admin_intervention_liste');
        }

        $reponse = $this->file(
            $export->genererExcel($repository->findFiltrees($filtre)),
            sprintf('interventions-%s.xlsx', date('Y-m-d')),
            ResponseHeaderBag::DISPOSITION_ATTACHMENT,
        )->deleteFileAfterSend();
        $reponse->headers->set('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        return $reponse;
    }
}
