<?php

namespace Hgabka\CronBundle\Tests\Listener;

use Hgabka\CronBundle\Entity\CronRun;
use Hgabka\CronBundle\Job\JobRegistry;
use Hgabka\CronBundle\Listener\ConsoleRecorder;
use Hgabka\CronBundle\Repository\DoctrineRunStore;
use Hgabka\CronBundle\Run\ProcessFactory;
use Hgabka\CronBundle\Tests\Support\OrmTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Event\ConsoleCommandEvent;
use Symfony\Component\Console\Event\ConsoleTerminateEvent;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\NullOutput;

/**
 * @coversNothing
 */
class ConsoleRecorderTest extends OrmTestCase
{
    private const array NONE = ['schedule' => null, 'options' => null, 'timeout' => null, 'enabled' => null, 'command' => null, 'description' => null];

    private DoctrineRunStore $runs;

    private ConsoleRecorder $recorder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->runs = new DoctrineRunStore($this->em);
        $registry = new JobRegistry([], [
            'hgabka:nodes:cron' => ['schedule' => '0 * * * *'] + self::NONE,
            'hgabka:links:check --external' => ['schedule' => '0 4 * * 0', 'command' => 'hgabka:links:check', 'options' => '--external'] + self::NONE,
        ]);
        $this->recorder = new ConsoleRecorder($registry, $this->runs);
    }

    protected function tearDown(): void
    {
        putenv(ProcessFactory::RUN_ENV);
    }

    public function testACrontabRunIsRecorded(): void
    {
        $this->typed('hgabka:nodes:cron');
        $this->em->clear();

        $run = $this->runs->history('hgabka:nodes:cron')[0];
        self::assertSame(CronRun::BY_OTHER, $run->getStartedBy());
        self::assertSame(CronRun::STATUS_OK, $run->getStatus());
        self::assertSame(0, $run->getExitCode());
    }

    public function testAFailureIsRecorded(): void
    {
        $this->typed('hgabka:nodes:cron', 1);
        $this->em->clear();

        self::assertSame(CronRun::STATUS_FAILED, $this->runs->history('hgabka:nodes:cron')[0]->getStatus());
    }

    public function testTheJobWithTheOptionsIsTheOneRecorded(): void
    {
        $this->typed('hgabka:links:check --external');

        self::assertCount(1, $this->runs->history('hgabka:links:check --external'));
    }

    public function testACommandThatIsNoJobIsNotRecorded(): void
    {
        $this->typed('cache:clear');
        // the command of the job, with other options than the job has
        $this->typed('hgabka:links:check');

        self::assertSame([], $this->em->getRepository(CronRun::class)->findAll());
    }

    public function testTheRunsOfTheRunnerAreNotRecordedTwice(): void
    {
        putenv(ProcessFactory::RUN_ENV . '=12');
        $this->typed('hgabka:nodes:cron');

        self::assertSame([], $this->em->getRepository(CronRun::class)->findAll());
    }

    public function testTheCommandsOfTheBundleAreNotRecorded(): void
    {
        $this->typed('hgabka:cron:run');

        self::assertSame([], $this->em->getRepository(CronRun::class)->findAll());
    }

    /** the command typed in a crontab or a terminal, from start to end */
    private function typed(string $line, int $exitCode = 0): void
    {
        $tokens = explode(' ', $line);
        $command = new Command($tokens[0]);
        $input = new ArgvInput(['bin/console', ...$tokens]);
        $output = new NullOutput();

        $this->recorder->onCommand(new ConsoleCommandEvent($command, $input, $output));
        $this->recorder->onTerminate(new ConsoleTerminateEvent($command, $input, $output, $exitCode));
    }
}
