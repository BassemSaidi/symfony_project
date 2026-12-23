<?php

namespace App\Controller;

use App\Repository\CategorieRepository;
use App\Repository\DepartementRepository;
use App\Repository\EquipementRepository;
use App\Repository\InterventionRepository;
use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Accueil de l'administrateur et profil. L'accès est limité dans config/packages/security.yaml. */
final class EspaceController extends AbstractController
{
    #[Route('/admin', name: 'app_admin', methods: ['GET'])]
    public function admin(UserRepository $users, DepartementRepository $departements, CategorieRepository $categories, EquipementRepository $equipements, InterventionRepository $interventions): Response
    {
        return $this->render('admin/index.html.twig', ['tuiles' => [
            ['libelle' => 'Interventions', 'nombre' => $interventions->count(), 'route' => 'app_admin_intervention_liste', 'icone' => 'bi-clipboard-check'],
            ['libelle' => 'Utilisateurs', 'nombre' => $users->count(), 'route' => 'app_admin_utilisateur_liste', 'icone' => 'bi-people'],
            ['libelle' => 'Départements', 'nombre' => $departements->count(), 'route' => 'app_admin_departement_liste', 'icone' => 'bi-building'],
            ['libelle' => 'Catégories', 'nombre' => $categories->count(), 'route' => 'app_admin_categorie_liste', 'icone' => 'bi-tags'],
            ['libelle' => 'Équipements', 'nombre' => $equipements->count(), 'route' => 'app_admin_equipement_liste', 'icone' => 'bi-pc-display'],
        ]]);
    }

    #[Route('/espace/profil', name: 'app_profil', methods: ['GET'])]
    public function profil(): Response
    {
        return $this->render('espace/profil.html.twig');
    }
}
