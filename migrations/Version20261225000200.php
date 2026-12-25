<?php
declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261225000200 extends AbstractMigration
{
    public function getDescription(): string { return 'Historique des affectations et des interventions'; }
    public function isTransactional(): bool { return false; }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE intervention_event (
              id INT AUTO_INCREMENT PRIMARY KEY,
              intervention_id INT NOT NULL,
              actor_id INT NOT NULL,
              previous_id INT DEFAULT NULL,
              technician_id INT DEFAULT NULL,
              action VARCHAR(32) NOT NULL,
              old_status VARCHAR(32) NOT NULL,
              new_status VARCHAR(32) NOT NULL,
              created_at DATETIME NOT NULL,
              details LONGTEXT NOT NULL,
              FOREIGN KEY (intervention_id) REFERENCES intervention(id),
              FOREIGN KEY (actor_id) REFERENCES app_user(id),
              FOREIGN KEY (previous_id) REFERENCES technicien(id),
              FOREIGN KEY (technician_id) REFERENCES technicien(id)
            ) DEFAULT CHARACTER SET utf8mb4 ENGINE=InnoDB
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((bool)$this->connection->fetchOne('SELECT 1 FROM intervention_event LIMIT 1'),'Historique non vide.');
        $this->addSql('DROP TABLE intervention_event');
    }
}
