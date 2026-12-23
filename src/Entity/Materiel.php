<?php
declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Materiel
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 120, unique: true)]
    private string $reference;

    #[ORM\Column(length: 255)]
    private string $nom;

    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)]
    private string $prixUnitaire;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description = null;

    #[ORM\Column]
    private int $quantiteStock = 0;

    #[ORM\Column]
    private int $seuilAlerte = 0;

    public function __construct(
        string $reference,
        string $nom,
        string $prixUnitaire
    ) {
        $this->setReference($reference);
        $this->setNom($nom);
        $this->setPrixUnitaire($prixUnitaire);
    }

    public function getId(): ?int { return $this->id; }

    public function getReference(): string { return $this->reference; }

    public function setReference(string $value): self
    {
        if (trim($value) === '') throw new \InvalidArgumentException('Missing reference');
        $this->reference = $value;
        return $this;
    }

    public function getNom(): string { return $this->nom; }

    public function setNom(string $value): self
    {
        if (trim($value) === '') throw new \InvalidArgumentException('Missing nom');
        $this->nom = $value;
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

    public function getDescription(): ?string { return $this->description; }

    public function setDescription(?string $value): self
    {
        $this->description = $value;
        return $this;
    }

    public function getQuantiteStock(): int { return $this->quantiteStock; }

    public function setQuantiteStock(int $value): self
    {
        if ($value < 0) throw new \InvalidArgumentException('Invalid quantiteStock');
        $this->quantiteStock = $value;
        return $this;
    }

    public function getSeuilAlerte(): int { return $this->seuilAlerte; }

    public function setSeuilAlerte(int $value): self
    {
        if ($value < 0) throw new \InvalidArgumentException('Invalid seuilAlerte');
        $this->seuilAlerte = $value;
        return $this;
    }
}
