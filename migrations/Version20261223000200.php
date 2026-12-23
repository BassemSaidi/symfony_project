<?php
declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223000200 extends AbstractMigration
{
    public function getDescription(): string { return 'Archivage des comptes et révocation des sessions'; }
    public function isTransactional(): bool { return false; }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user ADD archived_at DATETIME DEFAULT NULL, ADD session_version INT DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('La suppression des dates d’archivage ferait perdre des données.');
    }
}
