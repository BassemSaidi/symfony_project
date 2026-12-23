<?php
declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Notification
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private User $user;

    #[ORM\Column(length: 255)]
    private string $titre;

    #[ORM\Column(type: 'text')]
    private string $message;

    #[ORM\Column(length: 255)]
    private string $type;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true)]
    private ?Facture $facture = null;

    #[ORM\Column]
    private bool $lu = false;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(
        User $user,
        string $titre,
        string $message,
        string $type
    ) {
        $this->setUser($user);
        $this->setTitre($titre);
        $this->setMessage($message);
        $this->setType($type);
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }

    public function getUser(): User { return $this->user; }

    public function setUser(User $value): self
    {
        $this->user = $value;
        return $this;
    }

    public function getTitre(): string { return $this->titre; }

    public function setTitre(string $value): self
    {
        if (trim($value) === '') throw new \InvalidArgumentException('Missing titre');
        $this->titre = $value;
        return $this;
    }

    public function getMessage(): string { return $this->message; }

    public function setMessage(string $value): self
    {
        $this->message = $value;
        return $this;
    }

    public function getType(): string { return $this->type; }

    public function setType(string $value): self
    {
        if (trim($value) === '') throw new \InvalidArgumentException('Missing type');
        $this->type = $value;
        return $this;
    }

    public function getFacture(): ?Facture { return $this->facture; }

    public function setFacture(?Facture $value): self
    {
        $this->facture = $value;
        return $this;
    }

    public function isLu(): bool { return $this->lu; }

    public function setLu(bool $value): self
    {
        $this->lu = $value;
        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
}
