<?php
namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

final class LandingController extends AbstractController
{
    #[Route('/', name: 'app_home', methods: ['GET'])]
    #[Route('/login', name: 'app_login', methods: ['GET', 'POST'])]
    public function index(Request $request, AuthenticationUtils $auth): Response
    {
        $login = $request->attributes->get('_route') === 'app_login';
        if ($login && $this->getUser()) {
            return $this->redirectToRoute('app_space');
        }
        return $this->render('landing/index.html.twig', [
            'open_login' => $login,
            'login_error' => $auth->getLastAuthenticationError() !== null,
            'last_email' => $auth->getLastUsername(),
        ]);
    }

    #[Route('/logout', name: 'app_logout', methods: ['POST'])]
    public function logout(): never
    {
        throw new \LogicException('Déconnexion gérée par Symfony Security.');
    }

    #[Route('/espace', name: 'app_space', methods: ['GET'])]
    public function space(): Response
    {
        foreach (\App\Entity\User::ROLES as $name => $role) {
            if ($this->isGranted($role)) {
                return $this->redirectToRoute('space_'.$name);
            }
        }
        throw $this->createAccessDeniedException();
    }

    #[Route('/client/dashboard', name: 'space_client', defaults: ['label'=>'Client'], methods: ['GET'])]
    #[Route('/technicien/dashboard', name: 'space_technicien', defaults: ['label'=>'Technicien'], methods: ['GET'])]
    public function dashboard(string $label): Response
    {
        return $this->render('space.html.twig', ['label'=>$label])->setPrivate()->setMaxAge(0)->setCache(['no_store'=>true]);
    }
}
