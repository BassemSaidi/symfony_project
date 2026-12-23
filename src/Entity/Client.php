<?php
declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Client
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\OneToOne]
    #[ORM\JoinColumn(nullable: false)]
    private User $user;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $adresse = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $ville = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $codePostal = null;

    #[ORM\Column(length: 255)]
    private string $typeClient = 'particulier';

    public function __construct(
        User $user
    ) {
        $this->setUser($user);
    }

    public function getId(): ?int { return $this->id; }

    public function getUser(): User { return $this->user; }

    public function setUser(User $value): self
    {
        if (!in_array('ROLE_CLIENT', $value->getRoles(), true)) throw new \InvalidArgumentException('Wrong profile role');
        $this->user = $value;
        return $this;
    }

    public function getAdresse(): ?string { return $this->adresse; }

    public function setAdresse(?string $value): self
    {
        $this->adresse = $value;
        return $this;
    }

    public function getVille(): ?string { return $this->ville; }

    public function setVille(?string $value): self
    {
        $this->ville = $value;
        return $this;
    }

    public function getCodePostal(): ?string { return $this->codePostal; }

    public function setCodePostal(?string $value): self
    {
        $this->codePostal = $value;
        return $this;
    }

    public function getTypeClient(): string { return $this->typeClient; }

    public function setTypeClient(string $value): self
    {
        if (trim($value) === '') throw new \InvalidArgumentException('Missing typeClient');
        $this->typeClient = $value;
        return $this;
    }
}
