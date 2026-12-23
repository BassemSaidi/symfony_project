<?php

namespace App\Entity;

use App\Enum\Statut;
use App\Repository\HistoriqueStatutRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: HistoriqueStatutRepository::class)]
class HistoriqueStatut
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Vide pour la première ligne, à la création de la demande. */
    #[ORM\Column(length: 20, nullable: true, enumType: Statut::class)]
    private ?Statut $ancienStatut = null;

    #[ORM\Column(length: 20, enumType: Statut::class)]
    private ?Statut $nouveauStatut = null;

    #[ORM\Column]
    private \DateTimeImmutable $dateChangement;

    #[ORM\ManyToOne(inversedBy: 'historiques')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Intervention $intervention = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?User $user = null;

    public function __construct()
    {
        $this->dateChangement = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAncienStatut(): ?Statut
    {
        return $this->ancienStatut;
    }

    public function setAncienStatut(?Statut $ancienStatut): static
    {
        $this->ancienStatut = $ancienStatut;

        return $this;
    }

    public function getNouveauStatut(): ?Statut
    {
        return $this->nouveauStatut;
    }

    public function setNouveauStatut(Statut $nouveauStatut): static
    {
        $this->nouveauStatut = $nouveauStatut;

        return $this;
    }

    public function getDateChangement(): \DateTimeImmutable
    {
        return $this->dateChangement;
    }

    public function setDateChangement(\DateTimeImmutable $dateChangement): static
    {
        $this->dateChangement = $dateChangement;

        return $this;
    }

    public function getIntervention(): ?Intervention
    {
        return $this->intervention;
    }

    public function setIntervention(Intervention $intervention): static
    {
        $this->intervention = $intervention;

        return $this;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(User $user): static
    {
        $this->user = $user;

        return $this;
    }
}
