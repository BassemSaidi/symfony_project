<?php
declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_intervention_materiel', columns: ['intervention_id', 'materiel_id'])]
class InterventionMateriel
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Intervention $intervention;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Materiel $materiel;

    #[ORM\Column]
    private int $quantite;

    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)]
    private string $prixUnitaire;

    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)]
    private string $sousTotal;

    public function __construct(
        Intervention $intervention,
        Materiel $materiel,
        int $quantite,
        string $prixUnitaire,
        string $sousTotal
    ) {
        $this->setIntervention($intervention);
        $this->setMateriel($materiel);
        $this->setQuantite($quantite);
        $this->setPrixUnitaire($prixUnitaire);
        $this->setSousTotal($sousTotal);
    }

    public function getId(): ?int { return $this->id; }

    public function getIntervention(): Intervention { return $this->intervention; }

    public function setIntervention(Intervention $value): self
    {
        $this->intervention = $value;
        return $this;
    }

    public function getMateriel(): Materiel { return $this->materiel; }

    public function setMateriel(Materiel $value): self
    {
        $this->materiel = $value;
        return $this;
    }

    public function getQuantite(): int { return $this->quantite; }

    public function setQuantite(int $value): self
    {
        if ($value < 1) throw new \InvalidArgumentException('Invalid quantite');
        $this->quantite = $value;
        return $this;
    }

    public function getPrixUnitaire(): string { return $this->prixUnitaire; }

    public function setPrixUnitaire(string $value): self
    {
        if (!preg_match('/^[0-9]{1,8}(?:[.][0-9]{1,2})?$/D', $value)) {
            throw new \InvalidArgumentException('Invalid prixUnitaire');
        }
        $this->prixUnitaire = $value;
        return $this;
    }

    public function getSousTotal(): string { return $this->sousTotal; }

    public function setSousTotal(string $value): self
    {
        if (!preg_match('/^[0-9]{1,8}(?:[.][0-9]{1,2})?$/D', $value)) {
            throw new \InvalidArgumentException('Invalid sousTotal');
        }
        $this->sousTotal = $value;
        return $this;
    }
}
