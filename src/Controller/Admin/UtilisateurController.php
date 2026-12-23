<?php

namespace App\Controller\Admin;

use App\Entity\User;
use App\Form\UtilisateurType;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

/** Un compte n'est jamais supprimé, seulement désactivé, pour garder l'historique des interventions. */
#[Route('/admin/utilisateurs', name: 'app_admin_utilisateur_')]
final class UtilisateurController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $hasher,
    ) {
    }

    #[Route('', name: 'liste', methods: ['GET'])]
    public function liste(UserRepository $repository): Response
    {
        return $this->render('admin/utilisateur/liste.html.twig', [
            'utilisateurs' => $repository->findBy([], ['nom' => 'ASC', 'prenom' => 'ASC']),
        ]);
    }

    #[Route('/nouveau', name: 'nouveau', methods: ['GET', 'POST'])]
    public function nouveau(Request $request): Response
    {
        return $this->enregistrer($request, new User(), 'Nouveau compte');
    }

    #[Route('/{id}/modifier', name: 'modifier', requirements: ['id' => Requirement::DIGITS], methods: ['GET', 'POST'])]
    public function modifier(Request $request, User $utilisateur): Response
    {
        return $this->enregistrer($request, $utilisateur, 'Modifier le compte');
    }

    #[Route('/{id}/activation', name: 'activation', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    #[IsCsrfTokenValid('admin_action')]
    public function activation(User $utilisateur): Response
    {
        if ($utilisateur === $this->getUser()) {
            $this->addFlash('danger', 'Vous ne pouvez pas désactiver votre propre compte.');
        } else {
            $utilisateur->setIsActive(!$utilisateur->isActive());
            $this->em->flush();
            $this->addFlash('success', sprintf('Le compte de %s est maintenant %s.', $utilisateur, $utilisateur->isActive() ? 'actif' : 'désactivé'));
        }

        return $this->redirectToRoute('app_admin_utilisateur_liste', status: Response::HTTP_SEE_OTHER);
    }

    private function enregistrer(Request $request, User $utilisateur, string $titre): Response
    {
        $nouveau = null === $utilisateur->getId();
        $form = $this->createForm(UtilisateurType::class, $utilisateur, [
            'nouveau' => $nouveau,
            'role' => $utilisateur->getRole(),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            $role = $form->get('role')->getData();
            if ($utilisateur === $this->getUser() && User::ROLE_ADMIN !== $role) {
                $form->get('role')->addError(new FormError('Vous ne pouvez pas retirer votre propre rôle d\'administrateur.'));
            }

            if ($form->isValid()) {
                $utilisateur->setRoles([$role]);
                if (User::ROLE_INTERVENANT !== $role) {
                    $utilisateur->setSpecialite(null);
                }
                if ($motDePasse = $form->get('motDePasse')->getData()) {
                    $utilisateur->setPassword($this->hasher->hashPassword($utilisateur, $motDePasse));
                }
                $this->em->persist($utilisateur);
                $this->em->flush();
                $this->addFlash('success', sprintf('Le compte de %s a été enregistré.', $utilisateur));

                return $this->redirectToRoute('app_admin_utilisateur_liste');
            }

            // La saisie refusée ne doit pas rester dans l'objet : s'il s'agit du compte
            // connecté, elle irait dans la session et provoquerait une déconnexion.
            if (!$nouveau) {
                $this->em->refresh($utilisateur);
            }
        }

        return $this->render('admin/formulaire.html.twig', [
            'form' => $form,
            'titre' => $titre,
            'liste' => 'app_admin_utilisateur_liste',
        ]);
    }
}
