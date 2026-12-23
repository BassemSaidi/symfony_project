<?php
namespace App\Command;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\{InputArgument, InputInterface};
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(name: 'app:create-admin', description: 'Créer un administrateur')]
final class CreateUserCommand extends Command
{
    public function __construct(private EntityManagerInterface $em, private UserPasswordHasherInterface $hasher, private \App\Service\Profiles $profiles)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('email', InputArgument::REQUIRED);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $email = strtolower(trim($input->getArgument('email')));
        $role = 'admin';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email)>180) {
            $io->error('Vérifiez l’adresse.');
            return self::INVALID;
        }
        if ($this->em->getRepository(User::class)->findOneBy(['email'=>$email])) {
            $io->error('Adresse déjà utilisée.');
            return self::FAILURE;
        }
        $password = (string) $io->askHidden('Mot de passe (12 caractères minimum, 72 octets maximum)');
        if (mb_strlen($password)<12 || strlen($password)>72 || $password !== $io->askHidden('Confirmez le mot de passe')) {
            $io->error('Longueur incorrecte ou confirmation différente.');
            return self::INVALID;
        }
        $user = new User($email, $role);
        $user->setPassword($this->hasher->hashPassword($user, $password));
        $this->em->persist($user);
        $this->em->wrapInTransaction(function () use ($user) {
            $this->em->flush();
            $this->profiles->ensure($user);
        });
        $io->success('Compte créé.');
        return self::SUCCESS;
    }
}
