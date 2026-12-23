<?php

namespace App\Tests;

use App\Entity\Intervention;
use App\Entity\Notification;
use App\Entity\User;
use App\Enum\Statut;
use App\Service\CycleIntervention;

/** Commentaires, évaluations et notifications. */
final class EchangesTest extends ApplicationTestCase
{
    public function testCommenterPrevientLesAutresParticipants(): void
    {
        $id = $this->id('INT-2026-0002');
        $this->connecter('intervenant');
        $this->envoyer($id, 'Commenter', ['commentaire[contenu]' => '<b>Je passe à 14 h</b>']);
        self::assertResponseRedirects("/interventions/$id");
        $this->client->followRedirect();
        self::assertSelectorTextContains('.espace-commentaire', '<b>Je passe à 14 h</b>');

        self::assertSame(['Nouveau commentaire'], $this->notifications('demandeur'));
        self::assertSame([], $this->notifications('intervenant'));
        self::assertSame([], $this->notifications('admin'));

        // Sans intervenant, le commentaire du demandeur va à l'administrateur.
        $this->connecter('demandeur');
        $this->envoyer($this->id('INT-2026-0001'), 'Commenter', ['commentaire[contenu]' => 'Des nouvelles ?']);
        self::assertSame(['Nouveau commentaire'], $this->notifications('admin'));
    }

    public function testCommentaireVideOuInterditRefuse(): void
    {
        $this->connecter('demandeur');
        $this->envoyer($this->id('INT-2026-0002'), 'Commenter', ['commentaire[contenu]' => '']);
        self::assertResponseStatusCodeSame(422);

        $this->connecter('intervenant');
        $this->client->request('POST', '/interventions/'.$this->id('INT-2026-0001').'/commenter');
        self::assertResponseStatusCodeSame(403);
    }

    public function testEvaluationUniqueApresLaFin(): void
    {
        $id = $this->id('INT-2026-0002');
        $this->connecter('demandeur');
        $page = $this->client->request('GET', "/interventions/$id");
        self::assertCount(0, $page->selectButton('Évaluer'));

        $this->trouver(Intervention::class, ['id' => $id])->setStatut(Statut::TERMINEE);
        $this->em->flush();
        $page = $this->client->request('GET', "/interventions/$id");
        $formulaire = $page->selectButton('Évaluer')->form();
        $this->client->submit($formulaire, ['evaluation[note]' => '']);
        self::assertResponseStatusCodeSame(422);

        $this->client->submit($formulaire, ['evaluation[note]' => '4', 'evaluation[commentaire]' => 'Rapide.']);
        self::assertResponseRedirects("/interventions/$id");
        self::assertSame(4, $this->trouver(Intervention::class, ['id' => $id])->getEvaluation()->getNote());
        self::assertSame(['Intervention évaluée'], $this->notifications('intervenant'));

        // Deuxième envoi du même formulaire.
        $this->client->submit($formulaire, ['evaluation[note]' => '1']);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'déjà évaluée');
        self::assertSame(4, $this->trouver(Intervention::class, ['id' => $id])->getEvaluation()->getNote());

        foreach (['admin', 'intervenant'] as $role) {
            $this->connecter($role);
            $this->client->request('POST', "/interventions/$id/evaluer");
            self::assertResponseStatusCodeSame(403);
        }
    }

    public function testChaqueEtapePrevientLesBonnesPersonnes(): void
    {
        $id = $this->id('INT-2026-0001');
        $cycle = self::getContainer()->get(CycleIntervention::class);
        $i = fn (): Intervention => $this->em->find(Intervention::class, $id);
        $u = fn (string $compte): User => $this->em->getRepository(User::class)->findOneBy(['email' => "$compte@intervenio.test"]);
        $this->em->clear();
        $cycle->affecter($i(), $u('intervenant'), $u('admin'));
        $cycle->affecter($i(), $u('intervenant'), $u('admin')); // même intervenant : rien de nouveau
        $cycle->demarrer($i(), $u('intervenant'));
        $cycle->terminer($i(), 'Fait.', $u('intervenant'));
        $cycle->cloturer($i(), $u('admin'));

        self::assertSame(['Demande affectée', 'Intervention démarrée', 'Intervention terminée', 'Intervention clôturée'], $this->notifications('demandeur'));
        self::assertSame(['Intervention à réaliser', 'Intervention clôturée'], $this->notifications('intervenant'));
        self::assertSame(['Intervention à clôturer'], $this->notifications('admin'));
    }

    public function testLireLesNotifications(): void
    {
        $id = $this->id('INT-2026-0002');
        $this->connecter('intervenant');
        foreach (['Un', 'Deux'] as $texte) {
            $this->envoyer($id, 'Commenter', ['commentaire[contenu]' => $texte]);
        }

        $this->connecter('demandeur');
        $page = $this->client->request('GET', '/notifications');
        self::assertSelectorTextSame('.espace-cloche span', '2');
        $lien = $page->filter('.espace-notifications a')->first()->attr('href');
        $this->client->request('GET', $lien);
        self::assertResponseRedirects("/interventions/$id");
        $this->client->request('GET', '/notifications');
        self::assertSelectorTextSame('.espace-cloche span', '1');
        $this->client->submitForm('Tout marquer comme lu');
        $this->client->followRedirect();
        self::assertSelectorNotExists('.espace-cloche span');

        // La notification d'une autre personne est introuvable.
        $this->connecter('admin');
        $this->client->request('GET', $lien);
        self::assertResponseStatusCodeSame(404);
    }

    private function id(string $reference): int
    {
        return $this->trouver(Intervention::class, ['reference' => $reference])->getId();
    }

    /** @param array<string, string> $champs */
    private function envoyer(int $id, string $bouton, array $champs): void
    {
        $page = $this->client->request('GET', "/interventions/$id");
        self::assertResponseIsSuccessful();
        $this->client->submit($page->selectButton($bouton)->form($champs));
    }

    /** @return list<string> */
    private function notifications(string $compte): array
    {
        return array_map(
            static fn (Notification $n): string => $n->getTitre(),
            $this->em->getRepository(Notification::class)->findBy(['destinataire' => $this->user($compte)], ['id' => 'ASC']),
        );
    }
}
