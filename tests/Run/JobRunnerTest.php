<?php

namespace Hgabka\CronBundle\Tests\Run;

use DateTimeImmutable;
use Hgabka\CronBundle\Alert\AlertChecker;
use Hgabka\CronBundle\Entity\CronRun;
use Hgabka\CronBundle\Job\JobRegistry;
use Hgabka\CronBundle\Job\JobStateResolver;
use Hgabka\CronBundle\Repository\DoctrineAlertStore;
use Hgabka\CronBundle\Repository\DoctrineJobSettingStore;
use Hgabka\CronBundle\Repository\DoctrineRunStore;
use Hgabka\CronBundle\Run\JobRunner;
use Hgabka\CronBundle\Run\ProcessFactory;
use Hgabka\CronBundle\Schedule\DueCalculator;
use Hgabka\CronBundle\Tests\Support\OrmTestCase;
use Hgabka\CronBundle\Tests\Support\RecordingNotifier;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

use const PHP_BINARY;

/**
 * The runner with real processes (the fake console of tests/Fixtures) and a real database.
 *
 * @coversNothing
 */
class JobRunnerTest extends OrmTestCase
{
    private DoctrineRunStore $runs;

    private DoctrineJobSettingStore $settings;

    private LockFactory $locks;

    protected function setUp(): void
    {
        parent::setUp();
        $this->runs = new DoctrineRunStore($this->em);
        $this->settings = new DoctrineJobSettingStore($this->em);
        $this->locks = new LockFactory(new InMemoryStore());
    }

    public function testADueJobRunsAndIsRecorded(): void
    {
        $results = $this->runner(['ok' => []])->runDue(new DateTimeImmutable());

        self::assertCount(1, $results);
        $run = $results[0]->run;
        self::assertTrue($results[0]->isOk());
        self::assertSame(CronRun::BY_SCHEDULE, $run->getStartedBy());
        self::assertSame(0, $run->getExitCode());
        self::assertSame("all fine\n", $run->getOutput());
        self::assertNotNull($run->getFinishedAt());
        self::assertNotNull($run->getPid());
    }

    public function testAFailingJobIsRecordedAsFailed(): void
    {
        $results = $this->runner(['fail' => [], 'ok' => []])->runDue(new DateTimeImmutable());

        $byJob = [];
        foreach ($results as $result) {
            $byJob[$result->job->name] = $result->run;
        }
        self::assertSame(CronRun::STATUS_FAILED, $byJob['fail']->getStatus());
        self::assertSame(3, $byJob['fail']->getExitCode());
        self::assertStringContainsString('it broke', (string) $byJob['fail']->getOutput());
        self::assertSame(CronRun::STATUS_OK, $byJob['ok']->getStatus(), 'a failing job does not stop the others');
    }

    public function testTheProcessKnowsItsRun(): void
    {
        $run = $this->runner(['env' => []])->runDue(new DateTimeImmutable())[0]->run;

        self::assertSame('run=' . $run->getId() . "\n", $run->getOutput());
    }

    public function testTheOutputIsCutToItsEnd(): void
    {
        $run = $this->runner(['ok' => []], 4)->runDue(new DateTimeImmutable())[0]->run;

        // the last 4 bytes, and a mark that something was cut
        self::assertSame("…\nine\n", $run->getOutput());
    }

    public function testAJobThatRanInItsSlotIsNotStartedAgain(): void
    {
        $runner = $this->runner(['ok' => []]);
        self::assertCount(1, $runner->runDue(new DateTimeImmutable()));
        self::assertCount(0, $runner->runDue(new DateTimeImmutable()), 'the crontab (or the runner) ran it in this minute');
    }

    public function testAJobThatIsOffIsNotStarted(): void
    {
        $runner = $this->runner(['ok' => ['enabled' => false]]);
        self::assertCount(0, $runner->runDue(new DateTimeImmutable()));

        $this->settings->set('ok', true);
        self::assertCount(1, $runner->runDue(new DateTimeImmutable()), 'turned on in the admin');
    }

    public function testAJobThatIsRunningIsNotStartedAgain(): void
    {
        $this->runs->begin(new CronRun('ok', 'ok', CronRun::BY_OTHER, new DateTimeImmutable('-1 minute')));

        self::assertCount(0, $this->runner(['ok' => []])->runDue(new DateTimeImmutable()));
    }

    public function testAJobThatTheCrontabIsRunningIsNotStartedByHand(): void
    {
        $this->runs->begin(new CronRun('ok', 'ok', CronRun::BY_OTHER, new DateTimeImmutable('-1 minute')));
        $job = new JobRegistry([], ['ok' => ['schedule' => '* * * * *', 'options' => null, 'timeout' => null, 'enabled' => null, 'command' => null, 'description' => null]])->get('ok');
        self::assertNotNull($job);

        self::assertNull($this->runner(['ok' => []])->runJob($job));
        self::assertCount(1, $this->runs->history('ok'), 'nothing new was recorded');
        // and the lock is free again for the next try
        self::assertTrue($this->locks->createLock('hgabka_cron.ok')->acquire());
    }

    public function testAReleasedJobCanStartAgain(): void
    {
        $this->runs->begin(new CronRun('ok', 'ok', CronRun::BY_OTHER, new DateTimeImmutable('-1 minute')));
        $runner = $this->runner(['ok' => []]);
        self::assertCount(0, $runner->runDue(new DateTimeImmutable()));

        $this->runs->release('ok', new DateTimeImmutable());

        self::assertCount(1, $runner->runDue(new DateTimeImmutable()));
    }

    public function testARequestOfTheAdminBecomesTheRunWithoutAnotherRecord(): void
    {
        // a schedule that is never due: only the request makes it run
        $request = $this->request('ok');
        $results = $this->runner(['ok' => ['schedule' => '0 0 1 1 *']])->runDue(new DateTimeImmutable());
        $this->em->clear();

        self::assertCount(1, $results);
        $history = $this->runs->history('ok');
        self::assertCount(1, $history);
        self::assertSame($request->getId(), $history[0]->getId());
        self::assertSame(CronRun::STATUS_OK, $history[0]->getStatus());
        self::assertSame(CronRun::BY_HAND, $history[0]->getStartedBy());
        self::assertSame("all fine\n", $history[0]->getOutput());
    }

    public function testARequestIsStartedWhateverTheSwitchOfTheJob(): void
    {
        $this->request('ok');

        self::assertCount(1, $this->runner(['ok' => ['schedule' => '0 0 1 1 *', 'enabled' => false]])->runDue(new DateTimeImmutable()));
    }

    public function testARequestForAJobThatIsRunningWaitsForIt(): void
    {
        $this->runs->begin(new CronRun('ok', 'ok', CronRun::BY_OTHER, new DateTimeImmutable('-1 minute')));
        $this->request('ok');

        self::assertCount(0, $this->runner(['ok' => ['schedule' => '0 0 1 1 *']])->runDue(new DateTimeImmutable()));
        self::assertCount(1, $this->runs->queued(), 'it is still waiting');
    }

    public function testARequestForAJobThatIsGoneIsClosed(): void
    {
        $request = $this->request('gone');

        self::assertCount(0, $this->runner(['ok' => ['schedule' => '0 0 1 1 *']])->runDue(new DateTimeImmutable()));
        self::assertSame(CronRun::STATUS_FAILED, $request->getStatus());
        self::assertSame([], $this->runs->queued());
    }

    public function testARequestForAJobThatMayNotBeRunByHandIsClosed(): void
    {
        $request = $this->request('ok');

        $results = $this->runner(['ok' => ['schedule' => '0 0 1 1 *', 'manual' => false]])->runDue(new DateTimeImmutable());

        self::assertCount(0, $results);
        self::assertSame(CronRun::STATUS_RELEASED, $request->getStatus(), 'not a failure: nobody is alerted');
        self::assertSame([], $this->runs->queued());
    }

    public function testARequestThatNobodyTookIsClosedAfterAWhile(): void
    {
        $old = $this->request('ok', '-2 hours');

        // the job is not due either: nothing starts it
        $results = $this->runner(['ok' => ['schedule' => '0 0 1 1 *']])->runDue(new DateTimeImmutable());
        $this->em->clear();

        self::assertCount(0, $results);
        self::assertSame(CronRun::STATUS_RELEASED, $this->runs->history('ok')[0]->getStatus());
        self::assertSame($old->getId(), $this->runs->history('ok')[0]->getId());
    }

    public function testAFailingJobIsToldToTheOperatorsOnce(): void
    {
        $notifier = new RecordingNotifier();
        $alerts = new AlertChecker(new DoctrineAlertStore($this->em), $notifier, new DueCalculator());
        $runner = $this->runner(['fail' => []], 8192, $alerts);

        $runner->runDue(new DateTimeImmutable());
        self::assertSame(['failed'], $notifier->kinds());
        self::assertSame(3, $notifier->sent[0]->run?->getExitCode());

        // a later round: the job is not due again, and it is the same trouble
        $runner->runDue(new DateTimeImmutable());
        self::assertCount(1, $notifier->sent);
    }

    public function testAJobThatIsWellIsNotToldAbout(): void
    {
        $notifier = new RecordingNotifier();
        $runner = $this->runner(['ok' => []], 8192, new AlertChecker(new DoctrineAlertStore($this->em), $notifier, new DueCalculator()));

        $runner->runDue(new DateTimeImmutable());

        self::assertSame([], $notifier->sent);
    }

    public function testTwoStartsOfTheSameJobDoNotOverlap(): void
    {
        $runner = $this->runner(['slow' => ['timeout' => 1]]);
        $job = new JobRegistry([], ['slow' => ['schedule' => '* * * * *', 'options' => null, 'timeout' => 1, 'enabled' => null, 'command' => null, 'description' => null]])->get('slow');
        self::assertNotNull($job);

        // the lock of the first start is held while it runs: the second one is refused
        $lock = $this->locks->createLock('hgabka_cron.slow');
        self::assertTrue($lock->acquire());
        self::assertNull($runner->runJob($job));
    }

    public function testALockedJobIsNotStarted(): void
    {
        $lock = $this->locks->createLock('hgabka_cron.ok');
        self::assertTrue($lock->acquire());

        self::assertCount(0, $this->runner(['ok' => []])->runDue(new DateTimeImmutable()));
        self::assertNull($this->runs->lastStarted('ok'), 'nothing was recorded');
    }

    public function testATimedOutJobIsStoppedAndRecorded(): void
    {
        $started = microtime(true);
        $run = $this->runner(['slow' => ['timeout' => 1]])->runDue(new DateTimeImmutable())[0]->run;

        self::assertSame(CronRun::STATUS_TIMEOUT, $run->getStatus());
        self::assertLessThan(5, microtime(true) - $started, 'it was not waited for');
    }

    public function testRunJobIsByHandWhateverTheScheduleAndSwitch(): void
    {
        $runner = $this->runner(['ok' => ['schedule' => '0 0 1 1 *', 'enabled' => false]]);
        $job = new JobRegistry([], ['ok' => ['schedule' => '0 0 1 1 *', 'enabled' => false, 'options' => null, 'timeout' => null, 'command' => null, 'description' => null]])->get('ok');
        self::assertNotNull($job);

        $result = $runner->runJob($job);

        self::assertNotNull($result);
        self::assertSame(CronRun::BY_HAND, $result->run->getStartedBy());
        self::assertTrue($result->isOk());
    }

    public function testRunJobTakesTheWaitingRequest(): void
    {
        $runner = $this->runner(['ok' => ['schedule' => '0 0 1 1 *']]);
        $job = new JobRegistry([], ['ok' => ['schedule' => '0 0 1 1 *', 'enabled' => true, 'options' => null, 'timeout' => null, 'command' => null, 'description' => null]])->get('ok');
        self::assertNotNull($job);
        $this->runs->begin(CronRun::queued('ok', 'ok', new DateTimeImmutable()));

        $result = $runner->runJob($job);

        self::assertNotNull($result);
        self::assertTrue($result->isOk());
        self::assertSame([], $this->runs->queued());
        self::assertCount(1, $this->runs->history('ok'));
    }

    public function testStaleRunsAreClosedAsCrashed(): void
    {
        $this->runs->begin(new CronRun('gone', 'gone', CronRun::BY_SCHEDULE, new DateTimeImmutable('-2 days')));

        $this->runner(['ok' => ['timeout' => 60]])->runDue(new DateTimeImmutable());
        $this->em->clear();

        self::assertSame(CronRun::STATUS_CRASHED, $this->runs->history('gone')[0]->getStatus());
    }

    /**
     * @param array<string, array<string, mixed>> $jobs name => settings (command is the name)
     */
    private function runner(array $jobs, int $outputLimit = 8192, ?AlertChecker $alerts = null): JobRunner
    {
        $configured = [];
        foreach ($jobs as $name => $job) {
            $configured[$name] = $job + ['schedule' => '* * * * *', 'options' => null, 'timeout' => null, 'enabled' => null, 'command' => null, 'description' => null, 'manual' => null];
        }
        $due = new DueCalculator();

        return new JobRunner(
            new JobStateResolver(new JobRegistry([], $configured), $this->runs, $this->settings, $due),
            $this->runs,
            $due,
            new ProcessFactory(__DIR__ . '/../Fixtures/console.php', __DIR__, [], PHP_BINARY),
            $this->locks,
            $outputLimit,
            30,
            $alerts,
        );
    }

    private function request(string $job, string $at = 'now'): CronRun
    {
        $run = CronRun::queued($job, $job, new DateTimeImmutable($at));
        $this->runs->begin($run);

        return $run;
    }
}
