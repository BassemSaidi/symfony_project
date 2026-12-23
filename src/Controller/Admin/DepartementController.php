<?php

namespace App\Controller\Admin;

use App\Entity\Departement;
use App\Form\DepartementType;
use App\Repository\DepartementRepository;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[Route('/admin/departements', name: 'app_admin_departement_')]
final class DepartementController extends AbstractAdminController
{
    #[Route('', name: 'liste', methods: ['GET'])]
    public function liste(DepartementRepository $repository): Response
    {
        return $this->render('admin/departement/liste.html.twig', ['departements' => $repository->findBy([], ['nom' => 'ASC'])]);
    }

    #[Route('/nouveau', name: 'nouveau', methods: ['GET', 'POST'])]
    public function nouveau(Request $request): Response
    {
        return $this->enregistrer($request, new Departement(), DepartementType::class, 'Nouveau département', 'app_admin_departement_liste');
    }

    #[Route('/{id}/modifier', name: 'modifier', requirements: ['id' => Requirement::DIGITS], methods: ['GET', 'POST'])]
    public function modifier(Request $request, Departement $departement): Response
    {
        return $this->enregistrer($request, $departement, DepartementType::class, 'Modifier le département', 'app_admin_departement_liste');
    }

    #[Route('/{id}/supprimer', name: 'supprimer', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    #[IsCsrfTokenValid('admin_action')]
    public function supprimerDepartement(Departement $departement): Response
    {
        return $this->supprimer($departement, 'app_admin_departement_liste');
    }
}
