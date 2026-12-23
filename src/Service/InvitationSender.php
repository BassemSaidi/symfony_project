<?php
namespace App\Service;

use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\{Address, Email};
use Twig\Environment;

final class InvitationSender
{
    public function __construct(
        private MailerInterface $mailer, private Environment $twig,
        private string $baseUrl, private string $sender, private string $dsn, private string $directory
    ) {}

    public function preview(): bool { return $this->dsn === 'null://null'; }
    public function origin(): string { return rtrim($this->baseUrl, '/'); }

    public function send(string $email, string $role, string $department, string $token): void
    {
        $origin = $this->origin();
        if (!filter_var($origin, FILTER_VALIDATE_URL) ||
            !(str_starts_with($origin,'https://') || preg_match('~^http://(localhost|127[.]0[.]0[.]1)(:[0-9]+)?$~D',$origin))) {
            throw new \RuntimeException('DEFAULT_URI incorrecte.');
        }
        $link = $origin.'/activation/'.$token;
        $label = $role === 'client' ? 'Client' : 'Technicien';
        $html = $this->twig->render('invitation/email.html.twig', compact('link','label','department','email'));
        $message = (new Email())->from(new Address($this->sender, 'Intervenio'))
            ->to($email)->subject('Votre invitation Intervenio · '.$label)
            ->text("Bienvenue sur Intervenio !\nProfil : $label / $department\nCréez votre mot de passe dans l’heure : $link\nNe partagez pas ce lien.")
            ->html($html);
        if ($this->preview()) {
            if (!is_dir($this->directory)) mkdir($this->directory, 0700, true);
            if (file_put_contents($this->directory.'/invitation-'.substr(hash('sha256',$email),0,12).'.html', $html, LOCK_EX) === false) {
                throw new \RuntimeException('Aperçu inaccessible.');
            }
            return;
        }
        if (!str_starts_with($this->dsn,'smtps://') && !str_starts_with($this->dsn,'smtp://')) {
            throw new \RuntimeException('Transport SMTP attendu.');
        }
        $this->mailer->send($message);
    }
}
