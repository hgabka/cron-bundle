<?php

namespace Hgabka\CronBundle\Alert;

/**
 * Where there is nobody to tell (no logger bundle): nothing is sent.
 */
readonly class NullJobAlertNotifier implements JobAlertNotifierInterface
{
    public function notify(JobAlert $alert): void
    {
    }
}
