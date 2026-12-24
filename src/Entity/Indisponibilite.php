<?php
declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'indisponibilite')]
#[ORM\Index(name: 'IDX_INDISPO_TECH_DATES', columns: ['technicien_id', 'statut', 'date_debut', 'date_fin'])]
class Indisponibilite
{
    public const MOTIFS = ['conge', 'maladie', 'formation', 'absence', 'reunion', 'autre'];
    public const STATUT_ACTIVE = 'active';
    public const STATUT_ANNULEE = 'annulee';

    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Technicien::class, inversedBy: 'indisponibilites')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Technicien $technicien;

    #[ORM\Column(name: 'date_debut')]
    private \DateTimeImmutable $dateDebut;

    #[ORM\Column(name: 'date_fin')]
    private \DateTimeImmutable $dateFin;

    #[ORM\Column(length: 20)]
    private string $motif;

    #[ORM\Column(length: 500, nullable: true)]
    private ?string $observation = null;

    #[ORM\Column(length: 16)]
    private string $statut = self::STATUT_ACTIVE;

    #[ORM\Column(name: 'created_at')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at', nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'created_by', nullable: false, onDelete: 'RESTRICT')]
    private User $createdBy;

    public function __construct(
        Technicien $technicien,
        User $createdBy,
        \DateTimeImmutable $dateDebut,
        \DateTimeImmutable $dateFin,
        string $motif,
        ?string $observation = null
    ) {
        $this->technicien = $technicien;
        $this->createdBy = $createdBy;
        $this->createdAt = new \DateTimeImmutable();
        $this->setInterval($dateDebut, $dateFin);
        $this->setMotif($motif);
        $this->setObservation($observation);
    }

    public function getId(): ?int { return $this->id; }
    public function getTechnicien(): Technicien { return $this->technicien; }
    public function getDateDebut(): \DateTimeImmutable { return $this->dateDebut; }
    public function getDateFin(): \DateTimeImmutable { return $this->dateFin; }
    public function getMotif(): string { return $this->motif; }
    public function getObservation(): ?string { return $this->observation; }
    public function getStatut(): string { return $this->statut; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getUpdatedAt(): ?\DateTimeImmutable { return $this->updatedAt; }
    public function getCreatedBy(): User { return $this->createdBy; }

    public function setInterval(\DateTimeImmutable $debut, \DateTimeImmutable $fin): self
    {
        if ($fin <= $debut) {
            throw new \InvalidArgumentException('La fin doit être postérieure au début.');
        }
        $this->dateDebut = $debut;
        $this->dateFin = $fin;
        $this->touch();
        return $this;
    }

    public function setMotif(string $motif): self
    {
        if (!in_array($motif, self::MOTIFS, true)) {
            throw new \InvalidArgumentException('Motif d’indisponibilité invalide.');
        }
        $this->motif = $motif;
        $this->touch();
        return $this;
    }

    public function setObservation(?string $observation): self
    {
        $observation = $observation === null ? null : trim($observation);
        if ($observation !== null && (mb_strlen($observation) > 500 || preg_match('/[\p{Cc}]/u', $observation))) {
            throw new \InvalidArgumentException('L’observation ne peut pas dépasser 500 caractères.');
        }
        $this->observation = $observation === '' ? null : $observation;
        $this->touch();
        return $this;
    }

    public function cancel(): self
    {
        $this->statut = self::STATUT_ANNULEE;
        $this->touch();
        return $this;
    }

    private function touch(): void
    {
        if (isset($this->createdAt)) {
            $this->updatedAt = new \DateTimeImmutable();
        }
    }
}
