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
}
