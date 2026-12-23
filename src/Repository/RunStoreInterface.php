<?php

namespace Hgabka\CronBundle\Repository;

use DateTimeImmutable;
use Hgabka\CronBundle\Entity\CronRun;

/**
 * Where the runs of the jobs are kept.
 */
interface RunStoreInterface
{
    public function begin(CronRun $run): void;

    public function finish(CronRun $run, string $status, ?int $exitCode, ?string $output, DateTimeImmutable $at): void;

    /** a queued run became a running one (see CronRun::start) */
    public function started(CronRun $run, DateTimeImmutable $at): void;

    /**
     * The requests to run a job now, which no runner has taken yet.
     *
     * @return list<CronRun> the oldest first
     */
    public function queued(): array;

    /**
     * Closes the requests that were made before the time and are still waiting: the runner is not running (there is no
     * cron line), so nothing would start them, and a request that comes true hours later is a surprise.
     *
     * @return int the number of requests closed
     */
    public function closeStaleQueued(DateTimeImmutable $madeBefore, DateTimeImmutable $now): int;

    /** when a run of the job (by anybody) started last; a request that waits is not a run */
    public function lastStarted(string $job): ?DateTimeImmutable;

    /**
     * @param list<string> $jobs
     *
     * @return array<string, CronRun> the last run of each of the jobs that has one, by the name of the job
     */
    public function lastRuns(array $jobs): array;

    /** a run of the job that has not finished */
    public function running(string $job): ?CronRun;

    /**
     * @return list<CronRun> the newest first
     */
    public function history(string $job, int $limit = 50): array;

    /**
     * Closes the runs that were started before the time and have not finished: their process is gone (killed, the
     * server restarted), so they are "crashed".
     *
     * @return int the number of runs closed
     */
    public function closeStale(DateTimeImmutable $startedBefore, DateTimeImmutable $now): int;

    /**
     * Closes the runs of the job that are "running" (and its requests that wait), by hand: they are stuck (their process is gone and the time for
     * closeStale has not come). The process is not touched: if it is alive, its lock still keeps the job from starting.
     *
     * @return int the number of runs closed
     */
    public function release(string $job, DateTimeImmutable $now): int;

    /**
     * Removes the finished runs that were started before the time, the successful ones before their own time if it is
     * later. The last run and the last successful run of every job stay, however old: without them a job that runs
     * rarely would look as if it had never run.
     *
     * @return int the number of runs removed
     */
    public function prune(DateTimeImmutable $before, ?DateTimeImmutable $successBefore = null): int;
}
