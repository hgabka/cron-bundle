<?php

namespace Hgabka\CronBundle\Tests\Alert;

use DateTimeImmutable;
use Hgabka\CronBundle\Alert\AlertChecker;
use Hgabka\CronBundle\Alert\JobAlert;
use Hgabka\CronBundle\Alert\JobAlertEvent;
use Hgabka\CronBundle\Alert\JobRecoveredEvent;
use Hgabka\CronBundle\Entity\CronRun;
use Hgabka\CronBundle\Job\JobDefinition;
use Hgabka\CronBundle\Job\JobState;
use Hgabka\CronBundle\Job\JobStatus;
use Hgabka\CronBundle\Schedule\DueCalculator;
use Hgabka\CronBundle\Tests\Support\InMemoryAlertStore;
use Hgabka\CronBundle\Tests\Support\RecordingNotifier;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;

/**
 * @coversNothing
 */
class AlertCheckerTest extends TestCase
{
    private InMemoryAlertStore $store;

    private RecordingNotifier $notifier;

    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->store = new InMemoryAlertStore();
        $this->notifier = new RecordingNotifier();
        $this->now = new DateTimeImmutable('2026-12-21 13:05:00');
    }

    public function testAFailureIsToldOnce(): void
    {
        $failed = $this->states(JobStatus::Failed, $this->makeRun(CronRun::STATUS_FAILED, 3));

        self::assertCount(1, $this->checker()->check($failed, $this->now));
        self::assertSame([JobAlert::FAILED], $this->notifier->kinds());

        // the next minutes, the same trouble: nothing more
        $this->checker()->check($failed, $this->now->modify('+1 minute'));
        $this->checker()->check($failed, $this->now->modify('+2 minutes'));
        self::assertCount(1, $this->notifier->sent);
    }

    public function testATroubleThatBeginsAgainAfterTheJobWasWellIsToldAgain(): void
    {
        $failed = $this->states(JobStatus::Failed, $this->makeRun(CronRun::STATUS_FAILED));
        $checker = $this->checker();

        $checker->check($failed, $this->now);
        $checker->check($this->states(JobStatus::Ok, $this->makeRun(CronRun::STATUS_OK, 0)), $this->now->modify('+1 hour'));
        self::assertSame([], $this->store->told, 'forgotten when it is well');

        $checker->check($failed, $this->now->modify('+2 hours'));
        self::assertCount(2, $this->notifier->sent);
    }

    public function testWhileTheJobRunsOrWaitsTheTroubleIsNotForgotten(): void
    {
        $checker = $this->checker();
        $checker->check($this->states(JobStatus::Failed, $this->makeRun(CronRun::STATUS_FAILED)), $this->now);

        // it runs again, and fails again: the same trouble
        $checker->check($this->states(JobStatus::Running), $this->now->modify('+1 hour'));
        $checker->check($this->states(JobStatus::Queued), $this->now->modify('+1 hour'));
        $checker->check($this->states(JobStatus::Failed, $this->makeRun(CronRun::STATUS_FAILED)), $this->now->modify('+1 hour'));

        self::assertCount(1, $this->notifier->sent);
    }

    public function testATimeoutAndACrashAreToldWithTheirOwnKind(): void
    {
        $this->checker()->check($this->states(JobStatus::Failed, $this->makeRun(CronRun::STATUS_TIMEOUT, null), 'a'), $this->now);
        $this->checker()->check($this->states(JobStatus::Failed, $this->makeRun(CronRun::STATUS_CRASHED, null), 'b'), $this->now);

        self::assertSame([JobAlert::TIMEOUT, JobAlert::CRASHED], $this->notifier->kinds());
    }

    public function testAJobThatIsOverdueIsToldWithTheTimeItMissed(): void
    {
        $this->checker()->check($this->states(JobStatus::Overdue, $this->makeRun(CronRun::STATUS_OK, 0)), $this->now);

        self::assertSame([JobAlert::OVERDUE], $this->notifier->kinds());
        self::assertSame('2026-12-21 13:00:00', $this->notifier->sent[0]->slot?->format('Y-m-d H:i:s'));
        self::assertStringContainsString('runner', $this->notifier->sent[0]->details());
    }

    public function testARunThatWasReleasedByHandIsNotATrouble(): void
    {
        $this->checker()->check($this->states(JobStatus::Failed, $this->makeRun(CronRun::STATUS_RELEASED, null)), $this->now);

        self::assertSame([], $this->notifier->sent);
    }

    public function testNothingIsToldForAJobThatNeverRanOrIsWell(): void
    {
        $this->checker()->check($this->states(JobStatus::Never), $this->now);
        $this->checker()->check($this->states(JobStatus::Ok, $this->makeRun(CronRun::STATUS_OK, 0)), $this->now);

        self::assertSame([], $this->notifier->sent);
    }

    public function testExcludedJobsAndAnOffSwitchTellNothing(): void
    {
        $failed = $this->states(JobStatus::Failed, $this->makeRun(CronRun::STATUS_FAILED));

        $this->checker(true, ['app:report'])->check($failed, $this->now);
        $this->checker(false)->check($failed, $this->now);

        self::assertSame([], $this->notifier->sent);
    }

    public function testANoticeThatCouldNotBeSentIsTriedAgainInTheNextRound(): void
    {
        $failed = $this->states(JobStatus::Failed, $this->makeRun(CronRun::STATUS_FAILED));
        $log = [];

        $this->notifier->fail = true;
        $this->checker()->check($failed, $this->now, static function (string $line) use (&$log): void {
            $log[] = $line;
        });
        self::assertSame([], $this->store->told, 'not marked as told');
        self::assertStringContainsString('could not be sent', $log[0]);

        $this->notifier->fail = false;
        $this->checker()->check($failed, $this->now->modify('+1 minute'));
        self::assertCount(1, $this->notifier->sent);
    }

    public function testAJobThatIsTurnedOffIsForgotten(): void
    {
        $checker = $this->checker();
        $checker->check($this->states(JobStatus::Failed, $this->makeRun(CronRun::STATUS_FAILED)), $this->now);
        self::assertNotSame([], $this->store->told);

        $checker->check($this->states(JobStatus::Disabled), $this->now->modify('+1 hour'));

        self::assertSame([], $this->store->told);
    }

    public function testTheNoticeHoldsNoOutputOfTheJob(): void
    {
        $this->checker()->check($this->states(JobStatus::Failed, $this->makeRun(CronRun::STATUS_FAILED, 3)), $this->now);

        $details = $this->notifier->sent[0]->details();
        self::assertStringNotContainsString('secret', $details, 'the output may hold personal data');
        self::assertStringContainsString('Exit code: 3', $details);
        self::assertStringContainsString('app:report', $details);
    }

    public function testTroubleAndRecoveryAreEventsAlsoWithoutMails(): void
    {
        $events = [];
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(JobAlertEvent::class, static function (JobAlertEvent $event) use (&$events): void {
            $events[] = $event->alert->kind;
        });
        $dispatcher->addListener(JobRecoveredEvent::class, static function (JobRecoveredEvent $event) use (&$events): void {
            $events[] = 'recovered ' . $event->job;
        });
        $checker = new AlertChecker($this->store, $this->notifier, new DueCalculator(), false, [], $dispatcher);
        $failed = $this->states(JobStatus::Failed, $this->makeRun(CronRun::STATUS_FAILED));

        self::assertSame([], $checker->check($failed, $this->now));
        $checker->check($failed, $this->now);
        $checker->check($this->states(JobStatus::Ok), $this->now);

        self::assertSame([JobAlert::FAILED, 'recovered app:report'], $events);
        self::assertSame([], $this->notifier->kinds());
    }

    private function checker(bool $enabled = true, array $exclude = []): AlertChecker
    {
        return new AlertChecker($this->store, $this->notifier, new DueCalculator(), $enabled, $exclude);
    }

    private function makeRun(string $status, ?int $exitCode = 1): CronRun
    {
        $run = new CronRun('app:report', 'app:report', CronRun::BY_SCHEDULE, new DateTimeImmutable('2026-12-21 13:00:03'));
        $run->finish($status, $exitCode, 'the output, with a secret', new DateTimeImmutable('2026-12-21 13:00:09'));

        return $run;
    }

    /**
     * @return array<string, JobState>
     */
    private function states(JobStatus $status, ?CronRun $last = null, string $name = 'app:report'): array
    {
        $job = new JobDefinition($name, $name, '', '0 * * * *', 3600, true);

        return [$name => new JobState($job, true, false, true, $last, null, $status, new DateTimeImmutable('2026-12-21 14:00:00'))];
    }
}
