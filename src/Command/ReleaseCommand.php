<?php

namespace Hgabka\CronBundle\Command;

use DateTimeImmutable;
use Hgabka\CronBundle\Job\JobRegistry;
use Hgabka\CronBundle\Repository\RunStoreInterface;
use LogicException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\InvalidArgumentException;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'hgabka:cron:release', description: 'Closes the runs of a job that are stuck as "running" (their process is gone), so the job can start again')]
class ReleaseCommand extends Command
{
    use MissingTablesTrait;

    public function __construct(
        private readonly JobRegistry $registry,
        private readonly RunStoreInterface $runs,
    ) {
        parent::__construct();
    }

    /**
     * @throws InvalidArgumentException
     */
    protected function configure(): void
    {
        $this->addArgument('job', InputArgument::REQUIRED, 'The name of the job (see hgabka:cron:status)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        return $this->guardTables($io, fn (): int => $this->work($input, $io));
    }

    /**
     * @throws InvalidArgumentException
     * @throws LogicException
     */
    private function work(InputInterface $input, SymfonyStyle $io): int
    {
        $name = (string) $input->getArgument('job');
        if (null === $this->registry->get($name)) {
            $io->error(sprintf('There is no job "%s". See hgabka:cron:status.', $name));

            return Command::INVALID;
        }

        $closed = $this->runs->release($name, new DateTimeImmutable());
        $io->success(0 === $closed ? sprintf('"%s" has no run that is "running".', $name) : sprintf('%d run(s) of "%s" closed.', $closed, $name));
        if ($closed > 0) {
            $io->note('The process itself is not stopped: if it is alive, it still holds the lock of the job, and the job does not start until it ends.');
        }

        return Command::SUCCESS;
    }
}
