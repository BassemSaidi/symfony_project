<?php

namespace App\Tests;

use App\Entity\Categorie;
use App\Entity\Intervention;
use App\Entity\User;
use App\Enum\Statut;
use App\Service\CycleIntervention;
use App\Service\TransitionInterditeException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Chaque test s'exécute dans une transaction annulée à la fin : la base de test reste intacte. */
final class CycleInterventionTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;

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

    public function testParcoursCompletDeLaDemandeALaCloture(): void
    {
        $id = $this->creerDemande();
        $demande = $this->intervention($id);
        self::assertSame(Statut::EN_ATTENTE, $demande->getStatut());
        self::assertSame(sprintf('INT-%s-%04d', date('Y'), $id), $demande->getReference());
        self::assertSame(24 * 3600, $demande->getDateEcheance()->getTimestamp() - $demande->getDateDemande()->getTimestamp());

        $this->connecter('admin');
        $this->client->request('GET', '/admin/interventions');
        self::assertSelectorTextContains('table', 'Écran noir');
        $this->affecter($id, 'intervenant');
        self::assertResponseRedirects("/interventions/$id");
        self::assertSame(Statut::AFFECTEE, $this->intervention($id)->getStatut());

        $this->connecter('intervenant');
        $this->client->request('GET', '/intervenant');
        self::assertSelectorTextContains('table', 'Écran noir');
        $this->cliquer($id, 'demarrer');
        self::assertNotNull($this->intervention($id)->getDateDebut());

        // Le rapport est obligatoire.
        $page = $this->client->request('GET', "/interventions/$id");
        $this->client->submit($page->selectButton('Terminer')->form(['rapport[rapport]' => '']));
        self::assertResponseStatusCodeSame(422);
        self::assertSame(Statut::EN_COURS, $this->intervention($id)->getStatut());
        $page = $this->client->request('GET', "/interventions/$id");
        $this->client->submit($page->selectButton('Terminer')->form(['rapport[rapport]' => 'Câble remplacé.']));
        self::assertNotNull($this->intervention($id)->getDateFin());

        $this->connecter('admin');
        $this->cliquer($id, 'cloturer');
        $fin = $this->intervention($id);
        self::assertSame(Statut::CLOTUREE, $fin->getStatut());
        self::assertSame('Câble remplacé.', $fin->getRapport());
        self::assertSame(
            [['EN_ATTENTE', 'demandeur'], ['AFFECTEE', 'admin'], ['EN_COURS', 'intervenant'], ['TERMINEE', 'intervenant'], ['CLOTUREE', 'admin']],
            $fin->getHistoriques()->map(static fn ($h) => [$h->getNouveauStatut()->value, strstr($h->getUser()->getEmail(), '@', true)])->toArray(),
        );
    }

    public function testLeDemandeurAnnuleSeulementAvantLAffectation(): void
    {
        $id = $this->creerDemande();
        $page = $this->client->request('GET', "/interventions/$id");
        $jeton = $page->filter('input[name=_token]')->attr('value');
        $this->cliquer($id, 'annuler');
        self::assertSame(Statut::ANNULEE, $this->intervention($id)->getStatut());

        // Page restée ouverte pendant que l'administrateur affectait la demande.
        $autre = $this->trouver(Intervention::class, ['reference' => 'INT-2026-0002'])->getId();
        $page = $this->client->request('GET', "/interventions/$autre");
        self::assertCount(0, $page->filter("form[action='/interventions/$autre/annuler']"));
        $this->client->request('POST', "/interventions/$autre/annuler", ['_token' => $jeton]);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'Action impossible');
        self::assertSame(Statut::AFFECTEE, $this->intervention($autre)->getStatut());
    }

    public function testChacunNeVoitQueCeQuiLeConcerne(): void
    {
        // En attente, sans intervenant : invisible pour l'intervenant et pour un autre demandeur.
        $id = $this->trouver(Intervention::class, ['reference' => 'INT-2026-0001'])->getId();
        $autre = $this->user('inactif')->setIsActive(true);
        $this->em->flush();

        $this->client->loginUser($autre);
        $this->client->request('GET', "/interventions/$id");
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/demandeur');
        self::assertSelectorTextContains('table', 'Aucune intervention');

        $this->connecter('intervenant');
        $this->client->request('GET', "/interventions/$id");
        self::assertResponseStatusCodeSame(403);

        $this->connecter('demandeur');
        $this->client->request('GET', "/interventions/$id");
        self::assertResponseIsSuccessful();
    }

    public function testLesActionsSontReserveesAuBonRole(): void
    {
        $id = $this->trouver(Intervention::class, ['reference' => 'INT-2026-0002'])->getId();
        $attente = $this->trouver(Intervention::class, ['reference' => 'INT-2026-0001'])->getId();
        foreach (['demandeur' => ['affecter', 'demarrer', 'terminer', 'cloturer'], 'intervenant' => ['affecter', 'cloturer', 'annuler'], 'admin' => ['demarrer', 'terminer', 'annuler']] as $role => $actions) {
            // Un jeton CSRF valable, pour que seul le contrôle du rôle puisse refuser l'action.
            if ('admin' === $role) {
                $this->intervention($attente)->setStatut(Statut::TERMINEE);
                $this->em->flush();
            }
            $this->connecter($role);
            $page = $this->client->request('GET', '/interventions/'.('intervenant' === $role ? $id : $attente));
            $jeton = $page->filter('input[name=_token]')->attr('value');
            foreach ($actions as $action) {
                $this->client->request('POST', "/interventions/$id/$action", ['_token' => $jeton]);
                self::assertResponseStatusCodeSame(403, "$role / $action");
            }
        }
        foreach (['admin', 'intervenant'] as $role) {
            $this->connecter($role);
            $this->client->request('GET', '/demandeur/nouvelle-demande');
            self::assertResponseStatusCodeSame(403);
        }
    }

    public function testUnVisiteurDoitSeConnecter(): void
    {
        $this->client->request('GET', '/interventions/1');
        self::assertResponseRedirects('/connexion');
    }

    public function testDemandeIncompleteRefusee(): void
    {
        $this->connecter('demandeur');
        $page = $this->client->request('GET', '/demandeur/nouvelle-demande');
        $this->client->submit($page->selectButton('Envoyer la demande')->form());
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorCount(3, '.invalid-feedback');
    }

    public function testSeulsLesIntervenantsActifsSontProposes(): void
    {
        $id = $this->trouver(Intervention::class, ['reference' => 'INT-2026-0001'])->getId();
        $this->connecter('admin');
        $page = $this->client->request('GET', "/interventions/$id");
        self::assertCount(2, $page->filter('#affectation_intervenant option'), 'le choix vide et un seul intervenant');

        $this->user('intervenant')->setIsActive(false);
        $this->em->flush();
        $page = $this->client->request('GET', "/interventions/$id");
        self::assertCount(1, $page->filter('#affectation_intervenant option'));
    }

    public function testUneTransitionInterditeNEcritRien(): void
    {
        $intervention = $this->trouver(Intervention::class, ['reference' => 'INT-2026-0001']);
        try {
            self::getContainer()->get(CycleIntervention::class)->cloturer($intervention, $this->em->getReference(User::class, $intervention->getDemandeur()->getId()));
            self::fail('La clôture aurait dû être refusée.');
        } catch (TransitionInterditeException) {
        }
        $intervention = $this->trouver(Intervention::class, ['reference' => 'INT-2026-0001']);
        self::assertSame(Statut::EN_ATTENTE, $intervention->getStatut());
        self::assertCount(1, $intervention->getHistoriques());
    }

    private function creerDemande(): int
    {
        $this->connecter('demandeur');
        $page = $this->client->request('GET', '/demandeur/nouvelle-demande');
        $this->client->submit($page->selectButton('Envoyer la demande')->form([
            'demande[titre]' => 'Écran noir',
            'demande[description]' => 'L\'écran ne s\'allume plus.',
            'demande[categorie]' => (string) $this->trouver(Categorie::class, ['libelle' => 'Informatique'])->getId(),
            'demande[priorite]' => 'HAUTE',
        ]));
        self::assertResponseRedirects();

        return $this->trouver(Intervention::class, ['titre' => 'Écran noir'])->getId();
    }

    private function affecter(int $id, string $compte): void
    {
        $page = $this->client->request('GET', "/interventions/$id");
        $this->client->submit($page->selectButton('Affecter')->form(['affectation[intervenant]' => (string) $this->user($compte)->getId()]));
    }

    private function cliquer(int $id, string $action): void
    {
        $page = $this->client->request('GET', "/interventions/$id");
        $this->client->submit($page->filter("form[action='/interventions/$id/$action']")->form());
        self::assertResponseRedirects("/interventions/$id");
    }

    private function connecter(string $compte): void
    {
        $this->client->loginUser($this->user($compte));
    }

    private function user(string $compte): User
    {
        return $this->trouver(User::class, ['email' => "$compte@intervenio.test"]);
    }

    private function intervention(int $id): Intervention
    {
        return $this->trouver(Intervention::class, ['id' => $id]);
    }

    /**
     * @template T of object
     *
     * @param class-string<T>           $classe
     * @param array<string, int|string> $criteres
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
