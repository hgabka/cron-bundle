<?php

namespace Hgabka\CronBundle\Tests\SystemCheck;

use DateTimeImmutable;
use Hgabka\CronBundle\Entity\CronRun;
use Hgabka\CronBundle\Job\JobRegistry;
use Hgabka\CronBundle\Job\JobStateResolver;
use Hgabka\CronBundle\Schedule\DueCalculator;
use Hgabka\CronBundle\SystemCheck\CronCheck;
use Hgabka\CronBundle\Tests\Support\InMemoryJobSettingStore;
use Hgabka\CronBundle\Tests\Support\InMemoryRunStore;
use Hgabka\UtilsBundle\SystemCheck\CheckStatus;
use PHPUnit\Framework\TestCase;

/**
 * @coversNothing
 */
class CronCheckTest extends TestCase
{
    private InMemoryRunStore $runs;

    private CronCheck $check;

    protected function setUp(): void
    {
        $this->runs = new InMemoryRunStore();
        $registry = new JobRegistry([], ['app:report' => ['schedule' => '0 * * * *', 'options' => null, 'timeout' => null, 'enabled' => null, 'command' => null, 'description' => null]]);
        $this->check = new CronCheck(new JobStateResolver($registry, $this->runs, new InMemoryJobSettingStore(), new DueCalculator()));
    }

    public function testNothingHasEverRun(): void
    {
        $result = $this->check->check();

        self::assertSame(CheckStatus::Warning, $result->status);
        self::assertSame('hg_cron.system_check.never_ran', $result->message);
    }

    public function testAFailedJobIsNamed(): void
    {
        $run = new CronRun('app:report', 'app:report', CronRun::BY_SCHEDULE, new DateTimeImmutable('-1 minute'));
        $this->runs->begin($run);
        $this->runs->finish($run, CronRun::STATUS_FAILED, 1, null, new DateTimeImmutable());

        $result = $this->check->check();

        self::assertSame(CheckStatus::Error, $result->status);
        self::assertSame('app:report (failed)', $result->message);
    }

    public function testAllJobsAreFine(): void
    {
        $run = new CronRun('app:report', 'app:report', CronRun::BY_SCHEDULE, new DateTimeImmutable());
        $this->runs->begin($run);
        $this->runs->finish($run, CronRun::STATUS_OK, 0, null, new DateTimeImmutable());

        self::assertSame(CheckStatus::Ok, $this->check->check()->status);
    }
}
