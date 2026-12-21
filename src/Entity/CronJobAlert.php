<?php

namespace Hgabka\CronBundle\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

/**
 * What the operators were told about a job that is in trouble: the notice is sent once, when the trouble begins (not
 * every minute while it lasts), and the job is forgotten here when it is well again.
 */
#[ORM\Entity]
#[ORM\Table(name: 'hg_cron_job_alert')]
class CronJobAlert
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(length: 191)]
        private string $job,
        /** what the notice was about: failed, timeout, crashed or overdue */
        #[ORM\Column(length: 12)]
        private string $kind,
        #[ORM\Column(name: 'alerted_at', type: 'datetime_immutable')]
        private DateTimeImmutable $alertedAt,
    ) {
    }

    public function getJob(): string
    {
        return $this->job;
    }

    public function getKind(): string
    {
        return $this->kind;
    }

    public function getAlertedAt(): DateTimeImmutable
    {
        return $this->alertedAt;
    }

    public function renew(string $kind, DateTimeImmutable $at): void
    {
        $this->kind = $kind;
        $this->alertedAt = $at;
    }
}
