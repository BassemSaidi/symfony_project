<?php

namespace App\Enum;

enum Priorite: string
{
    case BASSE = 'BASSE';
    case NORMALE = 'NORMALE';
    case HAUTE = 'HAUTE';
    case URGENTE = 'URGENTE';

    public function libelle(): string
    {
        return ucfirst(strtolower($this->value));
    }
}
