<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Schéma initial.
 */
final class Version20261223072542 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Crée les 9 tables du diagramme de classes.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE categorie (id INT AUTO_INCREMENT NOT NULL, libelle VARCHAR(150) NOT NULL, description LONGTEXT DEFAULT NULL, delai_sla INT NOT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE commentaire (id INT AUTO_INCREMENT NOT NULL, contenu LONGTEXT NOT NULL, created_at DATETIME NOT NULL, intervention_id INT NOT NULL, auteur_id INT NOT NULL, INDEX IDX_67F068BC8EAE3863 (intervention_id), INDEX IDX_67F068BC60BB6FE6 (auteur_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE departement (id INT AUTO_INCREMENT NOT NULL, nom VARCHAR(150) NOT NULL, localisation VARCHAR(255) DEFAULT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE equipement (id INT AUTO_INCREMENT NOT NULL, code_inventaire VARCHAR(50) NOT NULL, designation VARCHAR(150) NOT NULL, marque VARCHAR(100) DEFAULT NULL, emplacement VARCHAR(150) DEFAULT NULL, date_mise_service DATE DEFAULT NULL, etat VARCHAR(50) NOT NULL, departement_id INT NOT NULL, INDEX IDX_B8B4C6F3CCF9E01E (departement_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE evaluation (id INT AUTO_INCREMENT NOT NULL, note SMALLINT NOT NULL, commentaire LONGTEXT DEFAULT NULL, created_at DATETIME NOT NULL, intervention_id INT NOT NULL, UNIQUE INDEX UNIQ_1323A5758EAE3863 (intervention_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE historique_statut (id INT AUTO_INCREMENT NOT NULL, ancien_statut VARCHAR(20) DEFAULT NULL, nouveau_statut VARCHAR(20) NOT NULL, date_changement DATETIME NOT NULL, intervention_id INT NOT NULL, user_id INT NOT NULL, INDEX IDX_2C2650E38EAE3863 (intervention_id), INDEX IDX_2C2650E3A76ED395 (user_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE intervention (id INT AUTO_INCREMENT NOT NULL, reference VARCHAR(30) NOT NULL, titre VARCHAR(150) NOT NULL, description LONGTEXT NOT NULL, priorite VARCHAR(20) NOT NULL, statut VARCHAR(20) NOT NULL, date_demande DATETIME NOT NULL, date_echeance DATETIME NOT NULL, date_debut DATETIME DEFAULT NULL, date_fin DATETIME DEFAULT NULL, rapport LONGTEXT DEFAULT NULL, demandeur_id INT NOT NULL, intervenant_id INT DEFAULT NULL, categorie_id INT NOT NULL, equipement_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_D11814ABAEA34913 (reference), INDEX IDX_D11814AB95A6EE59 (demandeur_id), INDEX IDX_D11814ABAB9A1716 (intervenant_id), INDEX IDX_D11814ABBCF5E72D (categorie_id), INDEX IDX_D11814AB806F0F5C (equipement_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE notification (id INT AUTO_INCREMENT NOT NULL, titre VARCHAR(150) NOT NULL, message LONGTEXT NOT NULL, est_lue TINYINT NOT NULL, created_at DATETIME NOT NULL, destinataire_id INT NOT NULL, intervention_id INT NOT NULL, INDEX IDX_BF5476CAA4F84F6E (destinataire_id), INDEX IDX_BF5476CA8EAE3863 (intervention_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE `user` (id INT AUTO_INCREMENT NOT NULL, nom VARCHAR(100) NOT NULL, prenom VARCHAR(100) NOT NULL, email VARCHAR(180) NOT NULL, password VARCHAR(255) NOT NULL, roles JSON NOT NULL, telephone VARCHAR(30) DEFAULT NULL, is_active TINYINT NOT NULL, created_at DATETIME NOT NULL, departement_id INT NOT NULL, specialite_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_USER_EMAIL (email), INDEX IDX_8D93D649CCF9E01E (departement_id), INDEX IDX_8D93D6492195E0F0 (specialite_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE commentaire ADD CONSTRAINT FK_67F068BC8EAE3863 FOREIGN KEY (intervention_id) REFERENCES intervention (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE commentaire ADD CONSTRAINT FK_67F068BC60BB6FE6 FOREIGN KEY (auteur_id) REFERENCES `user` (id)');
        $this->addSql('ALTER TABLE equipement ADD CONSTRAINT FK_B8B4C6F3CCF9E01E FOREIGN KEY (departement_id) REFERENCES departement (id)');
        $this->addSql('ALTER TABLE evaluation ADD CONSTRAINT FK_1323A5758EAE3863 FOREIGN KEY (intervention_id) REFERENCES intervention (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE historique_statut ADD CONSTRAINT FK_2C2650E38EAE3863 FOREIGN KEY (intervention_id) REFERENCES intervention (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE historique_statut ADD CONSTRAINT FK_2C2650E3A76ED395 FOREIGN KEY (user_id) REFERENCES `user` (id)');
        $this->addSql('ALTER TABLE intervention ADD CONSTRAINT FK_D11814AB95A6EE59 FOREIGN KEY (demandeur_id) REFERENCES `user` (id)');
        $this->addSql('ALTER TABLE intervention ADD CONSTRAINT FK_D11814ABAB9A1716 FOREIGN KEY (intervenant_id) REFERENCES `user` (id)');
        $this->addSql('ALTER TABLE intervention ADD CONSTRAINT FK_D11814ABBCF5E72D FOREIGN KEY (categorie_id) REFERENCES categorie (id)');
        $this->addSql('ALTER TABLE intervention ADD CONSTRAINT FK_D11814AB806F0F5C FOREIGN KEY (equipement_id) REFERENCES equipement (id)');
        $this->addSql('ALTER TABLE notification ADD CONSTRAINT FK_BF5476CAA4F84F6E FOREIGN KEY (destinataire_id) REFERENCES `user` (id)');
        $this->addSql('ALTER TABLE notification ADD CONSTRAINT FK_BF5476CA8EAE3863 FOREIGN KEY (intervention_id) REFERENCES intervention (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE `user` ADD CONSTRAINT FK_8D93D649CCF9E01E FOREIGN KEY (departement_id) REFERENCES departement (id)');
        $this->addSql('ALTER TABLE `user` ADD CONSTRAINT FK_8D93D6492195E0F0 FOREIGN KEY (specialite_id) REFERENCES categorie (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE commentaire DROP FOREIGN KEY FK_67F068BC8EAE3863');
        $this->addSql('ALTER TABLE commentaire DROP FOREIGN KEY FK_67F068BC60BB6FE6');
        $this->addSql('ALTER TABLE equipement DROP FOREIGN KEY FK_B8B4C6F3CCF9E01E');
        $this->addSql('ALTER TABLE evaluation DROP FOREIGN KEY FK_1323A5758EAE3863');
        $this->addSql('ALTER TABLE historique_statut DROP FOREIGN KEY FK_2C2650E38EAE3863');
        $this->addSql('ALTER TABLE historique_statut DROP FOREIGN KEY FK_2C2650E3A76ED395');
        $this->addSql('ALTER TABLE intervention DROP FOREIGN KEY FK_D11814AB95A6EE59');
        $this->addSql('ALTER TABLE intervention DROP FOREIGN KEY FK_D11814ABAB9A1716');
        $this->addSql('ALTER TABLE intervention DROP FOREIGN KEY FK_D11814ABBCF5E72D');
        $this->addSql('ALTER TABLE intervention DROP FOREIGN KEY FK_D11814AB806F0F5C');
        $this->addSql('ALTER TABLE notification DROP FOREIGN KEY FK_BF5476CAA4F84F6E');
        $this->addSql('ALTER TABLE notification DROP FOREIGN KEY FK_BF5476CA8EAE3863');
        $this->addSql('ALTER TABLE `user` DROP FOREIGN KEY FK_8D93D649CCF9E01E');
        $this->addSql('ALTER TABLE `user` DROP FOREIGN KEY FK_8D93D6492195E0F0');
        $this->addSql('DROP TABLE categorie');
        $this->addSql('DROP TABLE commentaire');
        $this->addSql('DROP TABLE departement');
        $this->addSql('DROP TABLE equipement');
        $this->addSql('DROP TABLE evaluation');
        $this->addSql('DROP TABLE historique_statut');
        $this->addSql('DROP TABLE intervention');
        $this->addSql('DROP TABLE notification');
        $this->addSql('DROP TABLE `user`');
    }
}
