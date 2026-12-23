<?php
namespace App\Command;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(name: 'app:demo', description: 'Créer les comptes de démonstration locaux manquants')]
final class DemoCommand extends Command
{
    public function __construct(
        private EntityManagerInterface $em,
        private UserPasswordHasherInterface $hasher,
        private \App\Service\DemoData $demo,
        private KernelInterface $kernel
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $db = $this->em->getConnection();
        if ($this->kernel->getEnvironment() !== 'dev'
            || !in_array($db->getParams()['host'] ?? '', ['localhost', '127.0.0.1'], true)
            || $db->getDatabase() !== 'intervenio_entities') {
            $io->error('Démonstration réservée à la base locale intervenio_entities en environnement dev.');
            return self::FAILURE;
        }

        $rows = [];
        foreach (['admin'=>'Admin!Demo7824', 'client'=>'Client!Demo5362', 'technicien'=>'Tech!Demo9417'] as $role=>$password) {
            $email = $role.'@intervenio.test';
            if ($this->em->getRepository(User::class)->findOneBy(['email'=>$email])) {
                $rows[] = [$email, 'Compte existant, mot de passe inchangé'];
                continue;
            }
            $user = new User($email, $role);
            $user->setPassword($this->hasher->hashPassword($user, $password));
            $this->em->persist($user);
            $rows[] = [$email, $password];
        }
        $this->em->wrapInTransaction(function () {
            $this->em->flush();
            $this->demo->load();
        });
        $io->table(['Adresse', 'Mot de passe temporaire de démonstration'], $rows);
        return self::SUCCESS;
    }
}
