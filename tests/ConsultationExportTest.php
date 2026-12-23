<?php

namespace App\Tests;

use App\Entity\Intervention;
use App\Enum\Priorite;
use App\Enum\Statut;
use App\Repository\InterventionRepository;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class ConsultationExportTest extends ApplicationTestCase
{
    public function testFiltres(): void
    {
        $affectee = $this->trouver(Intervention::class, ['reference' => 'INT-2026-0002']);
        $affectee->setDateDemande(new \DateTimeImmutable('2026-03-10 23:30'));
        $this->em->flush();
        $categorie = $affectee->getCategorie()->getId();
        $intervenant = $affectee->getIntervenant()->getId();

        $this->connecter('admin');
        foreach ([
            '' => ['INT-2026-0001', 'INT-2026-0002'],
            'statut=AFFECTEE' => ['INT-2026-0002'],
            'priorite=HAUTE' => ['INT-2026-0001'],
            "categorie=$categorie" => ['INT-2026-0002'],
            "intervenant=$intervenant" => ['INT-2026-0002'],
            'du=2026-03-10&au=2026-03-10' => ['INT-2026-0002'],
            'du=2026-03-11' => ['INT-2026-0001'],
            'au=2026-03-09' => [],
            'statut=AFFECTEE&priorite=HAUTE' => [],
        ] as $filtre => $attendues) {
            $page = $this->client->request('GET', "/admin/interventions?$filtre");
            self::assertResponseIsSuccessful();
            $references = $page->filter('tbody a')->each(static fn ($a) => $a->text());
            sort($references);
            self::assertSame($attendues, $references, $filtre);
        }
    }

    public function testPaginationQuiGardeLesFiltres(): void
    {
        $modele = $this->trouver(Intervention::class, ['reference' => 'INT-2026-0001']);
        for ($n = 1; $n <= InterventionRepository::PAR_PAGE; ++$n) {
            $this->em->persist($this->copie($modele, "TEST-$n", "Demande $n"));
        }
        $this->em->flush();

        $this->connecter('admin');
        $page = $this->client->request('GET', '/admin/interventions?statut=EN_ATTENTE');
        self::assertCount(InterventionRepository::PAR_PAGE, $page->filter('tbody tr'));
        $page = $this->client->click($page->filter('.pagination')->selectLink('2')->link());
        self::assertCount(1, $page->filter('tbody tr'));
        self::assertStringContainsString('statut=EN_ATTENTE', $this->client->getRequest()->getUri());

        $this->client->request('GET', '/admin/interventions?page=99');
        self::assertResponseRedirects('/admin/interventions?page=2');
    }

    public function testExportRespecteLesFiltresEtNEcritPasDeFormule(): void
    {
        $modele = $this->trouver(Intervention::class, ['reference' => 'INT-2026-0001']);
        $this->em->persist($this->copie($modele, 'TEST-1', '=1+1'));
        $this->em->flush();

        $this->connecter('admin');
        $feuille = $this->exporter('');
        self::assertSame(4, $feuille->getHighestDataRow(), 'une ligne de titres et trois interventions');

        $feuille = $this->exporter('?statut=EN_ATTENTE&priorite=BASSE');
        self::assertSame(2, $feuille->getHighestDataRow());
        self::assertSame('Référence', $feuille->getCell('A1')->getValue());
        self::assertSame('TEST-1', $feuille->getCell('A2')->getValue());
        self::assertSame('=1+1', $feuille->getCell('B2')->getValue());
        self::assertSame(DataType::TYPE_STRING, $feuille->getCell('B2')->getDataType());
        self::assertSame('15/01/2026 09:05', $feuille->getCell('K2')->getFormattedValue());
    }

    public function testFiltreIncorrect(): void
    {
        $this->connecter('admin');
        $this->client->request('GET', '/admin/interventions?statut=INCONNU');
        self::assertResponseStatusCodeSame(422);
        $this->client->request('GET', '/admin/interventions/export?statut=INCONNU');
        self::assertResponseRedirects('/admin/interventions');
    }

    public function testExportReserveALAdministrateur(): void
    {
        foreach (['demandeur', 'intervenant'] as $role) {
            $this->connecter($role);
            $this->client->request('GET', '/admin/interventions/export');
            self::assertResponseStatusCodeSame(403);
        }
    }

    private function exporter(string $filtre): Worksheet
    {
        $this->client->request('GET', "/admin/interventions/export$filtre");
        self::assertResponseIsSuccessful();
        $reponse = $this->client->getResponse();
        self::assertInstanceOf(BinaryFileResponse::class, $reponse);
        self::assertStringContainsString('.xlsx', (string) $reponse->headers->get('Content-Disposition'));

        $fichier = tempnam(sys_get_temp_dir(), 'test');
        file_put_contents($fichier, $this->client->getInternalResponse()->getContent());
        try {
            return IOFactory::createReader('Xlsx')->load($fichier)->getActiveSheet();
        } finally {
            unlink($fichier);
        }
    }

    private function copie(Intervention $modele, string $reference, string $titre): Intervention
    {
        return (new Intervention())
            ->setReference($reference)->setTitre($titre)->setDescription('Test')
            ->setPriorite(Priorite::BASSE)->setStatut(Statut::EN_ATTENTE)
            ->setDateDemande(new \DateTimeImmutable('2026-01-15 09:05'))
            ->setDemandeur($modele->getDemandeur())->setCategorie($modele->getCategorie());
    }
}
