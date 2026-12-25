<?php
declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Immutable contact snapshot and private image manifest for a client submission. */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_demande_submission', columns: ['submission_key'])]
final class ClientDemande
{
    public function __construct(
        #[ORM\Id, ORM\OneToOne, ORM\JoinColumn(nullable: false)]
        private Intervention $intervention,
        #[ORM\Column(length:64)]
        private string $submissionKey,
        #[ORM\Column(type:'text')]
        private string $details,
    ) {}
}
