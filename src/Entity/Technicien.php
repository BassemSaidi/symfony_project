<?php
declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;

#[ORM\Entity]
class Technicien
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\OneToOne]
    #[ORM\JoinColumn(nullable: false)]
    private User $user;

    #[ORM\Column(length: 120, unique: true)]
    private string $matricule;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $specialite = null;

    #[ORM\Column]
    private bool $disponible = true;

    #[ORM\ManyToMany(targetEntity: Specialite::class, inversedBy: 'techniciens')]
    #[ORM\JoinTable(name: 'technicien_specialite',
        joinColumns: [new ORM\JoinColumn(name: 'technicien_id', referencedColumnName: 'id')],
        inverseJoinColumns: [new ORM\JoinColumn(name: 'specialite_id', referencedColumnName: 'id')],
    )]
    private Collection $specialites;

    #[ORM\OneToMany(mappedBy: 'technicien', targetEntity: Indisponibilite::class)]
    private Collection $indisponibilites;

    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)]
    private string $tarifHoraire = '0.00';

    public function __construct(
        User $user,
        string $matricule
    ) {
        $this->setUser($user);
        $this->setMatricule($matricule);
        $this->specialites = new ArrayCollection();
        $this->indisponibilites = new ArrayCollection();
    }

    public function getId(): ?int { return $this->id; }

    public function getUser(): User { return $this->user; }

    public function setUser(User $value): self
    {
        if (!in_array('ROLE_TECHNICIEN', $value->getRoles(), true)) throw new \InvalidArgumentException('Wrong profile role');
        $this->user = $value;
        return $this;
    }

    public function getMatricule(): string { return $this->matricule; }

    public function setMatricule(string $value): self
    {
        if (trim($value) === '') throw new \InvalidArgumentException('Missing matricule');
        $this->matricule = $value;
        return $this;
    }

    public function getSpecialite(): ?string { return $this->specialite; }

    public function getSpecialites(): Collection { return $this->specialites; }

    public function addSpecialite(Specialite $specialite): self
    {
        if (!$this->specialites->contains($specialite)) {
            $this->specialites->add($specialite);
        }
        return $this;
    }

    public function removeSpecialite(Specialite $specialite): self
    {
        $this->specialites->removeElement($specialite);
        return $this;
    }

    public function getIndisponibilites(): Collection { return $this->indisponibilites; }

    public function setSpecialite(?string $value): self
    {
        $this->specialite = $value;
        return $this;
    }

    public function isDisponible(): bool { return $this->disponible; }

    public function setDisponible(bool $value): self
    {
        $this->disponible = $value;
        return $this;
    }

    public function getTarifHoraire(): string { return $this->tarifHoraire; }

    public function setTarifHoraire(string $value): self
    {
        if (!preg_match('/^[0-9]{1,8}(?:[.][0-9]{1,2})?$/D', $value)) {
            throw new \InvalidArgumentException('Invalid tarifHoraire');
        }
        $this->tarifHoraire = $value;
        return $this;
    }
}
