<?php
declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261225000100 extends AbstractMigration
{
    public function getDescription(): string { return 'Coordonnées et photos privées des demandes client'; }
    public function isTransactional(): bool { return false; }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE client_demande (
                intervention_id INT NOT NULL,
                submission_key VARCHAR(64) NOT NULL,
                details LONGTEXT NOT NULL,
                PRIMARY KEY (intervention_id),
                UNIQUE INDEX uniq_demande_submission (submission_key),
                CONSTRAINT fk_demande_intervention FOREIGN KEY (intervention_id) REFERENCES intervention (id)
            ) DEFAULT CHARACTER SET utf8mb4 ENGINE=InnoDB
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((bool)$this->connection->fetchOne('SELECT 1 FROM client_demande LIMIT 1'), 'Des demandes existent. Retour arrière bloqué.');
        $this->addSql('DROP TABLE client_demande');
    }
}
