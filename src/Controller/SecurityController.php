<?php

namespace App\Controller;

use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

final class SecurityController extends AbstractController
{
    /** Affiche la page d'accueil avec la fenêtre de connexion ouverte. Le POST est traité par le pare-feu. */
    #[Route('/connexion', name: 'app_login', methods: ['GET', 'POST'])]
    public function login(AuthenticationUtils $authenticationUtils): Response
    {
        if ($this->getUser()) {
            return $this->redirectToRoute('app_espace');
        }

        return $this->render('landing/index.html.twig', [
            'page_title' => 'Connexion — Intervenio',
            'login_open' => true,
            'login_error' => $authenticationUtils->getLastAuthenticationError(),
            'last_username' => $authenticationUtils->getLastUsername(),
        ]);
    }

    /** Envoie chaque utilisateur vers l'espace de son rôle. */
    #[Route('/espace', name: 'app_espace', methods: ['GET'])]
    public function espace(): Response
    {
        return $this->redirectToRoute(match (true) {
            $this->isGranted(User::ROLE_ADMIN) => 'app_admin',
            $this->isGranted(User::ROLE_INTERVENANT) => 'app_intervenant',
            $this->isGranted(User::ROLE_DEMANDEUR) => 'app_demandeur',
            default => throw $this->createAccessDeniedException('Aucun rôle attribué à ce compte.'),
        });
    }
}
