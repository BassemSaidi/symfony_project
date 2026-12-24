<?php
declare(strict_types=1);

namespace App\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'specialite')]
#[ORM\Index(name: 'IDX_SPECIALITE_STATE', columns: ['active', 'archived_at'])]
class Specialite
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255, unique: true)]
    private string $nom;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description = null;

    #[ORM\Column(options: ['default' => true])]
    private bool $active = true;

    #[ORM\Column(name: 'created_at')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at', nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    #[ORM\Column(name: 'archived_at', nullable: true)]
    private ?\DateTimeImmutable $archivedAt = null;

    #[ORM\ManyToMany(targetEntity: Technicien::class, mappedBy: 'specialites')]
    private Collection $techniciens;

    #[ORM\ManyToMany(targetEntity: CategorieIntervention::class, mappedBy: 'specialitesRequises')]
    private Collection $categories;

    public function __construct(string $nom)
    {
        $this->setNom($nom);
        $this->createdAt = new \DateTimeImmutable();
        $this->techniciens = new ArrayCollection();
        $this->categories = new ArrayCollection();
    }

    public function getId(): ?int { return $this->id; }
    public function getNom(): string { return $this->nom; }
    public function getDescription(): ?string { return $this->description; }
    public function isActive(): bool { return $this->active; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getUpdatedAt(): ?\DateTimeImmutable { return $this->updatedAt; }
    public function getArchivedAt(): ?\DateTimeImmutable { return $this->archivedAt; }
    public function getTechniciens(): Collection { return $this->techniciens; }
    public function getCategories(): Collection { return $this->categories; }

    public function setNom(string $nom): self
    {
        $nom = preg_replace('/\s+/u', ' ', trim($nom)) ?? '';
        if ($nom === '' || mb_strlen($nom) > 255) {
            throw new \InvalidArgumentException('Le nom de la spécialité est obligatoire (255 caractères maximum).');
        }
        $this->nom = $nom;
        $this->updatedAt = new \DateTimeImmutable();
        return $this;
    }

    public function setDescription(?string $description): self
    {
        $description = $description === null ? null : trim($description);
        if ($description !== null && mb_strlen($description) > 5000) {
            throw new \InvalidArgumentException('La description est trop longue.');
        }
        $this->description = $description === '' ? null : $description;
        $this->updatedAt = new \DateTimeImmutable();
        return $this;
    }

    public function setActive(bool $active): self
    {
        if ($this->archivedAt !== null && $active) {
            throw new \DomainException('Une spécialité archivée doit être restaurée avant activation.');
        }
        $this->active = $active;
        $this->updatedAt = new \DateTimeImmutable();
        return $this;
    }

    public function archive(): self
    {
        $this->archivedAt = new \DateTimeImmutable();
        $this->active = false;
        $this->updatedAt = new \DateTimeImmutable();
        return $this;
    }

    public function restore(): self
    {
        $this->archivedAt = null;
        $this->active = false;
        $this->updatedAt = new \DateTimeImmutable();
        return $this;
    }
}
