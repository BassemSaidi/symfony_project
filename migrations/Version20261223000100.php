<?php
declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223000100 extends AbstractMigration
{
    public function getDescription(): string { return 'Départements et invitations temporaires'; }
    public function isTransactional(): bool { return false; }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user ADD departement VARCHAR(80) DEFAULT NULL');
        $this->addSql("UPDATE app_user SET departement='IT' WHERE JSON_CONTAINS(roles, '\"ROLE_TECHNICIEN\"')");
        $this->addSql("CREATE TABLE account_invitation (
            id INT AUTO_INCREMENT PRIMARY KEY,
            email VARCHAR(180) NOT NULL UNIQUE,
            profile_role VARCHAR(16) NOT NULL,
            department VARCHAR(80) NOT NULL,
            token_hash CHAR(64) DEFAULT NULL UNIQUE,
            invited_by INT NOT NULL,
            issued_at BIGINT NOT NULL,
            expires_at BIGINT NOT NULL,
            state VARCHAR(16) NOT NULL,
            delivery VARCHAR(16) NOT NULL,
            FOREIGN KEY (invited_by) REFERENCES app_user(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE account_invitation');
        $this->addSql('ALTER TABLE app_user DROP COLUMN departement');
    }
}
