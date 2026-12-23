<?php
namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\{EquatableInterface, PasswordAuthenticatedUserInterface, UserInterface};

#[ORM\Entity]
#[ORM\Table(name: 'app_user')]
class User implements UserInterface, PasswordAuthenticatedUserInterface, EquatableInterface
{
    public const ROLES = ['client'=>'ROLE_CLIENT', 'technicien'=>'ROLE_TECHNICIEN', 'admin'=>'ROLE_ADMIN'];

    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;
    #[ORM\Column(length: 180, unique: true)]
    private string $email;
    #[ORM\Column]
    private string $password;
    #[ORM\Column]
    private array $roles;
    #[ORM\Column]
    private bool $actif = true;
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $archivedAt = null;
    #[ORM\Column(options: ['default'=>0])]
    private int $sessionVersion = 0;

    public function getArchivedAt(): ?\DateTimeImmutable { return $this->archivedAt; }
    public function getSessionVersion(): int { return $this->sessionVersion; }
    #[ORM\Column]
    private \DateTimeImmutable $createdAt;
    #[ORM\Column(nullable: true)]
    private ?string $nom = null;
    #[ORM\Column(nullable: true)]
    private ?string $prenom = null;
    #[ORM\Column(length: 80, nullable: true)]
    private ?string $departement = null;

    public function getDepartement(): ?string { return $this->departement; }
    public function getNom(): ?string { return $this->nom; }
    public function getPrenom(): ?string { return $this->prenom; }
    public function completeProfile(string $prenom, string $nom, string $department): void
    {
        $this->prenom = $prenom;
        $this->nom = $nom;
        $this->departement = $department;
    }
    #[ORM\Column(length: 32, nullable: true)]
    private ?string $telephone = null;

    public function __construct(string $email, string $role)
    {
        $this->email = strtolower(trim($email));
        $this->roles = [self::ROLES[$role]];
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getUserIdentifier(): string { return $this->email; }
    public function getRoles(): array { return [...$this->roles, 'ROLE_USER']; }
    public function getPassword(): string { return $this->password; }
    public function setPassword(string $password): void { $this->password = $password; }
    public function isActif(): bool { return $this->actif && $this->archivedAt === null; }
    #[\Deprecated]
    public function eraseCredentials(): void {}

    public function __serialize(): array
    {
        $data = (array) $this;
        $data["\0".self::class."\0password"] = hash('sha256', $this->password);
        return $data;
    }

    public function isEqualTo(UserInterface $user): bool
    {
        return $user instanceof self && $user->isActif()
            && $this->sessionVersion === $user->getSessionVersion()
            && $this->email === $user->getUserIdentifier()
            && $this->getRoles() === $user->getRoles()
            && hash_equals($this->password, hash('sha256', $user->getPassword()));
    }
}
