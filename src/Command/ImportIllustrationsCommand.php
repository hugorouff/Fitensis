<?php

declare(strict_types=1);
namespace App\Command;

use App\Service\{ExerciseDemonstrations, GymStore};
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:exercices:importer-illustrations', description: 'Importe les illustrations JPG et MP4 versionnees dans PostgreSQL.')]
final class ImportIllustrationsCommand extends Command
{
    public function __construct(private readonly GymStore $store) { parent::__construct(); }
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (!$this->store->isPostgreSql() || $this->store->db()->fetchOne('SELECT current_database()') !== 'fitensis') {
            $output->writeln('<error>Base PostgreSQL fitensis requise.</error>');
            return Command::FAILURE;
        }
        $db = $this->store->db();
        $db->transactional(static function ($db): void { ExerciseDemonstrations::import($db); });
        $output->writeln('<info>Illustrations importees. Les medias existants sont conserves.</info>');
        return Command::SUCCESS;
    }
}
