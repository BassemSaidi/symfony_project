<?php

namespace App\Controller;

use App\Repository\CategorieRepository;
use App\Repository\DepartementRepository;
use App\Repository\EquipementRepository;
use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Page d'accueil de chaque rôle. L'accès est limité dans config/packages/security.yaml. */
final class EspaceController extends AbstractController
{
    #[Route('/admin', name: 'app_admin', methods: ['GET'])]
    public function admin(UserRepository $users, DepartementRepository $departements, CategorieRepository $categories, EquipementRepository $equipements): Response
    {
        return $this->render('admin/index.html.twig', ['tuiles' => [
            ['libelle' => 'Utilisateurs', 'nombre' => $users->count(), 'route' => 'app_admin_utilisateur_liste', 'icone' => 'bi-people'],
            ['libelle' => 'Départements', 'nombre' => $departements->count(), 'route' => 'app_admin_departement_liste', 'icone' => 'bi-building'],
            ['libelle' => 'Catégories', 'nombre' => $categories->count(), 'route' => 'app_admin_categorie_liste', 'icone' => 'bi-tags'],
            ['libelle' => 'Équipements', 'nombre' => $equipements->count(), 'route' => 'app_admin_equipement_liste', 'icone' => 'bi-pc-display'],
        ]]);
    }

    #[Route('/demandeur', name: 'app_demandeur', methods: ['GET'])]
    public function demandeur(): Response
    {
        return $this->render('espace/index.html.twig');
    }

    #[Route('/intervenant', name: 'app_intervenant', methods: ['GET'])]
    public function intervenant(): Response
    {
        return $this->render('espace/index.html.twig');
    }
}
