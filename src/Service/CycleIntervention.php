<?php

namespace App\Service;

use App\Entity\Commentaire;
use App\Entity\Evaluation;
use App\Entity\HistoriqueStatut;
use App\Entity\Intervention;
use App\Entity\User;
use App\Enum\Statut;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Seul endroit où le statut d'une intervention change : chaque changement est contrôlé
 * et ajoute une ligne d'historique. Qui a le droit d'agir est décidé par InterventionVoter.
 */
final class CycleIntervention
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Notificateur $notificateur,
        private readonly ServiceEmail $email,
    ) {
    }

    /** Enregistre une nouvelle demande, dont le demandeur est déjà renseigné. */
    public function creer(Intervention $intervention): void
    {
        $this->em->wrapInTransaction(function () use ($intervention): void {
            $intervention->setStatut(Statut::EN_ATTENTE);
            $this->historiser($intervention, null, $intervention->getDemandeur());

            // La référence reprend l'id, connu seulement après un premier enregistrement.
            $intervention->setReference('TMP-'.bin2hex(random_bytes(10)));
            $this->em->persist($intervention);
            $this->em->flush();
            $intervention->setReference(sprintf('INT-%s-%04d', $intervention->getDateDemande()->format('Y'), $intervention->getId()));
            $this->notificateur->nouvelleDemande($intervention);
        });
        $this->email->nouvelleDemande($intervention);
    }

    /** Affecte la demande, ou change d'intervenant tant que le travail n'a pas commencé. */
    public function affecter(Intervention $intervention, User $intervenant, User $acteur): void
    {
        $change = false;
        $this->verrouiller($intervention, function () use ($intervention, $intervenant, $acteur, &$change): void {
            if (Statut::AFFECTEE !== $intervention->getStatut()) {
                $this->changerStatut($intervention, Statut::AFFECTEE, $acteur);
            }
            if ($intervenant !== $intervention->getIntervenant()) {
                $intervention->setIntervenant($intervenant);
                $this->notificateur->affectation($intervention);
                $change = true;
            }
        });
        if ($change) {
            $this->email->affectation($intervention);
        }
    }

    public function demarrer(Intervention $intervention, User $acteur): void
    {
        $this->verrouiller($intervention, function () use ($intervention, $acteur): void {
            $this->changerStatut($intervention, Statut::EN_COURS, $acteur);
            $intervention->setDateDebut(new \DateTimeImmutable());
            $this->notificateur->demarrage($intervention);
        });
    }

    public function terminer(Intervention $intervention, string $rapport, User $acteur): void
    {
        $this->verrouiller($intervention, function () use ($intervention, $rapport, $acteur): void {
            $this->changerStatut($intervention, Statut::TERMINEE, $acteur);
            $intervention->setDateFin(new \DateTimeImmutable());
            $intervention->setRapport($rapport);
            $this->notificateur->fin($intervention);
        });
        $this->email->fin($intervention);
    }

    public function cloturer(Intervention $intervention, User $acteur): void
    {
        $this->verrouiller($intervention, function () use ($intervention, $acteur): void {
            $this->changerStatut($intervention, Statut::CLOTUREE, $acteur);
            $this->notificateur->cloture($intervention);
        });
    }

    public function annuler(Intervention $intervention, User $acteur): void
    {
        $this->verrouiller($intervention, function () use ($intervention, $acteur): void {
            $this->changerStatut($intervention, Statut::ANNULEE, $acteur);
            $this->notificateur->annulation($intervention);
        });
    }

    /** L'auteur du commentaire est déjà renseigné. */
    public function commenter(Intervention $intervention, Commentaire $commentaire): void
    {
        $this->verrouiller($intervention, function () use ($intervention, $commentaire): void {
            $intervention->addCommentaire($commentaire);
            $this->notificateur->commentaire($commentaire);
        });
    }

    public function evaluer(Intervention $intervention, Evaluation $evaluation): void
    {
        $this->verrouiller($intervention, function () use ($intervention, $evaluation): void {
            if (!$intervention->peutEtreEvaluee()) {
                throw new TransitionInterditeException('Évaluation impossible : l\'intervention n\'est pas terminée, ou elle est déjà évaluée.');
            }
            $intervention->setEvaluation($evaluation);
            $this->notificateur->evaluation($intervention);
        });
    }

    private function changerStatut(Intervention $intervention, Statut $nouveau, User $acteur): void
    {
        $ancien = $intervention->getStatut();
        if (!$ancien->peutPasserA($nouveau)) {
            throw new TransitionInterditeException(sprintf('Action impossible : cette intervention est au statut « %s ».', $ancien->libelle()));
        }

        $intervention->setStatut($nouveau);
        $this->historiser($intervention, $ancien, $acteur);
    }

    private function historiser(Intervention $intervention, ?Statut $ancien, User $acteur): void
    {
        $intervention->addHistorique((new HistoriqueStatut())
            ->setAncienStatut($ancien)
            ->setNouveauStatut($intervention->getStatut())
            ->setUser($acteur));
    }

    /**
     * Relit et verrouille la ligne avant d'agir, pour que deux actions simultanées
     * (une annulation et une affectation, par exemple) ne s'écrasent pas.
     */
    private function verrouiller(Intervention $intervention, callable $action): void
    {
        $this->em->beginTransaction();
        try {
            $this->em->refresh($intervention, LockMode::PESSIMISTIC_WRITE);
            $action();
            $this->em->flush();
            $this->em->commit();
        } catch (\Throwable $e) {
            $this->em->rollback();
            throw $e;
        }
    }
}
