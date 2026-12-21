<?php

namespace Hgabka\CronBundle\Tests\Support;

use Hgabka\CronBundle\Alert\JobAlert;
use Hgabka\CronBundle\Alert\JobAlertNotifierInterface;
use RuntimeException;

class RecordingNotifier implements JobAlertNotifierInterface
{
    /** @var list<JobAlert> */
    public array $sent = [];

    /** the notice cannot be sent (the mail server is down) */
    public bool $fail = false;

    public function notify(JobAlert $alert): void
    {
        if ($this->fail) {
            throw new RuntimeException('the mail server is down');
        }

        $this->sent[] = $alert;
    }

    /**
     * @return list<string>
     */
    public function kinds(): array
    {
        return array_map(static fn (JobAlert $alert): string => $alert->kind, $this->sent);
    }
}
