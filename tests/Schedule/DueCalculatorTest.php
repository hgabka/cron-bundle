<?php

namespace Hgabka\CronBundle\Tests\Schedule;

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use Hgabka\CronBundle\Job\JobDefinition;
use Hgabka\CronBundle\Schedule\DueCalculator;
use PHPUnit\Framework\TestCase;

/**
 * @coversNothing
 */
class DueCalculatorTest extends TestCase
{
    public function testDueWhenTheSlotCameAndNothingStartedSince(): void
    {
        self::assertTrue(new DueCalculator()->isDue($this->job(), new DateTimeImmutable('2026-12-21 09:00:05'), new DateTimeImmutable('2026-12-21 10:00:20')));
    }

    public function testNotDueWhenTheCrontabStartedItAtTheSlot(): void
    {
        self::assertFalse(new DueCalculator()->isDue($this->job(), new DateTimeImmutable('2026-12-21 10:00:03'), new DateTimeImmutable('2026-12-21 10:00:20')));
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

    public function testWithoutATimeZoneTheScheduleIsInTheZoneOfTheTime(): void
    {
        $now = new DateTimeImmutable('2026-12-21 04:30:00', new DateTimeZone('UTC'));

        // 05:00 UTC: not yet today
        self::assertSame('2026-12-20T05:00:00+00:00', new DueCalculator()->previousSlot($this->daily(), $now)->format('c'));
        self::assertSame('2026-12-21T05:00:00+00:00', new DueCalculator()->nextSlot($this->daily(), $now)->format('c'));
    }

    public function testTheScheduleIsReadInTheConfiguredTimeZone(): void
    {
        $now = new DateTimeImmutable('2026-12-21 04:30:00', new DateTimeZone('UTC'));
        $calc = new DueCalculator('Europe/Budapest');

        // 05:00 in Budapest (CET, +1) is 04:00 UTC: it was an hour ago, and the times come in the zone of the question
        self::assertSame('2026-12-21T04:00:00+00:00', $calc->previousSlot($this->daily(), $now)->format('c'));
        self::assertSame('2026-12-22T04:00:00+00:00', $calc->nextSlot($this->daily(), $now)->format('c'));
    }

    public function testDueFollowsTheConfiguredTimeZone(): void
    {
        $now = new DateTimeImmutable('2026-12-21 04:30:00', new DateTimeZone('UTC'));
        $lastStarted = new DateTimeImmutable('2026-12-20 05:00:03', new DateTimeZone('UTC'));

        // started after the slot of yesterday (05:00 UTC); in Budapest the slot of today (04:00 UTC) has come, in UTC (05:00 UTC) it has not
        self::assertTrue(new DueCalculator('Europe/Budapest')->isDue($this->daily(), $lastStarted, $now));
        self::assertFalse(new DueCalculator()->isDue($this->daily(), $lastStarted, $now));
    }

    public function testAnUnknownTimeZoneIsAnErrorAtOnce(): void
    {
        $this->expectException(Exception::class);

        new DueCalculator('Mars/Olympus');
    }

    private function job(): JobDefinition
    {
        return new JobDefinition('hgabka:nodes:cron', 'hgabka:nodes:cron', '', '0 * * * *', 3600, true);
    }

    private function daily(): JobDefinition
    {
        return new JobDefinition('app:report', 'app:report', '', '0 5 * * *', 3600, true);
    }
}
