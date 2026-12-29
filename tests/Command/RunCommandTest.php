<?php

namespace Hgabka\CronBundle\Tests\Command;

use Hgabka\CronBundle\Command\RunCommand;
use Hgabka\CronBundle\Entity\CronRun;
use Hgabka\CronBundle\Job\JobRegistry;
use Hgabka\CronBundle\Job\JobStateResolver;
use Hgabka\CronBundle\Run\JobRunner;
use Hgabka\CronBundle\Run\ProcessFactory;
use Hgabka\CronBundle\Schedule\DueCalculator;
use Hgabka\CronBundle\Tests\Support\InMemoryJobSettingStore;
use Hgabka\CronBundle\Tests\Support\InMemoryRunStore;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

use const PHP_BINARY;

/**
 * @coversNothing
 */
class RunCommandTest extends TestCase
{
    private InMemoryRunStore $runs;

    private CommandTester $tester;

    protected function setUp(): void
    {
        $this->runs = new InMemoryRunStore();
        $registry = new JobRegistry([], [
            'ok' => ['schedule' => '0 0 1 1 *', 'options' => null, 'timeout' => null, 'enabled' => null, 'command' => null, 'description' => null, 'manual' => null],
            'invoicing' => ['schedule' => '0 5 1 * *', 'options' => null, 'timeout' => null, 'enabled' => null, 'command' => 'ok', 'description' => null, 'manual' => false],
        ]);
        $due = new DueCalculator();
        $runner = new JobRunner(
            new JobStateResolver($registry, $this->runs, new InMemoryJobSettingStore(), $due),
            $this->runs,
            $due,
            new ProcessFactory(__DIR__ . '/../Fixtures/console.php', __DIR__, [], PHP_BINARY),
            new LockFactory(new InMemoryStore()),
        );
        $this->tester = new CommandTester(new RunCommand($runner, $registry));
    }

    public function testAJobIsRunByHand(): void
    {
        self::assertSame(Command::SUCCESS, $this->tester->execute(['--job' => 'ok']));
        self::assertSame(CronRun::STATUS_OK, $this->runs->history('ok')[0]->getStatus());
    }

    public function testAJobThatMayNotBeRunByHandIsNotRun(): void
    {
        self::assertSame(Command::FAILURE, $this->tester->execute(['--job' => 'invoicing']));
        self::assertStringContainsString('may not be run by hand', $this->tester->getDisplay());
        self::assertSame([], $this->runs->history('invoicing'));
    }

    public function testForceRunsItAnyway(): void
    {
        self::assertSame(Command::SUCCESS, $this->tester->execute(['--job' => 'invoicing', '--force' => true]));
        self::assertCount(1, $this->runs->history('invoicing'));
    }
}
