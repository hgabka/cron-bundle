<?php

namespace Hgabka\CronBundle\Alert;

/**
 * Tells the operators that a job is in trouble.
 */
interface JobAlertNotifierInterface
{
    public function notify(JobAlert $alert): void;
}
