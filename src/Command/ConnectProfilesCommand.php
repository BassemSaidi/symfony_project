<?php
namespace App\Command;

use App\Entity\User;
use App\Service\Profiles;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\{InputInterface,InputOption};
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(name:'app:profiles', description:'Connecter les profils aux comptes existants')]
final class ConnectProfilesCommand extends Command
{
    public function __construct(private EntityManagerInterface $em, private Profiles $profiles,
        private UserPasswordHasherInterface $hasher) { parent::__construct(); }

    protected function configure(): void
    {
        $this->addOption('hash-legacy', null, InputOption::VALUE_NONE, 'Convertir les anciens mots de passe en clair après sauvegarde');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $converted = 0;
        $this->em->wrapInTransaction(function () use ($input, &$converted) {
            foreach ($this->em->getRepository(User::class)->findAll() as $user) {
                $this->profiles->ensure($user);
                $old = $user->getPassword();
                if (password_get_info($old)['algoName'] !== 'unknown') continue;
                if (!$input->getOption('hash-legacy') || $old === '' || strlen($old)>72 || str_starts_with($old,'$')) {
                    throw new \RuntimeException('Format de mot de passe à vérifier pour le compte #'.$user->getId().'. Conversion annulée.');
                }
                $user->setPassword($this->hasher->hashPassword($user, $old));
                ++$converted;
            }
        });
        $output->writeln("Profils synchronisés. Mots de passe convertis : $converted");
        return self::SUCCESS;
    }
}
