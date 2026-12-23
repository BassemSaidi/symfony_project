<?php

namespace App\EventListener;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\When;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Mailer\Event\SentMessageEvent;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * En développement seulement : garde une copie de chaque e-mail dans var/emails,
 * à ouvrir dans un navigateur, même si MAILER_DSN n'envoie rien.
 */
#[When('dev')]
#[AsEventListener]
final class CopieEmailListener
{
    public function __construct(#[Autowire('%kernel.project_dir%/var/emails')] private readonly string $dossier)
    {
    }

    public function __invoke(SentMessageEvent $event): void
    {
        $email = $event->getMessage()->getOriginalMessage();
        if (!$email instanceof Email) {
            return;
        }

        $entete = sprintf(
            '<p>À : %s<br>Sujet : %s</p><hr>',
            htmlspecialchars(implode(', ', array_map(static fn (Address $a): string => $a->toString(), $email->getTo()))),
            htmlspecialchars((string) $email->getSubject()),
        );
        $nom = sprintf('%s-%s.html', date('Y-m-d_His'), bin2hex(random_bytes(3)));
        (new Filesystem())->dumpFile("$this->dossier/$nom", '<meta charset="utf-8">'.$entete.$email->getHtmlBody());
    }
}
