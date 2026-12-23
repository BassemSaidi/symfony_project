<?php

namespace App\Service;

use App\Entity\Commentaire;
use App\Entity\Intervention;
use App\Entity\Notification;
use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Prépare les notifications affichées dans l'application. Elles sont enregistrées
 * par CycleIntervention, en même temps que l'action qui les provoque.
 */
final class Notificateur
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserRepository $users,
    ) {
    }

    public function nouvelleDemande(Intervention $i): void
    {
        $this->notifier($i, $this->users->findAdministrateursActifs(), 'Nouvelle demande', sprintf('%s a envoyé la demande « %s ».', $i->getDemandeur(), $i->getTitre()));
    }

    public function affectation(Intervention $i): void
    {
        $this->notifier($i, [$i->getIntervenant()], 'Intervention à réaliser', sprintf('« %s » vous est affectée.', $i->getTitre()));
        $this->notifier($i, [$i->getDemandeur()], 'Demande affectée', sprintf('%s s\'occupe de « %s ».', $i->getIntervenant(), $i->getTitre()));
    }

    public function demarrage(Intervention $i): void
    {
        $this->notifier($i, [$i->getDemandeur()], 'Intervention démarrée', sprintf('%s a commencé « %s ».', $i->getIntervenant(), $i->getTitre()));
    }

    public function fin(Intervention $i): void
    {
        $message = sprintf('%s a terminé « %s ».', $i->getIntervenant(), $i->getTitre());
        $this->notifier($i, [$i->getDemandeur()], 'Intervention terminée', $message.' Vous pouvez l\'évaluer.');
        $this->notifier($i, $this->users->findAdministrateursActifs(), 'Intervention à clôturer', $message);
    }

    public function cloture(Intervention $i): void
    {
        $this->notifier($i, [$i->getDemandeur(), $i->getIntervenant()], 'Intervention clôturée', sprintf('« %s » est clôturée.', $i->getTitre()));
    }

    public function annulation(Intervention $i): void
    {
        $this->notifier($i, $this->users->findAdministrateursActifs(), 'Demande annulée', sprintf('%s a annulé « %s ».', $i->getDemandeur(), $i->getTitre()));
    }

    /** Prévient le demandeur et l'intervenant, ou les administrateurs si personne d'autre ne suit la demande. */
    public function commentaire(Commentaire $commentaire): void
    {
        $i = $commentaire->getIntervention();
        $auteur = $commentaire->getAuteur();
        $destinataires = array_filter([$i->getDemandeur(), $i->getIntervenant()], static fn (?User $u): bool => null !== $u && $u !== $auteur);

        $this->notifier($i, $destinataires ?: $this->users->findAdministrateursActifs(), 'Nouveau commentaire', sprintf('%s a commenté « %s ».', $auteur, $i->getTitre()));
    }

    public function evaluation(Intervention $i): void
    {
        $this->notifier($i, [$i->getIntervenant()], 'Intervention évaluée', sprintf('%s a donné %d/5 à « %s ».', $i->getDemandeur(), $i->getEvaluation()->getNote(), $i->getTitre()));
    }

    /** @param iterable<User> $destinataires */
    private function notifier(Intervention $intervention, iterable $destinataires, string $titre, string $message): void
    {
        foreach ($destinataires as $destinataire) {
            $this->em->persist((new Notification())
                ->setDestinataire($destinataire)
                ->setIntervention($intervention)
                ->setTitre($titre)
                ->setMessage($message));
        }
    }
}
