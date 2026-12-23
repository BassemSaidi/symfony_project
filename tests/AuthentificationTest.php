<?php

namespace App\Tests;

use App\DataFixtures\AppFixtures;
use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Prérequis : base de test créée et remplie, voir README.md. */
final class AuthentificationTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
    }

    /** @return iterable<string, array{string, string, string, list<string>}> */
    public static function roles(): iterable
    {
        yield 'administrateur' => ['Administrateur', 'admin@intervenio.test', '/admin', ['/demandeur', '/intervenant']];
        yield 'demandeur' => ['Demandeur', 'demandeur@intervenio.test', '/demandeur', ['/admin', '/intervenant']];
        yield 'intervenant' => ['Intervenant', 'intervenant@intervenio.test', '/intervenant', ['/admin', '/demandeur']];
    }

    /** @param list<string> $interdits */
    #[DataProvider('roles')]
    public function testChaqueRoleAccedeSeulementASonEspace(string $role, string $email, string $espace, array $interdits): void
    {
        $this->connecter($email, AppFixtures::MOT_DE_PASSE);
        self::assertResponseRedirects('/espace');
        $this->client->followRedirect();
        self::assertResponseRedirects($espace);
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('.espace-user small', $role);

        foreach ($interdits as $url) {
            $this->client->request('GET', $url);
            self::assertResponseStatusCodeSame(403);
        }
    }

    public function testUnVisiteurEstRenvoyeALaConnexion(): void
    {
        foreach (['/admin', '/demandeur', '/intervenant', '/espace'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseRedirects('/connexion');
        }
    }

    public function testMauvaisMotDePasseEtCompteInconnuDonnentLeMemeMessage(): void
    {
        foreach (['admin@intervenio.test', 'inconnu@intervenio.test'] as $email) {
            $this->connecter($email, 'mauvais');
            self::assertResponseRedirects('/connexion');
            $this->client->followRedirect();
            self::assertSelectorTextSame('#auth-result', 'Adresse e-mail ou mot de passe incorrect.');
            self::assertInputValueSame('_username', $email);
        }
    }

    public function testCompteDesactiveRefuse(): void
    {
        $this->connecter('inactif@intervenio.test', AppFixtures::MOT_DE_PASSE);
        $this->client->followRedirect();
        self::assertSelectorTextContains('#auth-result', 'Ce compte est désactivé.');

        // Sans le bon mot de passe, rien ne révèle que le compte existe.
        $this->connecter('inactif@intervenio.test', 'mauvais');
        $this->client->followRedirect();
        self::assertSelectorTextSame('#auth-result', 'Adresse e-mail ou mot de passe incorrect.');
    }

    public function testDesactiverUnCompteFermeSaSession(): void
    {
        $this->connecter('demandeur@intervenio.test', AppFixtures::MOT_DE_PASSE);
        $this->client->request('GET', '/demandeur');
        self::assertResponseIsSuccessful();

        $this->activer('demandeur@intervenio.test', false);
        try {
            $this->client->request('GET', '/demandeur');
            self::assertResponseRedirects('/connexion');
        } finally {
            $this->activer('demandeur@intervenio.test', true);
        }
    }

    public function testJetonCsrfInvalideRefuse(): void
    {
        $this->client->request('POST', '/connexion', [
            '_username' => 'admin@intervenio.test',
            '_password' => AppFixtures::MOT_DE_PASSE,
            '_csrf_token' => 'faux',
        ]);
        $this->client->request('GET', '/admin');
        self::assertResponseRedirects('/connexion');
    }

    public function testDeconnexion(): void
    {
        $this->connecter('admin@intervenio.test', AppFixtures::MOT_DE_PASSE);
        $this->client->request('GET', '/admin');
        $this->client->clickLink('Déconnexion');
        self::assertResponseRedirects('/');
        $this->client->request('GET', '/admin');
        self::assertResponseRedirects('/connexion');
    }

    private function connecter(string $email, string $motDePasse): void
    {
        $page = $this->client->request('GET', '/connexion');
        self::assertResponseIsSuccessful();
        $this->client->submit($page->filter('#loginForm')->form(['_username' => $email, '_password' => $motDePasse]));
    }

    private function activer(string $email, bool $actif): void
    {
        $user = self::getContainer()->get(UserRepository::class)->findOneBy(['email' => $email]);
        self::assertInstanceOf(User::class, $user);
        $user->setIsActive($actif);
        self::getContainer()->get(EntityManagerInterface::class)->flush();
    }
}
