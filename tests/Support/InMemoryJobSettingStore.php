<?php

namespace Hgabka\CronBundle\Tests\Support;

use Hgabka\CronBundle\Repository\JobSettingStoreInterface;

class InMemoryJobSettingStore implements JobSettingStoreInterface
{
    /** @var array<string, bool> */
    public array $settings = [];

    public function overrides(): array
    {
        return $this->settings;
    }

    public function set(string $job, ?bool $enabled): void
    {
        if (null === $enabled) {
            unset($this->settings[$job]);
        } else {
            $this->settings[$job] = $enabled;
        }
    }
}
