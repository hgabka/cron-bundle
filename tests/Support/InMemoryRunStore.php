<?php

namespace Hgabka\CronBundle\Tests\Support;

use DateTimeImmutable;
use Hgabka\CronBundle\Entity\CronRun;
use Hgabka\CronBundle\Repository\RunStoreInterface;
use ReflectionProperty;

use function array_slice;
use function count;
use function in_array;

/**
 * The runs in an array, for the tests that do not need a database (the Doctrine one is tried in a project).
 */
class InMemoryRunStore implements RunStoreInterface
{
    /** @var list<CronRun> */
    public array $runs = [];

    private int $nextId = 1;

    public function begin(CronRun $run): void
    {
        new ReflectionProperty($run, 'id')->setValue($run, $this->nextId++);
        $this->runs[] = $run;
    }

    public function finish(CronRun $run, string $status, ?int $exitCode, ?string $output, DateTimeImmutable $at): void
    {
        $run->finish($status, $exitCode, $output, $at);
    }

    public function started(CronRun $run, DateTimeImmutable $at): void
    {
        $run->start($at);
    }

    public function queued(): array
    {
        return array_values(array_filter($this->runs, static fn (CronRun $run): bool => $run->isQueued()));
    }

    public function closeStaleQueued(DateTimeImmutable $madeBefore, DateTimeImmutable $now): int
    {
        $closed = 0;
        foreach ($this->queued() as $run) {
            if ($run->getStartedAt() < $madeBefore) {
                $run->finish(CronRun::STATUS_RELEASED, null, null, $now);
                ++$closed;
            }
        }

        return $closed;
    }

    public function lastStarted(string $job): ?DateTimeImmutable
    {
        $last = null;
        foreach ($this->runs as $run) {
            if ($run->getJob() === $job && !$run->isQueued() && (null === $last || $run->getStartedAt() > $last)) {
                $last = $run->getStartedAt();
            }
        }

        return $last;
    }

    public function lastRuns(array $jobs): array
    {
        $byJob = [];
        foreach ($this->runs as $run) {
            if (in_array($run->getJob(), $jobs, true) && !$run->isQueued()) {
                $byJob[$run->getJob()] = $run;
            }
        }

        return $byJob;
    }

    public function running(string $job): ?CronRun
    {
        foreach (array_reverse($this->runs) as $run) {
            if ($run->getJob() === $job && $run->isRunning()) {
                return $run;
            }
        }

        return null;
    }

    public function history(string $job, int $limit = 50): array
    {
        return array_slice(array_values(array_filter(array_reverse($this->runs), static fn (CronRun $run): bool => $run->getJob() === $job)), 0, $limit);
    }

    public function release(string $job, DateTimeImmutable $now): int
    {
        $closed = 0;
        foreach ($this->runs as $run) {
            if (($run->isRunning() || $run->isQueued()) && $run->getJob() === $job) {
                $run->finish(CronRun::STATUS_RELEASED, null, null, $now);
                ++$closed;
            }
        }

        return $closed;
    }

    public function closeStale(DateTimeImmutable $startedBefore, DateTimeImmutable $now): int
    {
        $closed = 0;
        foreach ($this->runs as $run) {
            if ($run->isRunning() && $run->getStartedAt() < $startedBefore) {
                $run->finish(CronRun::STATUS_CRASHED, null, null, $now);
                ++$closed;
            }
        }

        return $closed;
    }

    public function prune(DateTimeImmutable $before, ?DateTimeImmutable $successBefore = null): int
    {
        $successBefore = max($before, $successBefore ?? $before);
        $last = [];
        foreach ($this->runs as $run) {
            if (!$run->isQueued()) {
                $last['run ' . $run->getJob()] = $run;
            }
            if (CronRun::STATUS_OK === $run->getStatus()) {
                $last['ok ' . $run->getJob()] = $run;
            }
        }
        $kept = array_values(array_filter($this->runs, static fn (CronRun $run): bool => $run->isRunning()
            || in_array($run, $last, true)
            || $run->getStartedAt() >= (CronRun::STATUS_OK === $run->getStatus() ? $successBefore : $before)));
        $removed = count($this->runs) - count($kept);
        $this->runs = $kept;

        return $removed;
    }
}
