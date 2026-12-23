<?php

namespace App\Controller\Admin;

use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/** Enregistrement et suppression communs aux données de référence. */
abstract class AbstractAdminController extends AbstractController
{
    public function __construct(protected readonly EntityManagerInterface $em)
    {
    }

    /** @param class-string $type */
    protected function enregistrer(Request $request, object $entite, string $type, string $titre, string $liste): Response
    {
        $form = $this->createForm($type, $entite);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->em->persist($entite);
            $this->em->flush();
            $this->addFlash('success', sprintf('« %s » a été enregistré.', $entite));

            return $this->redirectToRoute($liste);
        }

        return $this->render('admin/formulaire.html.twig', ['form' => $form, 'titre' => $titre, 'liste' => $liste]);
    }

    protected function supprimer(object $entite, string $liste): Response
    {
        $nom = (string) $entite;

        try {
            $this->em->remove($entite);
            $this->em->flush();
            $this->addFlash('success', sprintf('« %s » a été supprimé.', $nom));
        } catch (ForeignKeyConstraintViolationException) {
            $this->addFlash('danger', sprintf('« %s » est encore utilisé et ne peut pas être supprimé.', $nom));
        }

        return $this->redirectToRoute($liste, status: Response::HTTP_SEE_OTHER);
    }
}
