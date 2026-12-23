<?php

namespace App\Tests;

use App\Entity\Categorie;
use App\Entity\Intervention;
use App\Entity\User;
use App\Repository\UserRepository;
use App\Service\CycleIntervention;
use App\Service\Notificateur;
use App\Service\ServiceEmail;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\MailerInterface;

final class EmailTest extends ApplicationTestCase
{
    public function testUneDemandePrevientLesIntervenantsDeLaSpecialite(): void
    {
        $this->demander('Informatique');
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertEmailAddressContains($email, 'To', 'intervenant@intervenio.test');
        self::assertEmailAddressContains($email, 'From', 'ne-pas-repondre@intervenio.test');
        self::assertEmailHtmlBodyContains($email, 'correspond à votre spécialité');
        self::assertEmailHtmlBodyContains($email, '&lt;b&gt;Urgent&lt;/b&gt;');
        self::assertEmailHtmlBodyNotContains($email, '/interventions/');
    }

    public function testAucunMailSansIntervenantActifDeLaSpecialite(): void
    {
        $this->demander('Climatisation');
        self::assertEmailCount(0);

        $this->user('intervenant')->setIsActive(false);
        $this->em->flush();
        $this->demander('Informatique');
        self::assertEmailCount(0);
    }

    public function testAffectationPuisFin(): void
    {
        $id = $this->trouver(Intervention::class, ['reference' => 'INT-2026-0001'])->getId();
        $intervenant = (string) $this->user('intervenant')->getId();
        $this->connecter('admin');
        $page = $this->client->request('GET', "/interventions/$id");
        $formulaire = $page->selectButton('Affecter')->form(['affectation[intervenant]' => $intervenant]);
        $this->client->submit($formulaire);
        self::assertEmailCount(1);
        self::assertEmailAddressContains(self::getMailerMessage(), 'To', 'intervenant@intervenio.test');
        self::assertEmailHtmlBodyContains(self::getMailerMessage(), "http://localhost/interventions/$id");

        // Même intervenant : pas de deuxième message.
        $this->client->submit($formulaire);
        self::assertEmailCount(0);

        $this->connecter('intervenant');
        $page = $this->client->request('GET', "/interventions/$id");
        $this->client->submit($page->selectButton('Démarrer l’intervention')->form());
        self::assertEmailCount(0);
        $page = $this->client->request('GET', "/interventions/$id");
        $this->client->submit($page->selectButton('Terminer')->form(['rapport[rapport]' => 'Fait.']));
        self::assertEmailCount(1);
        self::assertEmailAddressContains(self::getMailerMessage(), 'To', 'demandeur@intervenio.test');
    }

    public function testUnePanneDeMessagerieNePerdPasLaDemande(): void
    {
        $mailer = $this->createStub(MailerInterface::class);
        $mailer->method('send')->willThrowException(new TransportException('serveur injoignable'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error');
        $users = self::getContainer()->get(UserRepository::class);
        $cycle = new CycleIntervention($this->em, new Notificateur($this->em, $users), new ServiceEmail($mailer, $users, $logger));

        $this->em->clear();
        $cycle->creer((new Intervention())
            ->setTitre('Malgré la panne')->setDescription('Test')
            ->setDemandeur($this->em->getRepository(User::class)->findOneBy(['email' => 'demandeur@intervenio.test']))
            ->setCategorie($this->em->getRepository(Categorie::class)->findOneBy(['libelle' => 'Informatique'])));

        self::assertStringStartsWith('INT-', $this->trouver(Intervention::class, ['titre' => 'Malgré la panne'])->getReference());
    }

    private function demander(string $categorie): void
    {
        $id = (string) $this->trouver(Categorie::class, ['libelle' => $categorie])->getId();
        $this->connecter('demandeur');
        $page = $this->client->request('GET', '/demandeur/nouvelle-demande');
        $this->client->submit($page->selectButton('Envoyer la demande')->form([
            'demande[titre]' => 'Test', 'demande[description]' => '<b>Urgent</b>', 'demande[categorie]' => $id,
        ]));
        self::assertResponseRedirects();
    }
}
