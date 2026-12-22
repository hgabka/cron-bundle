<?php

namespace Hgabka\CronBundle\Schedule;

use Cron\CronExpression;
use DateInvalidTimeZoneException;
use DateTime;
use DateTimeImmutable;
use DateTimeZone;
use Exception;
use Hgabka\CronBundle\Job\JobDefinition;
use InvalidArgumentException;

/**
 * When a job is due. The runner is started every minute: a job is due when its last scheduled time (its "slot")
 * has come and the job has not started since then, so a job that was started by the crontab of the project at the
 * slot is not started a second time, and one that was missed (a server that was down) is caught up, once.
 */
readonly class DueCalculator
{
    /** a job that never ran starts only in the minutes of its slot (not when the bundle is installed in the middle of the week) */
    public const int FIRST_RUN_WINDOW = 120;

    /** after this many seconds a slot that was not run is "overdue" in the admin */
    public const int OVERDUE_AFTER = 300;

    /**
     * @param null|string $timezone the time zone the schedules are written in ("Europe/Budapest"); null: the one of
     *                              the time the calculator is asked about, which is the default time zone of PHP
     *
     * @throws DateInvalidTimeZoneException
     */
    public function __construct(private ?string $timezone = null)
    {
        if (null !== $timezone) {
            // an unknown name is an error now, not a wrong time later
            new DateTimeZone($timezone);
        }
    }

    /**
     * the latest scheduled time that is not after $now (in the time zone of $now)
     *
     * @throws Exception
     * @throws InvalidArgumentException
     */
    public function previousSlot(JobDefinition $job, DateTimeImmutable $now): DateTimeImmutable
    {
        return $this->inTheZoneOf($now, new CronExpression($job->schedule)->getPreviousRunDate($now, 0, true, $this->timezone));
    }

    /**
     * the first scheduled time after $now (in the time zone of $now)
     *
     * @throws Exception
     * @throws InvalidArgumentException
     */
    public function nextSlot(JobDefinition $job, DateTimeImmutable $now): DateTimeImmutable
    {
        return $this->inTheZoneOf($now, new CronExpression($job->schedule)->getNextRunDate($now, 0, false, $this->timezone));
    }

    /**
     * @throws Exception
     */
    public function isDue(JobDefinition $job, ?DateTimeImmutable $lastStarted, DateTimeImmutable $now): bool
    {
        $slot = $this->previousSlot($job, $now);

        if (null === $lastStarted) {
            return $now->getTimestamp() - $slot->getTimestamp() < self::FIRST_RUN_WINDOW;
        }

        return $lastStarted < $slot;
    }

    /**
     * the job missed its slot and it is long past
     *
     * @throws Exception
     */
    public function isOverdue(JobDefinition $job, ?DateTimeImmutable $lastStarted, DateTimeImmutable $now): bool
    {
        if (null === $lastStarted) {
            return false;
        }

        $slot = $this->previousSlot($job, $now);

        return $lastStarted < $slot && $now->getTimestamp() - $slot->getTimestamp() > self::OVERDUE_AFTER;
    }

    /**
     * The schedule is read in the configured time zone, but the times are shown (and kept in the database) in the zone
     * of the application, like the times of the runs: the same moment, the same zone.
     */
    private function inTheZoneOf(DateTimeImmutable $now, DateTime $slot): DateTimeImmutable
    {
        return DateTimeImmutable::createFromMutable($slot)->setTimezone($now->getTimezone());
    }
}
