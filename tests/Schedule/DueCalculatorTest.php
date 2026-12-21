<?php

namespace Hgabka\CronBundle\Tests\Schedule;

use DateTimeImmutable;
use Hgabka\CronBundle\Job\JobDefinition;
use Hgabka\CronBundle\Schedule\DueCalculator;
use PHPUnit\Framework\TestCase;

class DueCalculatorTest extends TestCase
{
    private function job(): JobDefinition
    {
        return new JobDefinition('hgabka:nodes:cron', 'hgabka:nodes:cron', '', '0 * * * *', 3600, true);
    }

    public function testDueWhenTheSlotCameAndNothingStartedSince(): void
    {
        self::assertTrue((new DueCalculator())->isDue($this->job(), new DateTimeImmutable('2026-12-21 09:00:05'), new DateTimeImmutable('2026-12-21 10:00:20')));
    }

    public function testNotDueWhenTheCrontabStartedItAtTheSlot(): void
    {
        self::assertFalse((new DueCalculator())->isDue($this->job(), new DateTimeImmutable('2026-12-21 10:00:03'), new DateTimeImmutable('2026-12-21 10:00:20')));
    }

    public function testAJobThatNeverRanStartsOnlyNearItsSlot(): void
    {
        $calc = new DueCalculator();

        self::assertTrue($calc->isDue($this->job(), null, new DateTimeImmutable('2026-12-21 10:01:00')));
        self::assertFalse($calc->isDue($this->job(), null, new DateTimeImmutable('2026-12-21 10:45:00')));
    }

    public function testOverdueOnlyWhenTheSlotIsLongPast(): void
    {
        $calc = new DueCalculator();
        $last = new DateTimeImmutable('2026-12-21 09:00:05');

        self::assertFalse($calc->isOverdue($this->job(), $last, new DateTimeImmutable('2026-12-21 10:02:00')));
        self::assertTrue($calc->isOverdue($this->job(), $last, new DateTimeImmutable('2026-12-21 10:10:00')));
    }
}
