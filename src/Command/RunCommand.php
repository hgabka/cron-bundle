<?php

namespace Hgabka\CronBundle\Command;

use DateMalformedStringException;
use DateTimeImmutable;
use Exception;
use Hgabka\CronBundle\Job\JobRegistry;
use Hgabka\CronBundle\Run\JobRunner;
use LogicException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\InvalidArgumentException;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Lock\Exception\LockAcquiringException;
use Symfony\Component\Lock\Exception\LockConflictedException;
use Symfony\Component\Lock\Exception\LockReleasingException;
use Symfony\Component\Process\Exception\RuntimeException;

#[AsCommand(name: 'hgabka:cron:run', description: 'Runs the jobs that are due; this is the one line the crontab of the project needs: * * * * * bin/console hgabka:cron:run')]
class RunCommand extends Command
{
    use MissingTablesTrait;

    public function __construct(
        private readonly JobRunner $runner,
        private readonly JobRegistry $registry,
    ) {
        parent::__construct();
    }

    /**
     * @throws InvalidArgumentException
     */
    protected function configure(): void
    {
        $this->addOption('job', null, InputOption::VALUE_REQUIRED, 'Runs this one job now, whatever its schedule (and whether it is on)');
        $this->addOption('force', null, InputOption::VALUE_NONE, 'With --job: also a job that may not be run by hand');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        return $this->guardTables($io, fn (): int => $this->work($input, $output, $io));
    }

    /**
     * @throws InvalidArgumentException
     * @throws DateMalformedStringException
     * @throws LockAcquiringException
     * @throws LockConflictedException
     * @throws LockReleasingException
     * @throws LogicException
     * @throws RuntimeException
     * @throws Exception
     */
    private function work(InputInterface $input, OutputInterface $output, SymfonyStyle $io): int
    {
        $log = $output->isVerbose() ? static fn (string $message) => $io->writeln($message) : null;

        $name = $input->getOption('job');
        if (null !== $name) {
            $job = $this->registry->get((string) $name);
            if (null === $job) {
                $io->error(sprintf('There is no job "%s". See hgabka:cron:status.', $name));

                return Command::INVALID;
            }
            if (!$job->manual && !$input->getOption('force')) {
                $io->error(sprintf('The job "%s" may not be run by hand. Run it with --force if you must.', $name));

                return Command::FAILURE;
            }
            if (!$job->isAvailable()) {
                $io->error(sprintf('The job "%s" needs %s, which is not installed.', $name, $job->requires));

                return Command::FAILURE;
            }

            $result = $this->runner->runJob($job, $log);
            if (null === $result) {
                $io->warning(sprintf('The job "%s" is running already.', $name));

                return Command::SUCCESS;
            }

            return $result->isOk() ? Command::SUCCESS : Command::FAILURE;
        }

        // a failed job is in the records and in the admin: the exit code of the runner is for the runner itself, so the
        // crontab does not mail about it every minute
        $this->runner->runDue(new DateTimeImmutable(), $log);

        return Command::SUCCESS;
    }
}
