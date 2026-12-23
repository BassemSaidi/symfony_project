<?php

namespace App\Entity;

use App\Repository\UserRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\EquatableInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: '`user`')]
#[ORM\UniqueConstraint(name: 'UNIQ_USER_EMAIL', fields: ['email'])]
#[UniqueEntity(fields: ['email'], message: 'Un compte existe déjà avec cette adresse e-mail.')]
class User implements UserInterface, PasswordAuthenticatedUserInterface, EquatableInterface, \Stringable
{
    public const ROLE_ADMIN = 'ROLE_ADMIN';
    public const ROLE_DEMANDEUR = 'ROLE_DEMANDEUR';
    public const ROLE_INTERVENANT = 'ROLE_INTERVENANT';

    public const ROLES = [
        self::ROLE_ADMIN => 'Administrateur',
        self::ROLE_DEMANDEUR => 'Demandeur',
        self::ROLE_INTERVENANT => 'Intervenant',
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    private ?string $nom = null;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    private ?string $prenom = null;

    #[ORM\Column(length: 180)]
    #[Assert\NotBlank]
    #[Assert\Email]
    #[Assert\Length(max: 180)]
    private ?string $email = null;

    /** Mot de passe haché, jamais en clair. */
    #[ORM\Column]
    private ?string $password = null;

    /** @var list<string> */
    #[ORM\Column]
    private array $roles = [];

    #[ORM\Column(length: 30, nullable: true)]
    #[Assert\Length(max: 30)]
    private ?string $telephone = null;

    #[ORM\Column]
    private bool $isActive = true;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\ManyToOne(inversedBy: 'users')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private ?Departement $departement = null;

    /** Facultative : seul un intervenant a une spécialité. */
    #[ORM\ManyToOne(inversedBy: 'users')]
    #[ORM\JoinColumn(nullable: true)]
    private ?Categorie $specialite = null;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNom(): ?string
    {
        return $this->nom;
    }

    public function setNom(string $nom): static
    {
        $this->nom = $nom;

        return $this;
    }

    public function getPrenom(): ?string
    {
        return $this->prenom;
    }

    public function setPrenom(string $prenom): static
    {
        $this->prenom = $prenom;

        return $this;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(string $email): static
    {
        $this->email = $email;

        return $this;
    }

    public function getUserIdentifier(): string
    {
        return (string) $this->email;
    }

    public function getPassword(): ?string
    {
        return $this->password;
    }

    public function setPassword(string $password): static
    {
        $this->password = $password;

        return $this;
    }

    /** @return list<string> */
    public function getRoles(): array
    {
        return array_values(array_unique([...$this->roles, 'ROLE_USER']));
    }

    /** @param list<string> $roles */
    public function setRoles(array $roles): static
    {
        $this->roles = $roles;

        return $this;
    }

    /** Rôle principal du compte, parmi les clés de ROLES. */
    public function getRole(): ?string
    {
        return array_values(array_intersect(array_keys(self::ROLES), $this->roles))[0] ?? null;
    }

    public function getRoleLibelle(): string
    {
        return self::ROLES[$this->getRole()] ?? 'Aucun rôle';
    }

    public function getTelephone(): ?string
    {
        return $this->telephone;
    }

    public function setTelephone(?string $telephone): static
    {
        $this->telephone = $telephone;

        return $this;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function setIsActive(bool $isActive): static
    {
        $this->isActive = $isActive;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getDepartement(): ?Departement
    {
        return $this->departement;
    }

    public function setDepartement(?Departement $departement): static
    {
        $this->departement = $departement;

        return $this;
    }

    public function getSpecialite(): ?Categorie
    {
        return $this->specialite;
    }

    public function setSpecialite(?Categorie $specialite): static
    {
        $this->specialite = $specialite;

        return $this;
    }

    #[\Deprecated]
    public function eraseCredentials(): void
    {
        // Exigée par Symfony 7 ; aucun mot de passe en clair n'est conservé.
    }

    /**
     * Appelée à chaque requête : la session est fermée si le compte a été désactivé,
     * ou si l'e-mail, le mot de passe ou les rôles ont changé depuis la connexion.
     */
    public function isEqualTo(UserInterface $user): bool
    {
        return $user instanceof self
            && $this->email === $user->email
            && $this->isActive === $user->isActive
            && $this->getRoles() === $user->getRoles()
            && self::empreinte($this->password) === self::empreinte($user->password);
    }

    /** Ne garde en session que le nécessaire, et jamais le mot de passe haché complet. */
    public function __serialize(): array
    {
        return [
            'id' => $this->id,
            'email' => $this->email,
            'roles' => $this->roles,
            'isActive' => $this->isActive,
            'password' => self::empreinte($this->password),
        ];
    }

    public function __unserialize(array $data): void
    {
        $this->id = $data['id'];
        $this->email = $data['email'];
        $this->roles = $data['roles'];
        $this->isActive = $data['isActive'];
        $this->password = $data['password'];
    }

    public function __toString(): string
    {
        return trim($this->prenom.' '.$this->nom);
    }

    private static function empreinte(?string $password): string
    {
        $password = (string) $password;

        // 8 caractères : la valeur vient déjà de la session.
        return 8 === \strlen($password) ? $password : hash('crc32c', $password);
    }
}
