<?php

namespace App\Tests;

use App\Entity\Categorie;
use App\Entity\Departement;
use App\Entity\Equipement;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Chaque test s'exécute dans une transaction annulée à la fin : la base de test reste intacte. */
final class AdministrationTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
        $this->client->loginUser($this->user('admin'));
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testCreerModifierSupprimerUnDepartement(): void
    {
        $this->envoyer('/admin/departements/nouveau', 'departement', ['nom' => 'Logistique', 'localisation' => '']);
        self::assertResponseRedirects('/admin/departements');
        $id = $this->trouver(Departement::class, ['nom' => 'Logistique'])->getId();

        $this->envoyer("/admin/departements/$id/modifier", 'departement', ['nom' => 'Logistique et achats']);
        self::assertResponseRedirects();
        $page = $this->client->followRedirect();
        self::assertSelectorTextContains('table', 'Logistique et achats');

        $this->client->submit($page->filter("form[action='/admin/departements/$id/supprimer']")->form());
        $this->client->followRedirect();
        self::assertSelectorTextNotContains('table', 'Logistique et achats');
    }

    public function testUneCategorieUtiliseeNEstPasSupprimee(): void
    {
        $id = $this->trouver(Categorie::class, ['libelle' => 'Informatique'])->getId();
        $page = $this->client->request('GET', '/admin/categories');
        $this->client->submit($page->filter("form[action='/admin/categories/$id/supprimer']")->form());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'est encore utilisé');
        self::assertSelectorTextContains('table', 'Informatique');
    }

    public function testFormulairesVidesRefusesEnFrancais(): void
    {
        foreach (['departements' => 'departement', 'categories' => 'categorie', 'equipements' => 'equipement', 'utilisateurs' => 'utilisateur'] as $url => $nom) {
            $this->envoyer("/admin/$url/nouveau", $nom, []);
            self::assertResponseStatusCodeSame(422);
            self::assertSelectorTextContains('.invalid-feedback', 'Cette valeur ne doit pas être');
        }
    }

    public function testCreerUnEquipementAvecUnCodeUnique(): void
    {
        $donnees = ['codeInventaire' => 'EQ-0099', 'designation' => 'Scanner', 'etat' => 'En service', 'dateMiseService' => '2026-01-15',
            'departement' => (string) $this->trouver(Departement::class, ['nom' => 'Comptabilité'])->getId()];
        $this->envoyer('/admin/equipements/nouveau', 'equipement', $donnees);
        self::assertResponseRedirects('/admin/equipements');
        self::assertSame('2026-01-15', $this->trouver(Equipement::class, ['codeInventaire' => 'EQ-0099'])->getDateMiseService()->format('Y-m-d'));

        $this->envoyer('/admin/equipements/nouveau', 'equipement', $donnees);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.invalid-feedback', 'existe déjà');
    }

    public function testUnCompteCreePeutSeConnecter(): void
    {
        $this->envoyer('/admin/utilisateurs/nouveau', 'utilisateur', $this->compte());
        self::assertResponseRedirects('/admin/utilisateurs');
        $user = $this->trouver(User::class, ['email' => 'nouveau@intervenio.test']);
        self::assertSame('ROLE_INTERVENANT', $user->getRole());
        self::assertSame('Informatique', $user->getSpecialite()->getLibelle());

        $this->client->request('GET', '/admin');
        $this->client->clickLink('Déconnexion');
        $page = $this->client->request('GET', '/connexion');
        $this->client->submit($page->filter('#loginForm')->form(['_username' => 'nouveau@intervenio.test', '_password' => 'Test-Compte-1']));
        $this->client->request('GET', '/intervenant');
        self::assertResponseIsSuccessful();
    }

    public function testSpecialiteRetireeSiLeRoleNEstPasIntervenant(): void
    {
        $this->envoyer('/admin/utilisateurs/nouveau', 'utilisateur', ['role' => 'ROLE_DEMANDEUR'] + $this->compte());
        self::assertResponseRedirects('/admin/utilisateurs');
        self::assertNull($this->trouver(User::class, ['email' => 'nouveau@intervenio.test'])->getSpecialite());
    }

    public function testModifierSansMotDePasseGardeLAncien(): void
    {
        $user = $this->user('demandeur');
        $ancien = $user->getPassword();
        $this->envoyer("/admin/utilisateurs/{$user->getId()}/modifier", 'utilisateur', ['telephone' => '0102030405']);
        self::assertResponseRedirects('/admin/utilisateurs');
        $user = $this->user('demandeur');
        self::assertSame('0102030405', $user->getTelephone());
        self::assertSame($ancien, $user->getPassword());
    }

    public function testActiverEtDesactiverUnCompte(): void
    {
        $id = $this->user('demandeur')->getId();
        foreach ([false, true] as $actif) {
            $page = $this->client->request('GET', '/admin/utilisateurs');
            $this->client->submit($page->filter("form[action='/admin/utilisateurs/$id/activation']")->form());
            self::assertResponseRedirects('/admin/utilisateurs');
            self::assertSame($actif, $this->user('demandeur')->isActive());
        }
    }

    public function testUnAdministrateurNePeutPasSeBloquerLuiMeme(): void
    {
        $id = $this->user('admin')->getId();
        $page = $this->client->request('GET', '/admin/utilisateurs');
        self::assertCount(0, $page->filter("form[action='/admin/utilisateurs/$id/activation']"));

        // Saisie refusée : ni le rôle ni l'e-mail ne changent, et la session reste ouverte.
        $this->envoyer("/admin/utilisateurs/$id/modifier", 'utilisateur', ['role' => 'ROLE_DEMANDEUR', 'email' => 'autre@intervenio.test']);
        self::assertResponseStatusCodeSame(422);
        $this->client->request('GET', '/admin');
        self::assertResponseIsSuccessful();
        self::assertSame('ROLE_ADMIN', $this->user('admin')->getRole());
    }

    public function testActionSansJetonRefusee(): void
    {
        $id = $this->user('demandeur')->getId();
        $this->client->request('POST', "/admin/utilisateurs/$id/activation");
        self::assertFalse($this->client->getResponse()->isSuccessful());
        self::assertTrue($this->user('demandeur')->isActive());
    }

    public function testLesAutresRolesNOntPasAcces(): void
    {
        foreach (['demandeur', 'intervenant'] as $role) {
            $this->client->loginUser($this->user($role));
            foreach (['utilisateurs', 'departements', 'categories', 'equipements/nouveau'] as $url) {
                $this->client->request('GET', "/admin/$url");
                self::assertResponseStatusCodeSame(403);
            }
        }
    }

    /** @return array<string, string> */
    private function compte(): array
    {
        return [
            'prenom' => 'Nouveau', 'nom' => 'Compte', 'email' => 'nouveau@intervenio.test', 'motDePasse' => 'Test-Compte-1',
            'role' => 'ROLE_INTERVENANT',
            'departement' => (string) $this->trouver(Departement::class, ['nom' => 'Service technique'])->getId(),
            'specialite' => (string) $this->trouver(Categorie::class, ['libelle' => 'Informatique'])->getId(),
        ];
    }

    /** @param array<string, string> $valeurs */
    private function envoyer(string $url, string $nom, array $valeurs): void
    {
        $page = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        $champs = [];
        foreach ($valeurs as $champ => $valeur) {
            $champs["{$nom}[$champ]"] = $valeur;
        }
        $this->client->submit($page->selectButton('Enregistrer')->form($champs));
    }

    private function user(string $compte): User
    {
        return $this->trouver(User::class, ['email' => "$compte@intervenio.test"]);
    }

    /**
     * @template T of object
     *
     * @param class-string<T>       $classe
     * @param array<string, string> $criteres
     *
     * @return T
     */
    private function trouver(string $classe, array $criteres): object
    {
        $this->em->clear();
        $entite = $this->em->getRepository($classe)->findOneBy($criteres);
        self::assertInstanceOf($classe, $entite);

        return $entite;
    }
}
