<?php
declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'intervention')]
#[ORM\Index(name: 'IDX_INTERVENTION_TECH_PLANNING', columns: ['technicien_id', 'statut', 'date_planifiee', 'date_fin_planifiee'])]
class Intervention
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Client $client;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private CategorieIntervention $categorie;

    #[ORM\Column(length: 255)]
    private string $titre;

    #[ORM\Column(type: 'text')]
    private string $description;

    #[ORM\Column(length: 255)]
    private string $adresseIntervention;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true)]
    private ?Technicien $technicien = null;

    #[ORM\Column(length: 255)]
    private string $statut = 'en_attente';

    #[ORM\Column]
    private int $priorite = 2;

    #[ORM\Column]
    private \DateTimeImmutable $dateDemande;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $datePlanifiee = null;

    #[ORM\Column(name: 'date_fin_planifiee', nullable: true)]
    private ?\DateTimeImmutable $dateFinPlanifiee = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $dateDebut = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $dateFin = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $compteRendu = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $photoAvant = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $photoApres = null;

    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)]
    private string $coutMainOeuvre = '0.00';

    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)]
    private string $coutTotal = '0.00';

    public function __construct(
        Client $client,
        CategorieIntervention $categorie,
        string $titre,
        string $description,
        string $adresseIntervention
    ) {
        $this->setClient($client);
        $this->setCategorie($categorie);
        $this->setTitre($titre);
        $this->setDescription($description);
        $this->setAdresseIntervention($adresseIntervention);
        $this->dateDemande = new \DateTimeImmutable();
        $this->priorite = $categorie->getPrioriteDefaut();
    }

    public function getId(): ?int { return $this->id; }

    public function getClient(): Client { return $this->client; }

    public function setClient(Client $value): self
    {
        $this->client = $value;
        return $this;
    }

    public function getCategorie(): CategorieIntervention { return $this->categorie; }

    public function setCategorie(CategorieIntervention $value): self
    {
        $this->categorie = $value;
        return $this;
    }

    public function getTitre(): string { return $this->titre; }

    public function setTitre(string $value): self
    {
        if (trim($value) === '') throw new \InvalidArgumentException('Missing titre');
        $this->titre = $value;
        return $this;
    }

    public function getDescription(): string { return $this->description; }

    public function setDescription(string $value): self
    {
        $this->description = $value;
        return $this;
    }

    public function getAdresseIntervention(): string { return $this->adresseIntervention; }

    public function setAdresseIntervention(string $value): self
    {
        if (trim($value) === '') throw new \InvalidArgumentException('Missing adresseIntervention');
        $this->adresseIntervention = $value;
        return $this;
    }

    public function getTechnicien(): ?Technicien { return $this->technicien; }

    public function setTechnicien(?Technicien $value): self
    {
        if ($value && $value !== $this->technicien && !$value->getUser()->isActif()) {
            throw new \DomainException('Ce technicien est désactivé ou archivé.');
        }
        $this->technicien = $value;
        return $this;
    }

    public function getStatut(): string { return $this->statut; }

    public function setStatut(string $value): self
    {
        if (trim($value) === '') throw new \InvalidArgumentException('Missing statut');
        $this->statut = $value;
        return $this;
    }

    public function getPriorite(): int { return $this->priorite; }

    public function setPriorite(int $value): self
    {
        if ($value < 0) throw new \InvalidArgumentException('Invalid priorite');
        $this->priorite = $value;
        return $this;
    }

    public function setDateDemande(\DateTimeImmutable $date): self { $this->dateDemande = $date; return $this; }

    public function getDateDemande(): \DateTimeImmutable { return $this->dateDemande; }

    public function getDatePlanifiee(): ?\DateTimeImmutable { return $this->datePlanifiee; }

    public function setDatePlanifiee(?\DateTimeImmutable $value): self
    {
        $this->datePlanifiee = $value;
        return $this;
    }

    public function getDateFinPlanifiee(): ?\DateTimeImmutable { return $this->dateFinPlanifiee; }

    public function setDateFinPlanifiee(?\DateTimeImmutable $value): self
    {
        if ($value !== null && $this->datePlanifiee !== null && $value <= $this->datePlanifiee) {
            throw new \InvalidArgumentException('La fin planifiée doit suivre le début planifié.');
        }
        $this->dateFinPlanifiee = $value;
        return $this;
    }

    public function getDateDebut(): ?\DateTimeImmutable { return $this->dateDebut; }

    public function setDateDebut(?\DateTimeImmutable $value): self
    {
        $this->dateDebut = $value;
        return $this;
    }

    public function getDateFin(): ?\DateTimeImmutable { return $this->dateFin; }

    public function setDateFin(?\DateTimeImmutable $value): self
    {
        $this->dateFin = $value;
        return $this;
    }

    public function getCompteRendu(): ?string { return $this->compteRendu; }

    public function setCompteRendu(?string $value): self
    {
        $this->compteRendu = $value;
        return $this;
    }

    public function getPhotoAvant(): ?string { return $this->photoAvant; }

    public function setPhotoAvant(?string $value): self
    {
        $this->photoAvant = $value;
        return $this;
    }

    public function getPhotoApres(): ?string { return $this->photoApres; }

    public function setPhotoApres(?string $value): self
    {
        $this->photoApres = $value;
        return $this;
    }

    public function getCoutMainOeuvre(): string { return $this->coutMainOeuvre; }

    public function setCoutMainOeuvre(string $value): self
    {
        if (!preg_match('/^[0-9]{1,8}(?:[.][0-9]{1,2})?$/D', $value)) {
            throw new \InvalidArgumentException('Invalid coutMainOeuvre');
        }
        $this->coutMainOeuvre = $value;
        return $this;
    }

    public function getCoutTotal(): string { return $this->coutTotal; }

    public function setCoutTotal(string $value): self
    {
        if (!preg_match('/^[0-9]{1,8}(?:[.][0-9]{1,2})?$/D', $value)) {
            throw new \InvalidArgumentException('Invalid coutTotal');
        }
        $this->coutTotal = $value;
        return $this;
    }
}
