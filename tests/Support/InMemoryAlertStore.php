<?php

namespace Hgabka\CronBundle\Tests\Support;

use DateTimeImmutable;
use Hgabka\CronBundle\Repository\AlertStoreInterface;

class InMemoryAlertStore implements AlertStoreInterface
{
    /** @var array<string, string> */
    public array $told = [];

    public function kinds(): array
    {
        return $this->told;
    }

    public function mark(string $job, string $kind, DateTimeImmutable $at): void
    {
        $this->told[$job] = $kind;
    }

    public function clear(string $job): void
    {
        unset($this->told[$job]);
    }
}
