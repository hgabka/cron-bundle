<?php

namespace Hgabka\CronBundle\Schedule;

use Cron\CronExpression;
use DateTimeImmutable;
use Hgabka\CronBundle\Job\JobDefinition;

/**
 * When a job is due. The runner is started every minute: a job is due when its last scheduled time (its "slot")
 * has come and the job has not started since then, so a job that was started by the crontab of the project at the
 * slot is not started a second time, and one that was missed (a server that was down) is caught up, once.
 */
class DueCalculator
{
    /** a job that never ran starts only in the minutes of its slot (not when the bundle is installed in the middle of the week) */
    public const int FIRST_RUN_WINDOW = 120;

    /** after this many seconds a slot that was not run is "overdue" in the admin */
    public const int OVERDUE_AFTER = 300;

    /** the latest scheduled time that is not after $now */
    public function previousSlot(JobDefinition $job, DateTimeImmutable $now): DateTimeImmutable
    {
        return DateTimeImmutable::createFromMutable((new CronExpression($job->schedule))->getPreviousRunDate($now, 0, true));
    }

    /** the first scheduled time after $now */
    public function nextSlot(JobDefinition $job, DateTimeImmutable $now): DateTimeImmutable
    {
        return DateTimeImmutable::createFromMutable((new CronExpression($job->schedule))->getNextRunDate($now));
    }

    public function isDue(JobDefinition $job, ?DateTimeImmutable $lastStarted, DateTimeImmutable $now): bool
    {
        $slot = $this->previousSlot($job, $now);

        if (null === $lastStarted) {
            return $now->getTimestamp() - $slot->getTimestamp() < self::FIRST_RUN_WINDOW;
        }

        return $lastStarted < $slot;
    }

    /** the job missed its slot and it is long past */
    public function isOverdue(JobDefinition $job, ?DateTimeImmutable $lastStarted, DateTimeImmutable $now): bool
    {
        if (null === $lastStarted) {
            return false;
        }

        $slot = $this->previousSlot($job, $now);

        return $lastStarted < $slot && $now->getTimestamp() - $slot->getTimestamp() > self::OVERDUE_AFTER;
    }
}
