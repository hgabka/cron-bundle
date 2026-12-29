<?php

namespace Hgabka\CronBundle\Tests\Command;

use Hgabka\CronBundle\Command\StatusCommand;
use Hgabka\CronBundle\Job\JobRegistry;
use Hgabka\CronBundle\Job\JobStateResolver;
use Hgabka\CronBundle\Schedule\DueCalculator;
use Hgabka\CronBundle\Tests\Support\InMemoryJobSettingStore;
use Hgabka\CronBundle\Tests\Support\InMemoryRunStore;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * @coversNothing
 */
class StatusCommandTest extends TestCase
{
    private const array NONE = ['options' => null, 'timeout' => null, 'enabled' => null, 'command' => null, 'description' => null, 'manual' => null];

    public function testTheListHoldsTheJobsThatAreNotExcluded(): void
    {
        $tester = $this->tester(['app:cleanup']);
        $tester->execute([]);

        self::assertStringContainsString('app:report', $tester->getDisplay());
        self::assertStringNotContainsString('app:cleanup', $tester->getDisplay());
    }

    public function testAnExclusionThatMatchesNothingIsWarnedAbout(): void
    {
        $tester = $this->tester(['app:cleanup', 'app:clenup']);
        $tester->execute([]);

        self::assertStringContainsString('"app:clenup", which is no job', $tester->getDisplay());
        self::assertStringNotContainsString('"app:cleanup", which is no job', $tester->getDisplay());
    }

    /**
     * @param list<string> $excluded
     */
    private function tester(array $excluded): CommandTester
    {
        $registry = new JobRegistry([], [
            'app:report' => ['schedule' => '0 6 * * 1'] + self::NONE,
            'app:cleanup' => ['schedule' => '30 2 * * *'] + self::NONE,
        ], $excluded);
        $states = new JobStateResolver($registry, new InMemoryRunStore(), new InMemoryJobSettingStore(), new DueCalculator());

        return new CommandTester(new StatusCommand($states, $registry));
    }
}
