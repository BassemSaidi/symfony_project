<?php
declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class CategorieIntervention
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 120, unique: true)]
    private string $nom;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description = null;

    #[ORM\Column]
    private int $prioriteDefaut = 2;

    #[ORM\Column]
    private bool $active = true;

    public function __construct(
        string $nom
    ) {
        $this->setNom($nom);
    }

    public function getId(): ?int { return $this->id; }

    public function getNom(): string { return $this->nom; }

    public function setNom(string $value): self
    {
        if (trim($value) === '') throw new \InvalidArgumentException('Missing nom');
        $this->nom = $value;
        return $this;
    }

    public function getDescription(): ?string { return $this->description; }

    public function setDescription(?string $value): self
    {
        $this->description = $value;
        return $this;
    }

    public function getPrioriteDefaut(): int { return $this->prioriteDefaut; }

    public function setPrioriteDefaut(int $value): self
    {
        if ($value < 0) throw new \InvalidArgumentException('Invalid prioriteDefaut');
        $this->prioriteDefaut = $value;
        return $this;
    }

    public function isActive(): bool { return $this->active; }

    public function setActive(bool $value): self
    {
        $this->active = $value;
        return $this;
    }
}
