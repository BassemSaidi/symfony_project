<?php

namespace App\Service;

use App\Entity\Intervention;
use App\Entity\User;
use App\Repository\UserRepository;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;

/**
 * Envoie les e-mails (F3), une fois l'action enregistrée. Une panne de messagerie
 * est consignée dans le journal et n'annule jamais l'action.
 */
final class ServiceEmail
{
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly UserRepository $users,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** Prévient les intervenants actifs dont la spécialité est la catégorie de la demande. */
    public function nouvelleDemande(Intervention $intervention): void
    {
        foreach ($this->users->findIntervenants(actifsSeulement: true) as $intervenant) {
            if ($intervenant->getSpecialite()?->getId() === $intervention->getCategorie()->getId()) {
                $this->envoyerMail($intervenant, 'Nouvelle demande', 'nouvelle_demande', $intervention);
            }
        }
    }

    public function affectation(Intervention $intervention): void
    {
        $this->envoyerMail($intervention->getIntervenant(), 'Intervention à réaliser', 'affectation', $intervention);
    }

    public function fin(Intervention $intervention): void
    {
        $this->envoyerMail($intervention->getDemandeur(), 'Intervention terminée', 'fin', $intervention);
    }

    private function envoyerMail(User $destinataire, string $sujet, string $modele, Intervention $intervention): void
    {
        if (!$destinataire->isActive()) {
            return;
        }

        $email = (new TemplatedEmail())
            ->to(new Address($destinataire->getEmail(), (string) $destinataire))
            ->subject(sprintf('%s : %s (%s)', $sujet, $intervention->getTitre(), $intervention->getReference()))
            ->htmlTemplate("emails/$modele.html.twig")
            ->context(['destinataire' => $destinataire, 'intervention' => $intervention]);

        try {
            $this->mailer->send($email);
        } catch (TransportExceptionInterface $e) {
            $this->logger->error('E-mail non envoyé pour l\'intervention {reference} : {erreur}', [
                'reference' => $intervention->getReference(),
                'erreur' => $e->getMessage(),
                'exception' => $e,
            ]);
        }
    }
}
