<?php

namespace Hgabka\CronBundle\Run;

use DateMalformedStringException;
use DateTimeImmutable;
use Exception;
use Hgabka\CronBundle\Alert\AlertChecker;
use Hgabka\CronBundle\Entity\CronRun;
use Hgabka\CronBundle\Job\JobDefinition;
use Hgabka\CronBundle\Job\JobStateResolver;
use Hgabka\CronBundle\Repository\RunStoreInterface;
use Hgabka\CronBundle\Schedule\DueCalculator;
use Symfony\Component\Lock\Exception\LockAcquiringException;
use Symfony\Component\Lock\Exception\LockConflictedException;
use Symfony\Component\Lock\Exception\LockReleasingException;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\LockInterface;
use Symfony\Component\Process\Exception\LogicException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Exception\RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Starts the jobs that are due, in processes of their own and side by side, records them, and waits for them. A job
 * that is running is not started again (a lock per job), so the runner of the next minute can start while a slow job
 * of an earlier one is still going.
 */
readonly class JobRunner
{
    /** how long a request to run a job now may wait for the runner */
    public const int REQUEST_LIFETIME = 1800;

    public function __construct(
        private JobStateResolver $states,
        private RunStoreInterface $runs,
        private DueCalculator $due,
        private ProcessFactory $processes,
        private LockFactory $locks,
        private int $outputLimit = 8192,
        private int $retentionDays = 30,
        private ?AlertChecker $alerts = null,
        private int $successRetentionDays = 2,
    ) {
    }

    /**
     * Housekeeping, then every job that is due.
     *
     * @param null|callable(string): void $log
     *
     * @throws DateMalformedStringException
     * @throws LockAcquiringException
     * @throws LockConflictedException
     * @throws LockReleasingException
     * @throws RuntimeException
     * @throws Exception
     * @throws LogicException
     *
     * @return list<RunResult>
     */
    public function runDue(DateTimeImmutable $now, ?callable $log = null): array
    {
        $this->housekeeping($now);

        $states = $this->states->states($now);

        // what was asked for in the admin first
        $started = [];
        foreach ($this->runs->queued() as $request) {
            $state = $states[$request->getJob()] ?? null;
            if (null === $state || !$state->available) {
                // the job is gone (the mark or the configuration was removed) or it cannot run here
                $this->runs->finish($request, CronRun::STATUS_FAILED, null, 'The job does not exist or is not available.', $now);

                continue;
            }
            // a request for a job that may not be run by hand (it was allowed when the request was made)
            if (!$state->definition->manual) {
                $this->runs->finish($request, CronRun::STATUS_RELEASED, null, 'The job may not be run by hand.', $now);

                continue;
            }
            // a request for a job that is running waits for it to end
            if (null !== $state->running) {
                continue;
            }

            $entry = $this->start($state->definition, CronRun::BY_HAND, $log, $request);
            if (null !== $entry) {
                $started[] = $entry;
            }
        }

        foreach ($states as $state) {
            $job = $state->definition;
            if (!$state->enabled || !$state->available || null !== $state->running) {
                continue;
            }
            if (!$this->due->isDue($job, $this->runs->lastStarted($job->name), $now)) {
                continue;
            }

            $entry = $this->start($job, CronRun::BY_SCHEDULE, $log);
            if (null !== $entry) {
                $started[] = $entry;
            }
        }

        $results = $this->wait($started, $log);

        // what went wrong in this round (and before it, e.g. in a run of the crontab) is told once
        $this->alerts?->check($this->states->states($now), $now, $log);

        return $results;
    }

    /**
     * One job now, whatever its schedule (and whether it is on): by hand. A request of the admin that is waiting
     * for the runner is answered by this run, so the job does not run once more in the next round.
     *
     * @param null|callable(string): void $log
     *
     * @throws LockAcquiringException
     * @throws LockConflictedException
     * @throws LockReleasingException
     * @throws RuntimeException
     * @throws LogicException
     *
     * @return null|RunResult null when the job is running already
     */
    public function runJob(JobDefinition $job, ?callable $log = null): ?RunResult
    {
        $request = null;
        foreach ($this->runs->queued() as $queued) {
            if ($queued->getJob() === $job->name) {
                $request = $queued;

                break;
            }
        }

        $entry = $this->start($job, CronRun::BY_HAND, $log, $request);

        return null === $entry ? null : ($this->wait([$entry], $log)[0] ?? null);
    }

    /**
     * @throws DateMalformedStringException
     * @throws Exception
     */
    private function housekeeping(DateTimeImmutable $now): void
    {
        $longest = 0;
        foreach ($this->states->states($now) as $state) {
            $longest = max($longest, $state->definition->timeout);
        }
        // a run that has been "running" much longer than a job may take is not running: its process is gone
        $this->runs->closeStale($now->modify(sprintf('-%d seconds', $longest + 300)), $now);
        // nobody takes a request when the runner is not run: it does not come true hours later
        $this->runs->closeStaleQueued($now->modify(sprintf('-%d seconds', self::REQUEST_LIFETIME)), $now);

        // once an hour
        if ('17' === $now->format('i')) {
            $this->runs->prune(
                $now->modify(sprintf('-%d days', $this->retentionDays)),
                $now->modify(sprintf('-%d days', $this->successRetentionDays))
            );
        }
    }

    /**
     * @param null|callable(string): void $log
     *
     * @throws LockAcquiringException
     * @throws LockConflictedException
     * @throws LockReleasingException
     * @throws RuntimeException
     * @throws LogicException
     *
     * @return null|array{JobDefinition, CronRun, Process, LockInterface, OutputTail}
     */
    private function start(JobDefinition $job, string $startedBy, ?callable $log, ?CronRun $request = null): ?array
    {
        $lock = $this->locks->createLock('hgabka_cron.' . $job->name, (float) $job->timeout + 60);
        if (!$lock->acquire()) {
            return null;
        }

        // the lock is of the runner's own processes: a run that the crontab or somebody at the terminal started is only
        // in the records, and a job is not started on top of it either
        if (null !== $this->runs->running($job->name)) {
            $lock->release();

            return null;
        }

        if (null !== $request) {
            // the request becomes the run, it does not make another record
            $run = $request;
            $this->runs->started($run, new DateTimeImmutable());
        } else {
            $run = new CronRun($job->name, $job->commandLine(), $startedBy, new DateTimeImmutable());
            $this->runs->begin($run);
        }

        $tail = new OutputTail($this->outputLimit);
        $process = $this->processes->create($job, (int) $run->getId());
        $process->start(static function (string $type, string $buffer) use ($tail): void {
            $tail->append($buffer);
        });
        $run->setPid($process->getPid());

        if (null !== $log) {
            $log(sprintf('started %s', $job->name));
        }

        return [$job, $run, $process, $lock, $tail];
    }

    /**
     * @param list<array{JobDefinition, CronRun, Process, LockInterface, OutputTail}> $started
     * @param null|callable(string): void                                             $log
     *
     * @throws LockReleasingException
     *
     * @return list<RunResult>
     */
    private function wait(array $started, ?callable $log): array
    {
        $results = [];
        $running = $started;

        while ([] !== $running) {
            foreach ($running as $key => [$job, $run, $process, $lock, $tail]) {
                $status = null;

                try {
                    $process->checkTimeout();
                } catch (ProcessTimedOutException) {
                    $process->stop(5);
                    $status = CronRun::STATUS_TIMEOUT;
                }

                if (null === $status && $process->isRunning()) {
                    continue;
                }

                $exitCode = $process->getExitCode();
                $status ??= 0 === $exitCode ? CronRun::STATUS_OK : CronRun::STATUS_FAILED;
                $this->runs->finish($run, $status, $exitCode, $tail->get(), new DateTimeImmutable());
                $lock->release();
                unset($running[$key]);

                $results[] = new RunResult($job, $run);
                if (null !== $log && CronRun::STATUS_OK !== $status) {
                    $log(sprintf('%s %s (exit code %s)', CronRun::STATUS_TIMEOUT === $status ? 'TIMED OUT' : 'FAILED', $job->name, $exitCode ?? '-'));
                }
            }

            if ([] !== $running) {
                usleep(100_000);
            }
        }

        return $results;
    }
}
