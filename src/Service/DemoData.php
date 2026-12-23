<?php
namespace App\Service;

use App\Entity\{CategorieIntervention, Client, Technicien, Intervention, Materiel, InterventionMateriel, Facture, Notification, User};
use Doctrine\ORM\EntityManagerInterface;

final class DemoData
{
    public function __construct(private EntityManagerInterface $em, private Profiles $profiles) {}

    public function load(): void
    {
        $users = $this->em->getRepository(User::class);
        $client = $this->profiles->ensure($users->findOneBy(['email'=>'client@intervenio.test']));
        $tech = $this->profiles->ensure($users->findOneBy(['email'=>'technicien@intervenio.test']));
        if (!$client instanceof Client || !$tech instanceof Technicien) {
            throw new \LogicException('Vérifiez les rôles des comptes de démonstration.');
        }
        if ($this->em->getRepository(Facture::class)->findOneBy(['numero'=>'DEMO-001'])) return;
        if ($client->getId() === null) $client->setVille('Tunis')->setAdresse('12 rue des Jasmins')->setCodePostal('1000');
        if ($tech->getId() === null) $tech->setSpecialite('Électricité')->setTarifHoraire('25.00');
        $category = $this->em->getRepository(CategorieIntervention::class)->findOneBy(['nom'=>'Électricité'])
            ?? new CategorieIntervention('Électricité');
        $item = (new Materiel('DEMO-PRISE', 'Prise électrique', '10.00'))->setQuantiteStock(18)->setSeuilAlerte(5);
        $work = new Intervention($client, $category, 'Remplacement de deux prises', 'Deux prises défectueuses', '12 rue des Jasmins, Tunis');
        $start = new \DateTimeImmutable('-3 hours');
        $work->setDateDemande($start->modify('-1 day'))->setTechnicien($tech)->setStatut('cloturee')->setDatePlanifiee($start)->setDateDebut($start)
            ->setDateFin($start->modify('+2 hours'))->setCompteRendu('Deux prises remplacées et testées.')
            ->setCoutMainOeuvre('50.00')->setCoutTotal('70.00');
        $line = new InterventionMateriel($work, $item, 2, '10.00', '20.00');
        $bill = new Facture($work, 'DEMO-001', '20.00', '50.00', '70.00', '70.00');
        $alert = (new Notification($client->getUser(), 'Facture disponible', 'Facture DEMO-001 de 70 DT', 'facture'))->setFacture($bill);
        $pending = new Intervention($client, $category, 'Vérifier un interrupteur', 'Interrupteur défectueux', 'Tunis');
        foreach ([$category,$item,$work,$line,$bill,$alert,$pending] as $row) $this->em->persist($row);
    }
}
