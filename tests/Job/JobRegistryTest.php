<?php

namespace Hgabka\CronBundle\Tests\Job;

use Hgabka\CronBundle\Job\JobRegistry;
use LogicException;
use PHPUnit\Framework\TestCase;

/**
 * @coversNothing
 */
class JobRegistryTest extends TestCase
{
    private const array MARK = ['name' => 'hgabka:links:check', 'command' => 'hgabka:links:check', 'options' => '', 'schedule' => '30 3 * * *', 'timeout' => 3600, 'enabled' => true, 'requires' => null, 'description' => null, 'source' => 'X'];
    private const array NONE = ['schedule' => null, 'options' => null, 'timeout' => null, 'enabled' => null, 'command' => null, 'description' => null];

    public function testTheConfigurationOverridesTheMark(): void
    {
        $registry = new JobRegistry([self::MARK], ['hgabka:links:check' => ['schedule' => '0 5 * * *', 'enabled' => false] + self::NONE]);

        $job = $registry->get('hgabka:links:check');
        self::assertSame('0 5 * * *', $job->schedule);
        self::assertFalse($job->enabled);
    }

    public function testAJobMayBeRunByHandUnlessTheMarkOrTheConfigurationSaysNot(): void
    {
        $forbidden = ['name' => 'invoicing', 'command' => 'app:invoicing', 'schedule' => '0 5 1 * *', 'manual' => false] + self::MARK;
        $registry = new JobRegistry([self::MARK, $forbidden], ['hgabka:links:check' => ['manual' => false] + self::NONE, 'invoicing' => ['manual' => true] + self::NONE]);

        self::assertFalse($registry->get('hgabka:links:check')?->manual, 'the configuration forbids it');
        self::assertTrue($registry->get('invoicing')?->manual, 'the configuration allows it');
        self::assertTrue(new JobRegistry([self::MARK])->get('hgabka:links:check')?->manual, 'allowed by default');
        self::assertFalse(new JobRegistry([$forbidden])->get('invoicing')?->manual, 'the mark forbids it');
        self::assertFalse(new JobRegistry([], ['app:x' => ['schedule' => '0 * * * *', 'manual' => false] + self::NONE])->get('app:x')?->manual, 'a job of the project');
    }

    public function testAnExcludedJobIsNoJobAtAll(): void
    {
        $other = ['name' => 'hgabka:nodes:cron', 'command' => 'hgabka:nodes:cron', 'schedule' => '0 * * * *'] + self::MARK;
        $registry = new JobRegistry([self::MARK, $other], ['app:report' => ['schedule' => '0 6 * * 1'] + self::NONE], ['hgabka:links:check', 'app:report']);

        self::assertSame(['hgabka:nodes:cron'], array_keys($registry->all()));
        self::assertNull($registry->get('hgabka:links:check'));
        self::assertNull($registry->match('hgabka:links:check', ['hgabka:links:check']), 'what the crontab runs is not recorded either');
        self::assertSame([], $registry->unmatchedExclusions());
    }

    public function testTheExclusionWinsOverTheConfigurationOfTheJob(): void
    {
        $registry = new JobRegistry([self::MARK], ['hgabka:links:check' => ['enabled' => true, 'schedule' => '0 5 * * *'] + self::NONE], ['hgabka:links:check']);

        self::assertSame([], $registry->all());
    }

    public function testAnExclusionThatMatchesNothingIsReported(): void
    {
        $registry = new JobRegistry([self::MARK], [], ['hgabka:links:chek', 'hgabka:links:check']);

        self::assertSame(['hgabka:links:chek'], $registry->unmatchedExclusions());
    }

    public function testAnExcludedJobDoesNotCountAsADuplicate(): void
    {
        $registry = new JobRegistry([self::MARK, self::MARK], [], ['hgabka:links:check']);

        self::assertSame([], $registry->all());
    }

    public function testAJobOfTheProject(): void
    {
        self::assertSame('app:report', new JobRegistry([], ['app:report' => ['schedule' => '0 6 * * 1'] + self::NONE])->get('app:report')?->command);
    }

    public function testAnUnknownJobWithoutAScheduleIsAnError(): void
    {
        $this->expectException(LogicException::class);
        new JobRegistry([], ['app:typo' => self::NONE])->all();
    }

    public function testABadScheduleIsAnError(): void
    {
        $this->expectException(LogicException::class);
        new JobRegistry([['schedule' => 'often'] + self::MARK])->all();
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

    public function testAJobIsShownByItsTitleOrByItsNameWithoutOne(): void
    {
        $jobs = new JobRegistry([], [
            'app:cleanup' => ['schedule' => '@daily', 'options' => null, 'timeout' => null, 'enabled' => null, 'command' => null, 'description' => null, 'title' => 'Takarítás'],
            'app:other' => ['schedule' => '@daily', 'options' => null, 'timeout' => null, 'enabled' => null, 'command' => null, 'description' => null],
        ])->all();

        self::assertSame('Takarítás', $jobs['app:cleanup']->label());
        self::assertSame('app:other', $jobs['app:other']->label());
    }
}
