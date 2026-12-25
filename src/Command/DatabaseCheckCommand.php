<?php
namespace App\Command;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:check-data', description: 'Read-only entity counts and relationship checks')]
final class DatabaseCheckCommand extends Command
{
    public function __construct(private EntityManagerInterface $em) { parent::__construct(); }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $db = $this->em->getConnection();
        $io->title('Intervenio / '.$db->getDatabase());
        $tables = [];
        $relations = 0;
        $schema = $db->createSchemaManager();
        foreach ($this->em->getMetadataFactory()->getAllMetadata() as $meta) {
            $name = $meta->getTableName();
            $keys = $schema->listTableForeignKeys($name);
            $relations += count($keys);
            $tables[] = [$name, $this->em->getRepository($meta->getName())->count([]), count($keys)];
        }
        sort($tables);
        $io->table(['Table','Rows','Foreign keys'], $tables);
        if (count($tables)!==13 || $relations!==17) {
            $io->error('Expected 13 business tables and 17 foreign keys.');
            return self::FAILURE;
        }
        $rows = $db->fetchAllNumeric('SELECT i.id, i.statut, c.nom, t.matricule, f.numero, f.montant_ttc
            FROM intervention i JOIN categorie_intervention c ON c.id=i.categorie_id
            LEFT JOIN technicien t ON t.id=i.technicien_id
            LEFT JOIN facture f ON f.intervention_id=i.id ORDER BY i.id DESC LIMIT 10');
        if ($rows) $io->table(['ID','Status','Category','Technician','Invoice','Total'], $rows);
        $io->success('13 business tables and 17 foreign keys.');
        return self::SUCCESS;
    }
}
