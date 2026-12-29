<?php

namespace Hgabka\CronBundle\Tests\Job;

use DateTimeImmutable;
use Hgabka\CronBundle\Entity\CronRun;
use Hgabka\CronBundle\Job\JobRegistry;
use Hgabka\CronBundle\Job\JobStateResolver;
use Hgabka\CronBundle\Job\JobStatus;
use Hgabka\CronBundle\Schedule\DueCalculator;
use Hgabka\CronBundle\Tests\Support\InMemoryJobSettingStore;
use Hgabka\CronBundle\Tests\Support\InMemoryRunStore;
use PHPUnit\Framework\TestCase;

/**
 * @coversNothing
 */
class JobStateResolverTest extends TestCase
{
    private InMemoryRunStore $runs;

    private JobStateResolver $resolver;

    protected function setUp(): void
    {
        $this->runs = new InMemoryRunStore();
        $registry = new JobRegistry([], ['app:report' => ['schedule' => '0 * * * *', 'options' => null, 'timeout' => null, 'enabled' => null, 'command' => null, 'description' => null]]);
        $this->resolver = new JobStateResolver($registry, $this->runs, new InMemoryJobSettingStore(), new DueCalculator());
    }

    public function testAJobThatNeverRan(): void
    {
        self::assertSame(JobStatus::Never, $this->jobStatus());
    }

    public function testAWaitingRequestShowsAsQueuedAndIsNotTheLastRun(): void
    {
        $this->runs->begin(CronRun::queued('app:report', 'app:report', new DateTimeImmutable('2026-12-21 10:29:00')));

        $state = $this->resolver->states(new DateTimeImmutable('2026-12-21 10:30:00'))['app:report'];
        self::assertSame(JobStatus::Queued, $state->status);
        self::assertTrue($state->queued);
        self::assertNull($state->lastRun);
    }

    public function testARunningJobIsRunningEvenWithARequestBehindIt(): void
    {
        $this->runs->begin(new CronRun('app:report', 'app:report', CronRun::BY_SCHEDULE, new DateTimeImmutable('2026-12-21 10:00:05')));
        $this->runs->begin(CronRun::queued('app:report', 'app:report', new DateTimeImmutable('2026-12-21 10:20:00')));

        self::assertSame(JobStatus::Running, $this->jobStatus());
    }

    public function testTheLastRunThatFailedIsFailedWhateverIsQueued(): void
    {
        $failed = new CronRun('app:report', 'app:report', CronRun::BY_SCHEDULE, new DateTimeImmutable('2026-12-21 10:00:05'));
        $this->runs->begin($failed);
        $this->runs->finish($failed, CronRun::STATUS_FAILED, 1, null, new DateTimeImmutable('2026-12-21 10:00:09'));

        self::assertSame(JobStatus::Failed, $this->jobStatus());
    }

    private function jobStatus(): JobStatus
    {
        return $this->resolver->states(new DateTimeImmutable('2026-12-21 10:30:00'))['app:report']->status;
    }
}
