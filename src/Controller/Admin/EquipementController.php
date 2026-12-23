<?php

namespace App\Controller\Admin;

use App\Entity\Equipement;
use App\Form\EquipementType;
use App\Repository\EquipementRepository;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[Route('/admin/equipements', name: 'app_admin_equipement_')]
final class EquipementController extends AbstractAdminController
{
    #[Route('', name: 'liste', methods: ['GET'])]
    public function liste(EquipementRepository $repository): Response
    {
        return $this->render('admin/equipement/liste.html.twig', ['equipements' => $repository->findBy([], ['codeInventaire' => 'ASC'])]);
    }

    #[Route('/nouveau', name: 'nouveau', methods: ['GET', 'POST'])]
    public function nouveau(Request $request): Response
    {
        return $this->enregistrer($request, new Equipement(), EquipementType::class, 'Nouvel équipement', 'app_admin_equipement_liste');
    }

    #[Route('/{id}/modifier', name: 'modifier', requirements: ['id' => Requirement::DIGITS], methods: ['GET', 'POST'])]
    public function modifier(Request $request, Equipement $equipement): Response
    {
        return $this->enregistrer($request, $equipement, EquipementType::class, 'Modifier l\'équipement', 'app_admin_equipement_liste');
    }

    #[Route('/{id}/supprimer', name: 'supprimer', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    #[IsCsrfTokenValid('admin_action')]
    public function supprimerEquipement(Equipement $equipement): Response
    {
        return $this->supprimer($equipement, 'app_admin_equipement_liste');
    }
}
