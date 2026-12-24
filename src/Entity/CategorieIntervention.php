<?php
declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;

#[ORM\Entity]
#[ORM\Table(name: 'categorie_intervention')]
#[ORM\Index(name: 'IDX_CATEGORIE_STATE', columns: ['active', 'archived_at'])]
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

    #[ORM\Column(name: 'created_at', nullable: true)]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column(name: 'updated_at', nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    #[ORM\Column(name: 'archived_at', nullable: true)]
    private ?\DateTimeImmutable $archivedAt = null;

    #[ORM\ManyToMany(targetEntity: Specialite::class, inversedBy: 'categories')]
    #[ORM\JoinTable(name: 'categorie_intervention_specialite',
        joinColumns: [new ORM\JoinColumn(name: 'categorie_id', referencedColumnName: 'id')],
        inverseJoinColumns: [new ORM\JoinColumn(name: 'specialite_id', referencedColumnName: 'id')],
    )]
    private Collection $specialitesRequises;

    public function __construct(
        string $nom
    ) {
        $this->setNom($nom);
        $this->createdAt = new \DateTimeImmutable();
        $this->specialitesRequises = new ArrayCollection();
    }

    public function getId(): ?int { return $this->id; }

    public function getNom(): string { return $this->nom; }

    public function setNom(string $value): self
    {
        if (trim($value) === '') throw new \InvalidArgumentException('Missing nom');
        $this->nom = $value;
        $this->updatedAt = new \DateTimeImmutable();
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
        $this->updatedAt = new \DateTimeImmutable();
        return $this;
    }

    public function isActive(): bool { return $this->active; }

    public function getCreatedAt(): ?\DateTimeImmutable { return $this->createdAt; }
    public function getUpdatedAt(): ?\DateTimeImmutable { return $this->updatedAt; }
    public function getArchivedAt(): ?\DateTimeImmutable { return $this->archivedAt; }
    public function getSpecialitesRequises(): Collection { return $this->specialitesRequises; }

    public function addSpecialiteRequise(Specialite $specialite): self
    {
        if (!$this->specialitesRequises->contains($specialite)) {
            $this->specialitesRequises->add($specialite);
        }
        return $this;
    }

    public function removeSpecialiteRequise(Specialite $specialite): self
    {
        $this->specialitesRequises->removeElement($specialite);
        return $this;
    }

    public function setActive(bool $value): self
    {
        $this->active = $value;
        if ($value) {
            $this->archivedAt = null;
        }
        $this->updatedAt = new \DateTimeImmutable();
        return $this;
    }

    public function archive(): self
    {
        $this->active = false;
        $this->archivedAt = new \DateTimeImmutable();
        $this->updatedAt = new \DateTimeImmutable();
        return $this;
    }
}
