<?php

namespace Hgabka\CronBundle\Job;

use function in_array;

/**
 * What the admin says about a job.
 */
enum JobStatus: string
{
    /** turned off (by the project, or in the admin) */
    case Disabled = 'disabled';

    /** the class the job needs is not there (an HTTP client, ...) */
    case Unavailable = 'unavailable';

    /** has not run yet */
    case Never = 'never';

    /** the last run was fine */
    case Ok = 'ok';

    /** the last run failed, timed out or died */
    case Failed = 'failed';

    case Running = 'running';

    /** "run now" was asked for in the admin, the runner starts it in its next round */
    case Queued = 'queued';

    /** it should have started by now and it did not (the runner is not run, the server was down) */
    case Overdue = 'overdue';

    /** the statuses an alarm is for */
    public function isProblem(): bool
    {
        return in_array($this, [self::Failed, self::Overdue], true);
    }
}
