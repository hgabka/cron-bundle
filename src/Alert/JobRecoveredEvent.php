<?php

namespace Hgabka\CronBundle\Alert;

/**
 * A job that was in trouble is well again (or was turned off).
 */
final readonly class JobRecoveredEvent
{
    public function __construct(public string $job)
    {
    }
}
