<?php

namespace Hgabka\CronBundle\Repository;

use DateTimeImmutable;

/**
 * Which jobs the operators have been told about.
 */
interface AlertStoreInterface
{
    /**
     * @return array<string, string> the kind of the notice by the name of the job
     */
    public function kinds(): array;

    public function mark(string $job, string $kind, DateTimeImmutable $at): void;

    public function clear(string $job): void;
}
