<?php

namespace App\Enum;

enum Statut: string
{
    case EN_ATTENTE = 'EN_ATTENTE';
    case AFFECTEE = 'AFFECTEE';
    case EN_COURS = 'EN_COURS';
    case TERMINEE = 'TERMINEE';
    case CLOTUREE = 'CLOTUREE';
    case ANNULEE = 'ANNULEE';

    /** Seules ces transitions sont autorisées. */
    public function peutPasserA(self $nouveau): bool
    {
        return \in_array($nouveau, match ($this) {
            self::EN_ATTENTE => [self::AFFECTEE, self::ANNULEE],
            self::AFFECTEE => [self::EN_COURS],
            self::EN_COURS => [self::TERMINEE],
            self::TERMINEE => [self::CLOTUREE],
            self::CLOTUREE, self::ANNULEE => [],
        }, true);
    }

    public function libelle(): string
    {
        return match ($this) {
            self::EN_ATTENTE => 'En attente',
            self::AFFECTEE => 'Affectée',
            self::EN_COURS => 'En cours',
            self::TERMINEE => 'Terminée',
            self::CLOTUREE => 'Clôturée',
            self::ANNULEE => 'Annulée',
        };
    }

    /** Classe Bootstrap de l'étiquette. */
    public function couleur(): string
    {
        return match ($this) {
            self::EN_ATTENTE => 'text-bg-warning',
            self::AFFECTEE => 'text-bg-info',
            self::EN_COURS => 'text-bg-primary',
            self::TERMINEE => 'text-bg-success',
            self::CLOTUREE => 'text-bg-dark',
            self::ANNULEE => 'text-bg-secondary',
        };
    }
}
