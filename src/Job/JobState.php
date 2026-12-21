<?php

namespace Hgabka\CronBundle\Job;

use DateTimeImmutable;
use Hgabka\CronBundle\Entity\CronRun;

/**
 * A job as the admin and the status command show it.
 */
final readonly class JobState
{
    public function __construct(
        public JobDefinition $definition,
        public bool $enabled,
        /** turned on or off in the admin (what the configuration says is not what runs) */
        public bool $overridden,
        public bool $available,
        public ?CronRun $lastRun,
        public ?CronRun $running,
        public JobStatus $status,
        public DateTimeImmutable $nextRun,
        /** a request to run it now waits for the runner */
        public bool $queued = false,
    ) {
    }
}
