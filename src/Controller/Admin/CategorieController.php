<?php

namespace App\Controller\Admin;

use App\Entity\Categorie;
use App\Form\CategorieType;
use App\Repository\CategorieRepository;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[Route('/admin/categories', name: 'app_admin_categorie_')]
final class CategorieController extends AbstractAdminController
{
    #[Route('', name: 'liste', methods: ['GET'])]
    public function liste(CategorieRepository $repository): Response
    {
        return $this->render('admin/categorie/liste.html.twig', ['categories' => $repository->findBy([], ['libelle' => 'ASC'])]);
    }

    #[Route('/nouveau', name: 'nouveau', methods: ['GET', 'POST'])]
    public function nouveau(Request $request): Response
    {
        return $this->enregistrer($request, new Categorie(), CategorieType::class, 'Nouvelle catégorie', 'app_admin_categorie_liste');
    }

    #[Route('/{id}/modifier', name: 'modifier', requirements: ['id' => Requirement::DIGITS], methods: ['GET', 'POST'])]
    public function modifier(Request $request, Categorie $categorie): Response
    {
        return $this->enregistrer($request, $categorie, CategorieType::class, 'Modifier la catégorie', 'app_admin_categorie_liste');
    }

    #[Route('/{id}/supprimer', name: 'supprimer', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    #[IsCsrfTokenValid('admin_action')]
    public function supprimerCategorie(Categorie $categorie): Response
    {
        return $this->supprimer($categorie, 'app_admin_categorie_liste');
    }
}
