<?php

namespace Hgabka\CronBundle\Alert;

use DateTimeImmutable;
use Hgabka\CronBundle\Entity\CronRun;
use Hgabka\CronBundle\Job\JobState;
use Hgabka\CronBundle\Job\JobStatus;
use Hgabka\CronBundle\Repository\AlertStoreInterface;
use Hgabka\CronBundle\Schedule\DueCalculator;
use Throwable;

use function in_array;

/**
 * Tells the operators when a job goes wrong, once: when the trouble begins, not every minute while it lasts. The job
 * is forgotten when it is well again, so the next trouble is told again. A run that was released by hand is not a
 * trouble (somebody has seen it).
 */
class AlertChecker
{
    /**
     * @param list<string> $exclude names of the jobs that are not told about
     */
    public function __construct(
        private readonly AlertStoreInterface $store,
        private readonly JobAlertNotifierInterface $notifier,
        private readonly DueCalculator $due,
        private readonly bool $enabled = true,
        private readonly array $exclude = [],
    ) {
    }

    /**
     * @param array<string, JobState>     $states
     * @param null|callable(string): void $log
     *
     * @return list<JobAlert> the notices sent in this round
     */
    public function check(array $states, DateTimeImmutable $now, ?callable $log = null): array
    {
        if (!$this->enabled) {
            return [];
        }

        $told = $this->store->kinds();
        $sent = [];

        foreach ($states as $name => $state) {
            if (in_array($name, $this->exclude, true)) {
                continue;
            }

            $alert = $this->alertFor($state, $now);
            if (null === $alert) {
                // well again (or off): the next trouble is news. While it runs or waits, nothing is known yet.
                if (isset($told[$name]) && in_array($state->status, [JobStatus::Ok, JobStatus::Disabled, JobStatus::Unavailable], true)) {
                    $this->store->clear($name);
                }

                continue;
            }

            if (($told[$name] ?? null) === $alert->kind) {
                continue;
            }

            try {
                $this->notifier->notify($alert);
            } catch (Throwable $e) {
                // not marked: it is tried again in the next round
                if (null !== $log) {
                    $log(sprintf('the notice about %s could not be sent: %s', $name, $e->getMessage()));
                }

                continue;
            }

            $this->store->mark($name, $alert->kind, $now);
            $sent[] = $alert;
            if (null !== $log) {
                $log(sprintf('notice sent: %s', $alert->summary()));
            }
        }

        return $sent;
    }

    private function alertFor(JobState $state, DateTimeImmutable $now): ?JobAlert
    {
        if (JobStatus::Overdue === $state->status) {
            return new JobAlert($state->definition, JobAlert::OVERDUE, null, $this->due->previousSlot($state->definition, $now));
        }

        if (JobStatus::Failed === $state->status && null !== $state->lastRun
            && in_array($state->lastRun->getStatus(), [CronRun::STATUS_FAILED, CronRun::STATUS_TIMEOUT, CronRun::STATUS_CRASHED], true)) {
            return new JobAlert($state->definition, $state->lastRun->getStatus(), $state->lastRun);
        }

        return null;
    }
}
