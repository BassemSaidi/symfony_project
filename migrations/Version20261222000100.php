<?php
declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\{AbstractMySQLPlatform, SQLitePlatform};
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Comptes Intervenio avec adresse unique';
    }

    public function up(Schema $schema): void
    {
        $platform = $this->connection->getDatabasePlatform();
        $this->abortIf(!$platform instanceof AbstractMySQLPlatform && !$platform instanceof SQLitePlatform, 'SQLite ou MySQL/MariaDB requis.');
        $table = $schema->createTable('app_user');
        $table->addOption('engine', 'InnoDB');
        $table->addColumn('id', 'integer', ['autoincrement'=>true]);
        $table->setPrimaryKey(['id']);
        $table->addColumn('email', 'string', ['length'=>180]);
        $table->addUniqueIndex(['email']);
        $table->addColumn('password', 'string', ['length'=>255]);
        $table->addColumn('roles', 'json');
        $table->addColumn('actif', 'boolean');
        $table->addColumn('created_at', 'datetime_immutable');
        foreach (['nom'=>255, 'prenom'=>255, 'telephone'=>32] as $name=>$length) {
            $table->addColumn($name, 'string', ['length'=>$length, 'notnull'=>false]);
        }
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('app_user');
    }
}
