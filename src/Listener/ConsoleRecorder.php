<?php

namespace Hgabka\CronBundle\Listener;

use DateTimeImmutable;
use Hgabka\CronBundle\Entity\CronRun;
use Hgabka\CronBundle\Job\JobRegistry;
use Hgabka\CronBundle\Repository\RunStoreInterface;
use Hgabka\CronBundle\Run\ProcessFactory;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Event\ConsoleCommandEvent;
use Symfony\Component\Console\Event\ConsoleTerminateEvent;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Throwable;
use WeakMap;

/**
 * Records the runs of the jobs that something else started: the crontab of the project, somebody at the terminal.
 * (The runs of the runner are recorded by the runner.) Only the status and the exit code are known: the output is
 * not seen from here.
 */
class ConsoleRecorder
{
    /** @var null|WeakMap<Command, CronRun> */
    private ?WeakMap $runs = null;

    public function __construct(
        private readonly JobRegistry $registry,
        private readonly RunStoreInterface $store,
    ) {
    }

    #[AsEventListener(event: ConsoleCommandEvent::class)]
    public function onCommand(ConsoleCommandEvent $event): void
    {
        $command = $event->getCommand();
        // not a command of the runner's own process, not a command of this bundle
        if (null === $command || false !== getenv(ProcessFactory::RUN_ENV) || str_starts_with((string) $command->getName(), 'hgabka:cron:')) {
            return;
        }

        try {
            $input = $event->getInput();
            $tokens = $input instanceof ArgvInput ? $input->getRawTokens() : [];
            $job = $this->registry->match((string) $command->getName(), $tokens);
            if (null === $job) {
                return;
            }

            $run = new CronRun($job->name, $job->commandLine(), CronRun::BY_OTHER, new DateTimeImmutable(), getmypid() ?: null);
            $this->store->begin($run);
            $this->runs ??= new WeakMap();
            $this->runs[$command] = $run;
        } catch (Throwable) {
            // the recording must not break the command (the table is not created yet, the database is down)
        }
    }

    #[AsEventListener(event: ConsoleTerminateEvent::class)]
    public function onTerminate(ConsoleTerminateEvent $event): void
    {
        $run = $this->runs[$event->getCommand()] ?? null;
        if (null === $run) {
            return;
        }

        try {
            $code = $event->getExitCode();
            $this->store->finish($run, Command::SUCCESS === $code ? CronRun::STATUS_OK : CronRun::STATUS_FAILED, $code, null, new DateTimeImmutable());
        } catch (Throwable) {
        }
    }
}
