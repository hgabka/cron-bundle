<?php

namespace Hgabka\CronBundle\Command;

use DateTimeImmutable;
use Exception;
use Hgabka\CronBundle\Job\JobRegistry;
use Hgabka\CronBundle\Job\JobStateResolver;
use LogicException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\InvalidArgumentException;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'hgabka:cron:status', description: 'Lists the jobs: when they run, how the last run went')]
class StatusCommand extends Command
{
    use MissingTablesTrait;

    public function __construct(
        private readonly JobStateResolver $states,
        private readonly JobRegistry $registry,
    ) {
        parent::__construct();
    }

    /**
     * @throws InvalidArgumentException
     */
    protected function configure(): void
    {
        $this->addOption('problems', null, InputOption::VALUE_NONE, 'Exit code 1 when a job failed or is overdue (for a monitoring script)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        return $this->guardTables($io, fn (): int => $this->work($input, $io));
    }

    /**
     * @throws InvalidArgumentException
     * @throws Exception
     * @throws LogicException
     */
    private function work(InputInterface $input, SymfonyStyle $io): int
    {
        $rows = [];
        $problem = false;

        foreach ($this->states->states(new DateTimeImmutable()) as $state) {
            $problem = $problem || $state->status->isProblem();
            $last = $state->lastRun;
            $rows[] = [
                $state->definition->name,
                $state->definition->schedule,
                $state->status->value,
                null === $last ? '-' : $last->getStartedAt()->format('Y-m-d H:i') . ' (' . $last->getStatus() . ')',
                $state->enabled && $state->available ? $state->nextRun->format('Y-m-d H:i') : '-',
            ];
        }

        foreach ($this->registry->unmatchedExclusions() as $name) {
            $io->warning(sprintf('hgabka_cron.exclude lists "%s", which is no job (a typo, or the bundle of the job is not installed).', $name));
        }

        if ([] === $rows) {
            $io->note('No jobs: no command is marked with #[AsCronJob] and the configuration has none.');

            return Command::SUCCESS;
        }

        $io->table(['Job', 'Schedule', 'Status', 'Last run', 'Next run'], $rows);

        return $problem && $input->getOption('problems') ? Command::FAILURE : Command::SUCCESS;
    }
}
