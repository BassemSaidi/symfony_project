<?php

namespace App\DataFixtures;

use App\Entity\Categorie;
use App\Entity\Departement;
use App\Entity\Equipement;
use App\Entity\HistoriqueStatut;
use App\Entity\Intervention;
use App\Entity\User;
use App\Enum\Priorite;
use App\Enum\Statut;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Données de démonstration, pour le développement et les tests uniquement.
 * Attention : doctrine:fixtures:load vide la base avant de la remplir.
 */
class AppFixtures extends Fixture
{
    /** Mot de passe commun aux comptes de démonstration. */
    public const MOT_DE_PASSE = 'Demo-Intervenio-2026';

    public function __construct(private readonly UserPasswordHasherInterface $hasher)
    {
    }

    public function load(ObjectManager $manager): void
    {
        $technique = (new Departement())->setNom('Service technique')->setLocalisation('Bâtiment A');
        $comptabilite = (new Departement())->setNom('Comptabilité')->setLocalisation('Bâtiment B, 2e étage');

        $informatique = (new Categorie())->setLibelle('Informatique')->setDescription('Postes, imprimantes et réseau.')->setDelaiSla(24);
        $electricite = (new Categorie())->setLibelle('Électricité')->setDescription('Pannes et installations électriques.')->setDelaiSla(8);
        $climatisation = (new Categorie())->setLibelle('Climatisation')->setDescription('Entretien et dépannage.')->setDelaiSla(72);

        $imprimante = (new Equipement())
            ->setCodeInventaire('EQ-0001')->setDesignation('Imprimante laser')->setMarque('HP')
            ->setEmplacement('Bureau 204')->setDateMiseService(new \DateTimeImmutable('2024-03-15'))
            ->setEtat('En service')->setDepartement($comptabilite);
        $climatiseur = (new Equipement())
            ->setCodeInventaire('EQ-0002')->setDesignation('Climatiseur mural')->setMarque('LG')
            ->setEmplacement('Salle de réunion')->setDateMiseService(new \DateTimeImmutable('2022-06-01'))
            ->setEtat('En panne')->setDepartement($technique);

        $admin = $this->creerUser('admin@intervenio.test', 'Démo', 'Admin', User::ROLE_ADMIN, $technique);
        $demandeur = $this->creerUser('demandeur@intervenio.test', 'Démo', 'Demandeur', User::ROLE_DEMANDEUR, $comptabilite);
        $intervenant = $this->creerUser('intervenant@intervenio.test', 'Démo', 'Intervenant', User::ROLE_INTERVENANT, $technique)
            ->setSpecialite($informatique);
        $inactif = $this->creerUser('inactif@intervenio.test', 'Démo', 'Inactif', User::ROLE_DEMANDEUR, $comptabilite)
            ->setIsActive(false);

        $enAttente = (new Intervention())
            ->setReference('INT-2026-0001')->setTitre('Climatiseur en panne')
            ->setDescription('Le climatiseur de la salle de réunion ne démarre plus.')
            ->setPriorite(Priorite::HAUTE)->setDemandeur($demandeur)
            ->setCategorie($climatisation)->setEquipement($climatiseur);
        $enAttente->addHistorique((new HistoriqueStatut())->setNouveauStatut(Statut::EN_ATTENTE)->setUser($demandeur));

        $affectee = (new Intervention())
            ->setReference('INT-2026-0002')->setTitre('Imprimante hors ligne')
            ->setDescription('L\'imprimante du bureau 204 n\'apparaît plus sur le réseau.')
            ->setStatut(Statut::AFFECTEE)->setDemandeur($demandeur)->setIntervenant($intervenant)
            ->setCategorie($informatique)->setEquipement($imprimante);
        $affectee->addHistorique((new HistoriqueStatut())->setNouveauStatut(Statut::EN_ATTENTE)->setUser($demandeur));
        $affectee->addHistorique((new HistoriqueStatut())->setAncienStatut(Statut::EN_ATTENTE)->setNouveauStatut(Statut::AFFECTEE)->setUser($admin));

        foreach ([$technique, $comptabilite, $informatique, $electricite, $climatisation, $imprimante, $climatiseur,
            $admin, $demandeur, $intervenant, $inactif, $enAttente, $affectee] as $entite) {
            $manager->persist($entite);
        }

        $manager->flush();
    }

    private function creerUser(string $email, string $nom, string $prenom, string $role, Departement $departement): User
    {
        $user = (new User())
            ->setEmail($email)->setNom($nom)->setPrenom($prenom)
            ->setRoles([$role])->setDepartement($departement);

        return $user->setPassword($this->hasher->hashPassword($user, self::MOT_DE_PASSE));
    }
}
