<?php

namespace Hgabka\CronBundle\Repository;

/**
 * The jobs turned on or off in the admin.
 */
interface JobSettingStoreInterface
{
    /**
     * @return array<string, bool> by the name of the job
     */
    public function overrides(): array;

    /**
     * @param null|bool $enabled null: back to what the configuration says
     */
    public function set(string $job, ?bool $enabled): void;
}
