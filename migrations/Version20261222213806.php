<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222213806 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add eight business tables and ten foreign keys without altering app_user';
    }

    public function isTransactional(): bool { return false; }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\AbstractMySQLPlatform, 'MySQL or MariaDB required.');
        $this->addSql('CREATE TABLE categorie_intervention (id INT AUTO_INCREMENT NOT NULL, nom VARCHAR(120) NOT NULL, description LONGTEXT DEFAULT NULL, priorite_defaut INT NOT NULL, active TINYINT NOT NULL, UNIQUE INDEX UNIQ_A81B52296C6E55B5 (nom), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 ENGINE=InnoDB');
        $this->addSql('CREATE TABLE client (id INT AUTO_INCREMENT NOT NULL, adresse VARCHAR(255) DEFAULT NULL, ville VARCHAR(255) DEFAULT NULL, code_postal VARCHAR(255) DEFAULT NULL, type_client VARCHAR(255) NOT NULL, user_id INT NOT NULL, UNIQUE INDEX UNIQ_C7440455A76ED395 (user_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 ENGINE=InnoDB');
        $this->addSql('CREATE TABLE facture (id INT AUTO_INCREMENT NOT NULL, numero VARCHAR(120) NOT NULL, montant_materiel NUMERIC(10, 2) NOT NULL, montant_main_oeuvre NUMERIC(10, 2) NOT NULL, montant_ht NUMERIC(10, 2) NOT NULL, montant_ttc NUMERIC(10, 2) NOT NULL, date_emission DATETIME NOT NULL, statut_paiement VARCHAR(255) NOT NULL, pdf VARCHAR(255) DEFAULT NULL, intervention_id INT NOT NULL, UNIQUE INDEX UNIQ_FE866410F55AE19E (numero), UNIQUE INDEX UNIQ_FE8664108EAE3863 (intervention_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 ENGINE=InnoDB');
        $this->addSql('CREATE TABLE intervention (id INT AUTO_INCREMENT NOT NULL, titre VARCHAR(255) NOT NULL, description LONGTEXT NOT NULL, adresse_intervention VARCHAR(255) NOT NULL, statut VARCHAR(255) NOT NULL, priorite INT NOT NULL, date_demande DATETIME NOT NULL, date_planifiee DATETIME DEFAULT NULL, date_debut DATETIME DEFAULT NULL, date_fin DATETIME DEFAULT NULL, compte_rendu LONGTEXT DEFAULT NULL, photo_avant VARCHAR(255) DEFAULT NULL, photo_apres VARCHAR(255) DEFAULT NULL, cout_main_oeuvre NUMERIC(10, 2) NOT NULL, cout_total NUMERIC(10, 2) NOT NULL, client_id INT NOT NULL, categorie_id INT NOT NULL, technicien_id INT DEFAULT NULL, INDEX IDX_D11814AB19EB6921 (client_id), INDEX IDX_D11814ABBCF5E72D (categorie_id), INDEX IDX_D11814AB13457256 (technicien_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 ENGINE=InnoDB');
        $this->addSql('CREATE TABLE intervention_materiel (id INT AUTO_INCREMENT NOT NULL, quantite INT NOT NULL, prix_unitaire NUMERIC(10, 2) NOT NULL, sous_total NUMERIC(10, 2) NOT NULL, intervention_id INT NOT NULL, materiel_id INT NOT NULL, UNIQUE INDEX uniq_intervention_materiel (intervention_id, materiel_id), INDEX IDX_2541CB328EAE3863 (intervention_id), INDEX IDX_2541CB3216880AAF (materiel_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 ENGINE=InnoDB');
        $this->addSql('CREATE TABLE materiel (id INT AUTO_INCREMENT NOT NULL, reference VARCHAR(120) NOT NULL, nom VARCHAR(255) NOT NULL, prix_unitaire NUMERIC(10, 2) NOT NULL, description LONGTEXT DEFAULT NULL, quantite_stock INT NOT NULL, seuil_alerte INT NOT NULL, UNIQUE INDEX UNIQ_18D2B091AEA34913 (reference), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 ENGINE=InnoDB');
        $this->addSql('CREATE TABLE notification (id INT AUTO_INCREMENT NOT NULL, titre VARCHAR(255) NOT NULL, message LONGTEXT NOT NULL, type VARCHAR(255) NOT NULL, lu TINYINT NOT NULL, created_at DATETIME NOT NULL, user_id INT NOT NULL, facture_id INT DEFAULT NULL, INDEX IDX_BF5476CAA76ED395 (user_id), INDEX IDX_BF5476CA7F2DEE08 (facture_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 ENGINE=InnoDB');
        $this->addSql('CREATE TABLE technicien (id INT AUTO_INCREMENT NOT NULL, matricule VARCHAR(120) NOT NULL, specialite VARCHAR(255) DEFAULT NULL, disponible TINYINT NOT NULL, tarif_horaire NUMERIC(10, 2) NOT NULL, user_id INT NOT NULL, UNIQUE INDEX UNIQ_96282C4C12B2DC9C (matricule), UNIQUE INDEX UNIQ_96282C4CA76ED395 (user_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 ENGINE=InnoDB');
        $this->addSql('ALTER TABLE client ADD CONSTRAINT FK_C7440455A76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id)');
        $this->addSql('ALTER TABLE facture ADD CONSTRAINT FK_FE8664108EAE3863 FOREIGN KEY (intervention_id) REFERENCES intervention (id)');
        $this->addSql('ALTER TABLE intervention ADD CONSTRAINT FK_D11814AB19EB6921 FOREIGN KEY (client_id) REFERENCES client (id)');
        $this->addSql('ALTER TABLE intervention ADD CONSTRAINT FK_D11814ABBCF5E72D FOREIGN KEY (categorie_id) REFERENCES categorie_intervention (id)');
        $this->addSql('ALTER TABLE intervention ADD CONSTRAINT FK_D11814AB13457256 FOREIGN KEY (technicien_id) REFERENCES technicien (id)');
        $this->addSql('ALTER TABLE intervention_materiel ADD CONSTRAINT FK_2541CB328EAE3863 FOREIGN KEY (intervention_id) REFERENCES intervention (id)');
        $this->addSql('ALTER TABLE intervention_materiel ADD CONSTRAINT FK_2541CB3216880AAF FOREIGN KEY (materiel_id) REFERENCES materiel (id)');
        $this->addSql('ALTER TABLE notification ADD CONSTRAINT FK_BF5476CAA76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id)');
        $this->addSql('ALTER TABLE notification ADD CONSTRAINT FK_BF5476CA7F2DEE08 FOREIGN KEY (facture_id) REFERENCES facture (id)');
        $this->addSql('ALTER TABLE technicien ADD CONSTRAINT FK_96282C4CA76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE client DROP FOREIGN KEY FK_C7440455A76ED395');
        $this->addSql('ALTER TABLE facture DROP FOREIGN KEY FK_FE8664108EAE3863');
        $this->addSql('ALTER TABLE intervention DROP FOREIGN KEY FK_D11814AB19EB6921');
        $this->addSql('ALTER TABLE intervention DROP FOREIGN KEY FK_D11814ABBCF5E72D');
        $this->addSql('ALTER TABLE intervention DROP FOREIGN KEY FK_D11814AB13457256');
        $this->addSql('ALTER TABLE intervention_materiel DROP FOREIGN KEY FK_2541CB328EAE3863');
        $this->addSql('ALTER TABLE intervention_materiel DROP FOREIGN KEY FK_2541CB3216880AAF');
        $this->addSql('ALTER TABLE notification DROP FOREIGN KEY FK_BF5476CAA76ED395');
        $this->addSql('ALTER TABLE notification DROP FOREIGN KEY FK_BF5476CA7F2DEE08');
        $this->addSql('ALTER TABLE technicien DROP FOREIGN KEY FK_96282C4CA76ED395');
        $this->addSql('DROP TABLE categorie_intervention');
        $this->addSql('DROP TABLE client');
        $this->addSql('DROP TABLE facture');
        $this->addSql('DROP TABLE intervention');
        $this->addSql('DROP TABLE intervention_materiel');
        $this->addSql('DROP TABLE materiel');
        $this->addSql('DROP TABLE notification');
        $this->addSql('DROP TABLE technicien');
    }
}
