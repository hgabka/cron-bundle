<?php

namespace Hgabka\CronBundle\Job;

use DateTimeImmutable;
use Exception;
use Hgabka\CronBundle\Entity\CronRun;
use Hgabka\CronBundle\Repository\JobSettingStoreInterface;
use Hgabka\CronBundle\Repository\RunStoreInterface;
use Hgabka\CronBundle\Schedule\DueCalculator;
use LogicException;

use function array_key_exists;

/**
 * What state the jobs are in: whether they are on (the admin wins over the configuration, that over the mark of the
 * command), what the last run was, whether one is going on, whether one is missing.
 */
readonly class JobStateResolver
{
    public function __construct(
        private JobRegistry $registry,
        private RunStoreInterface $runs,
        private JobSettingStoreInterface $settings,
        private DueCalculator $due,
    ) {
    }

    /**
     * @throws Exception
     * @throws LogicException
     *
     * @return array<string, JobState> by the name of the job
     */
    public function states(DateTimeImmutable $now): array
    {
        $jobs = $this->registry->all();
        $overrides = $this->settings->overrides();
        $lastRuns = $this->runs->lastRuns(array_keys($jobs));
        $queued = array_flip(array_map(static fn (CronRun $run): string => $run->getJob(), $this->runs->queued()));

        $states = [];
        foreach ($jobs as $name => $job) {
            $enabled = $overrides[$name] ?? $job->enabled;
            $last = $lastRuns[$name] ?? null;
            $running = $last?->isRunning() ? $last : $this->runs->running($name);

            $states[$name] = new JobState(
                $job,
                $enabled,
                array_key_exists($name, $overrides),
                $job->isAvailable(),
                $last,
                $running,
                $this->status($job, $enabled, $last, $running, $now, isset($queued[$name])),
                $this->due->nextSlot($job, $now),
                isset($queued[$name]),
            );
        }

        return $states;
    }

    public function enabled(JobDefinition $job): bool
    {
        return $this->settings->overrides()[$job->name] ?? $job->enabled;
    }

    /**
     * @throws Exception
     */
    private function status(JobDefinition $job, bool $enabled, ?CronRun $last, ?CronRun $running, DateTimeImmutable $now, bool $queued): JobStatus
    {
        return match (true) {
            !$job->isAvailable() => JobStatus::Unavailable,
            !$enabled => JobStatus::Disabled,
            null !== $running => JobStatus::Running,
            $queued => JobStatus::Queued,
            null === $last => JobStatus::Never,
            // the last run that finished decides, unless the job has missed its time since
            CronRun::STATUS_OK !== $last->getStatus() => JobStatus::Failed,
            $this->due->isOverdue($job, $last->getStartedAt(), $now) => JobStatus::Overdue,
            default => JobStatus::Ok,
        };
    }
}
