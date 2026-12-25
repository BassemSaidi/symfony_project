<?php
declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Index(name:'intervention_id',columns:['intervention_id'])]
#[ORM\Index(name:'actor_id',columns:['actor_id'])]
#[ORM\Index(name:'previous_id',columns:['previous_id'])]
#[ORM\Index(name:'technician_id',columns:['technician_id'])]
class InterventionEvent
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id=null;

    public function __construct(
        #[ORM\ManyToOne, ORM\JoinColumn(nullable:false)] private Intervention $intervention,
        #[ORM\ManyToOne, ORM\JoinColumn(nullable:false)] private User $actor,
        #[ORM\ManyToOne] private ?Technicien $previous,
        #[ORM\ManyToOne] private ?Technicien $technician,
        #[ORM\Column(length:32)] private string $action,
        #[ORM\Column(length:32)] private string $oldStatus,
        #[ORM\Column(length:32)] private string $newStatus,
        #[ORM\Column] private \DateTimeImmutable $createdAt,
        #[ORM\Column(type:'text')] private string $details,
    ) {}
}
