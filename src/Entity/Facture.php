<?php
declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Facture
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\OneToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Intervention $intervention;

    #[ORM\Column(length: 120, unique: true)]
    private string $numero;

    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)]
    private string $montantMateriel;

    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)]
    private string $montantMainOeuvre;

    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)]
    private string $montantHT;

    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)]
    private string $montantTTC;

    #[ORM\Column]
    private \DateTimeImmutable $dateEmission;

    #[ORM\Column(length: 255)]
    private string $statutPaiement = 'en_attente';

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $pdf = null;

    public function __construct(
        Intervention $intervention,
        string $numero,
        string $montantMateriel,
        string $montantMainOeuvre,
        string $montantHT,
        string $montantTTC
    ) {
        $this->setIntervention($intervention);
        $this->setNumero($numero);
        $this->setMontantMateriel($montantMateriel);
        $this->setMontantMainOeuvre($montantMainOeuvre);
        $this->setMontantHT($montantHT);
        $this->setMontantTTC($montantTTC);
        $this->dateEmission = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }

    public function getIntervention(): Intervention { return $this->intervention; }

    public function setIntervention(Intervention $value): self
    {
        $this->intervention = $value;
        return $this;
    }

    public function getNumero(): string { return $this->numero; }

    public function setNumero(string $value): self
    {
        if (trim($value) === '') throw new \InvalidArgumentException('Missing numero');
        $this->numero = $value;
        return $this;
    }

    public function getMontantMateriel(): string { return $this->montantMateriel; }

    public function setMontantMateriel(string $value): self
    {
        if (!preg_match('/^[0-9]{1,8}(?:[.][0-9]{1,2})?$/D', $value)) {
            throw new \InvalidArgumentException('Invalid montantMateriel');
        }
        $this->montantMateriel = $value;
        return $this;
    }

    public function getMontantMainOeuvre(): string { return $this->montantMainOeuvre; }

    public function setMontantMainOeuvre(string $value): self
    {
        if (!preg_match('/^[0-9]{1,8}(?:[.][0-9]{1,2})?$/D', $value)) {
            throw new \InvalidArgumentException('Invalid montantMainOeuvre');
        }
        $this->montantMainOeuvre = $value;
        return $this;
    }

    public function getMontantHT(): string { return $this->montantHT; }

    public function setMontantHT(string $value): self
    {
        if (!preg_match('/^[0-9]{1,8}(?:[.][0-9]{1,2})?$/D', $value)) {
            throw new \InvalidArgumentException('Invalid montantHT');
        }
        $this->montantHT = $value;
        return $this;
    }

    public function getMontantTTC(): string { return $this->montantTTC; }

    public function setMontantTTC(string $value): self
    {
        if (!preg_match('/^[0-9]{1,8}(?:[.][0-9]{1,2})?$/D', $value)) {
            throw new \InvalidArgumentException('Invalid montantTTC');
        }
        $this->montantTTC = $value;
        return $this;
    }

    public function getDateEmission(): \DateTimeImmutable { return $this->dateEmission; }

    public function getStatutPaiement(): string { return $this->statutPaiement; }

    public function setStatutPaiement(string $value): self
    {
        if (trim($value) === '') throw new \InvalidArgumentException('Missing statutPaiement');
        $this->statutPaiement = $value;
        return $this;
    }

    public function getPdf(): ?string { return $this->pdf; }

    public function setPdf(?string $value): self
    {
        $this->pdf = $value;
        return $this;
    }
}
