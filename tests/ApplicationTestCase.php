<?php

namespace App\Tests;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Chaque test s'exécute dans une transaction annulée à la fin : la base de test reste intacte. */
abstract class ApplicationTestCase extends WebTestCase
{
    protected KernelBrowser $client;
    protected EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    protected function connecter(string $compte): void
    {
        $this->client->loginUser($this->user($compte));
    }

    protected function user(string $compte): User
    {
        return $this->trouver(User::class, ['email' => "$compte@intervenio.test"]);
    }

    /**
     * @template T of object
     *
     * @param class-string<T>           $classe
     * @param array<string, int|string> $criteres
     *
     * @return T
     */
    protected function trouver(string $classe, array $criteres): object
    {
        $this->em->clear();
        $entite = $this->em->getRepository($classe)->findOneBy($criteres);
        self::assertInstanceOf($classe, $entite);

        return $entite;
    }
}
