<?php

namespace Hgabka\CronBundle\Alert;

/**
 * A job got into trouble: dispatched once, when the trouble begins, also where no notice is mailed.
 */
final readonly class JobAlertEvent
{
    public function __construct(public JobAlert $alert)
    {
    }
}
