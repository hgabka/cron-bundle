<?php

namespace Hgabka\CronBundle\Command;

use Doctrine\DBAL\Exception\TableNotFoundException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The tables of the bundle are made by a migration: until it has run, the commands say so instead of a stack trace of
 * the database.
 */
trait MissingTablesTrait
{
    /**
     * @param callable(): int $run
     */
    private function guardTables(SymfonyStyle $io, callable $run): int
    {
        try {
            return $run();
        } catch (TableNotFoundException) {
            $io->error([
                'The tables of the cron bundle are missing (hg_cron_run, hg_cron_job_setting, hg_cron_job_alert).',
                'Make and run the migration: bin/console doctrine:migrations:diff, then doctrine:migrations:migrate.',
            ]);

            return Command::FAILURE;
        }
    }
}
