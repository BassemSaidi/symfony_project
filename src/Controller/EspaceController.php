<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Page d'accueil de chaque rôle. L'accès est limité dans config/packages/security.yaml. */
final class EspaceController extends AbstractController
{
    #[Route('/admin', name: 'app_admin', methods: ['GET'])]
    public function admin(): Response
    {
        return $this->render('espace/index.html.twig', ['espace' => 'Administrateur']);
    }

    #[Route('/demandeur', name: 'app_demandeur', methods: ['GET'])]
    public function demandeur(): Response
    {
        return $this->render('espace/index.html.twig', ['espace' => 'Demandeur']);
    }

    #[Route('/intervenant', name: 'app_intervenant', methods: ['GET'])]
    public function intervenant(): Response
    {
        return $this->render('espace/index.html.twig', ['espace' => 'Intervenant']);
    }
}
