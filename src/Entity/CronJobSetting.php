<?php

namespace Hgabka\CronBundle\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * A job turned on or off in the admin: it wins over the configuration and the mark of the command.
 */
#[ORM\Entity]
#[ORM\Table(name: 'hg_cron_job_setting')]
class CronJobSetting
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(length: 191)]
        private string $job,
        #[ORM\Column]
        private bool $enabled,
    ) {
    }

    public function getJob(): string
    {
        return $this->job;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function setEnabled(bool $enabled): void
    {
        $this->enabled = $enabled;
    }
}
