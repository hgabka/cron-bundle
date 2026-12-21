<?php

namespace Hgabka\CronBundle\Tests\Job;

use Hgabka\CronBundle\Job\JobRegistry;
use LogicException;
use PHPUnit\Framework\TestCase;

class JobRegistryTest extends TestCase
{
    private const MARK = ['name' => 'hgabka:links:check', 'command' => 'hgabka:links:check', 'options' => '', 'schedule' => '30 3 * * *', 'timeout' => 3600, 'enabled' => true, 'requires' => null, 'description' => null, 'source' => 'X'];
    private const NONE = ['schedule' => null, 'options' => null, 'timeout' => null, 'enabled' => null, 'command' => null, 'description' => null];

    public function testTheConfigurationOverridesTheMark(): void
    {
        $registry = new JobRegistry([self::MARK], ['hgabka:links:check' => ['schedule' => '0 5 * * *', 'enabled' => false] + self::NONE]);

        $job = $registry->get('hgabka:links:check');
        self::assertSame('0 5 * * *', $job->schedule);
        self::assertFalse($job->enabled);
    }

    public function testAJobOfTheProject(): void
    {
        self::assertSame('app:report', (new JobRegistry([], ['app:report' => ['schedule' => '0 6 * * 1'] + self::NONE]))->get('app:report')?->command);
    }

    public function testAnUnknownJobWithoutAScheduleIsAnError(): void
    {
        $this->expectException(LogicException::class);
        (new JobRegistry([], ['app:typo' => self::NONE]))->all();
    }

    public function testABadScheduleIsAnError(): void
    {
        $this->expectException(LogicException::class);
        (new JobRegistry([['schedule' => 'often'] + self::MARK]))->all();
    }

    public function testMatchTakesTheJobWithTheMostOptions(): void
    {
        $plain = ['name' => 'links', 'schedule' => '0 1 * * *'] + self::MARK;
        $external = ['name' => 'links-ext', 'options' => '--external', 'schedule' => '0 4 * * 0'] + self::MARK;
        $registry = new JobRegistry([$plain, $external]);

        self::assertSame('links-ext', $registry->match('hgabka:links:check', ['hgabka:links:check', '--external'])?->name);
        self::assertSame('links', $registry->match('hgabka:links:check', ['hgabka:links:check'])?->name);
        self::assertNull($registry->match('other', []));
    }
}
