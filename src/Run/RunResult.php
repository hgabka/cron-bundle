<?php

namespace Hgabka\CronBundle\Run;

use Hgabka\CronBundle\Entity\CronRun;
use Hgabka\CronBundle\Job\JobDefinition;

/**
 * What came of a job the runner started.
 */
final readonly class RunResult
{
    public function __construct(public JobDefinition $job, public CronRun $run)
    {
    }

    public function isOk(): bool
    {
        return $this->run->isOk();
    }
}
