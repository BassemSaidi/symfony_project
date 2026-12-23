<?php

namespace App\Security;

use App\Entity\Intervention;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Dit qui peut agir sur une intervention. Le statut, lui, est contrôlé par CycleIntervention.
 *
 * @extends Voter<string, Intervention>
 */
final class InterventionVoter extends Voter
{
    /** Consulter : l'administrateur, le demandeur et l'intervenant affecté. */
    public const VOIR = 'INTERVENTION_VOIR';
    /** Affecter et clôturer : l'administrateur. */
    public const GERER = 'INTERVENTION_GERER';
    /** Démarrer et terminer : l'intervenant affecté. */
    public const REALISER = 'INTERVENTION_REALISER';
    /** Annuler : le demandeur. */
    public const ANNULER = 'INTERVENTION_ANNULER';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $subject instanceof Intervention
            && \in_array($attribute, [self::VOIR, self::GERER, self::REALISER, self::ANNULER], true);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;
        }

        $admin = User::ROLE_ADMIN === $user->getRole();
        $demandeur = User::ROLE_DEMANDEUR === $user->getRole() && $subject->getDemandeur()?->getId() === $user->getId();
        $intervenant = User::ROLE_INTERVENANT === $user->getRole() && $subject->getIntervenant()?->getId() === $user->getId();

        return match ($attribute) {
            self::VOIR => $admin || $demandeur || $intervenant,
            self::GERER => $admin,
            self::REALISER => $intervenant,
            self::ANNULER => $demandeur,
            default => false,
        };
    }
}
