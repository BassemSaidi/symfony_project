<?php

namespace App\Dto;

use App\Entity\Categorie;
use App\Entity\User;
use App\Enum\Priorite;
use App\Enum\Statut;

/** Critères de la liste de l'administrateur ; un critère vide n'est pas appliqué. */
final class FiltreIntervention
{
    public ?Statut $statut = null;
    public ?Priorite $priorite = null;
    public ?Categorie $categorie = null;
    public ?User $intervenant = null;
    /** Date de demande, bornes comprises. */
    public ?\DateTimeImmutable $du = null;
    public ?\DateTimeImmutable $au = null;
}
