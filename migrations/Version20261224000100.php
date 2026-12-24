<?php
declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Spécialités, indisponibilités et planification des techniciens';
    }

    public function isTransactional(): bool { return false; }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\AbstractMySQLPlatform,
            'MySQL ou MariaDB requis.'
        );

        $this->addSql('CREATE TABLE specialite (
            id INT AUTO_INCREMENT NOT NULL,
            nom VARCHAR(255) NOT NULL,
            description LONGTEXT DEFAULT NULL,
            active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL,
            updated_at DATETIME DEFAULT NULL,
            archived_at DATETIME DEFAULT NULL,
            UNIQUE INDEX UNIQ_E7D6FCC16C6E55B5 (nom),
            INDEX IDX_SPECIALITE_STATE (active, archived_at),
            PRIMARY KEY(id)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE=InnoDB');

        $this->addSql('CREATE TABLE technicien_specialite (
            technicien_id INT NOT NULL,
            specialite_id INT NOT NULL,
            INDEX IDX_DD68F90213457256 (technicien_id),
            INDEX IDX_DD68F9022195E0F0 (specialite_id),
            PRIMARY KEY(technicien_id, specialite_id),
            CONSTRAINT FK_DD68F90213457256 FOREIGN KEY (technicien_id) REFERENCES technicien (id),
            CONSTRAINT FK_DD68F9022195E0F0 FOREIGN KEY (specialite_id) REFERENCES specialite (id)
        ) DEFAULT CHARACTER SET utf8mb4 ENGINE=InnoDB');

        $this->addSql('CREATE TABLE categorie_intervention_specialite (
            categorie_id INT NOT NULL,
            specialite_id INT NOT NULL,
            INDEX IDX_9390CB0BBCF5E72D (categorie_id),
            INDEX IDX_9390CB0B2195E0F0 (specialite_id),
            PRIMARY KEY(categorie_id, specialite_id),
            CONSTRAINT FK_9390CB0BBCF5E72D FOREIGN KEY (categorie_id) REFERENCES categorie_intervention (id),
            CONSTRAINT FK_9390CB0B2195E0F0 FOREIGN KEY (specialite_id) REFERENCES specialite (id)
        ) DEFAULT CHARACTER SET utf8mb4 ENGINE=InnoDB');

        $this->addSql('CREATE TABLE indisponibilite (
            id INT AUTO_INCREMENT NOT NULL,
            technicien_id INT NOT NULL,
            date_debut DATETIME NOT NULL,
            date_fin DATETIME NOT NULL,
            motif VARCHAR(20) NOT NULL,
            observation VARCHAR(500) DEFAULT NULL,
            statut VARCHAR(16) NOT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME DEFAULT NULL,
            created_by INT NOT NULL,
            INDEX IDX_INDISPO_TECH_DATES (technicien_id, statut, date_debut, date_fin),
            INDEX IDX_8717036FDE12AB56 (created_by),
            PRIMARY KEY(id),
            CONSTRAINT FK_INDISPO_TECH FOREIGN KEY (technicien_id) REFERENCES technicien (id) ON DELETE RESTRICT,
            CONSTRAINT FK_INDISPO_CREATOR FOREIGN KEY (created_by) REFERENCES app_user (id) ON DELETE RESTRICT
        ) DEFAULT CHARACTER SET utf8mb4 ENGINE=InnoDB');

        $this->addSql('ALTER TABLE categorie_intervention
            ADD created_at DATETIME DEFAULT NULL,
            ADD updated_at DATETIME DEFAULT NULL,
            ADD archived_at DATETIME DEFAULT NULL,
            ADD INDEX IDX_CATEGORIE_STATE (active, archived_at)');
        $this->addSql('ALTER TABLE intervention
            ADD date_fin_planifiee DATETIME DEFAULT NULL,
            ADD INDEX IDX_INTERVENTION_TECH_PLANNING (technicien_id, statut, date_planifiee, date_fin_planifiee)');

        $this->addSql("INSERT IGNORE INTO specialite (nom, created_at)
            SELECT DISTINCT TRIM(specialite), NOW()
            FROM technicien
            WHERE specialite IS NOT NULL AND TRIM(specialite) <> ''");
        $this->addSql('INSERT IGNORE INTO technicien_specialite (technicien_id, specialite_id)
            SELECT t.id, s.id
            FROM technicien t
            INNER JOIN specialite s ON BINARY LOWER(TRIM(t.specialite)) = BINARY LOWER(s.nom)
            WHERE t.specialite IS NOT NULL AND TRIM(t.specialite) <> ""');
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException(
            'Cette migration conserve les anciennes spécialités et les nouvelles associations. Aucune donnée ne sera supprimée automatiquement.'
        );
    }
}
