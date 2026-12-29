<?php

namespace Hgabka\CronBundle\Tests\Alert;

use DateTimeImmutable;
use Hgabka\CronBundle\Alert\JobAlert;
use Hgabka\CronBundle\Alert\LoggerJobAlertNotifier;
use Hgabka\CronBundle\Entity\CronRun;
use Hgabka\CronBundle\Job\JobDefinition;
use Hgabka\LoggerBundle\Helper\ExceptionNotifier;
use PHPUnit\Framework\TestCase;

/**
 * @coversNothing
 */
class LoggerJobAlertNotifierTest extends TestCase
{
    public function testTheNoticeGoesByTheWarningMailOfTheLogger(): void
    {
        $logger = $this->createMock(ExceptionNotifier::class);
        $logger->expects(self::once())->method('sendWarningMail')->with(
            'Cron job "hgabka:links:check" failed',
            self::callback(static fn (string $body): bool => str_contains($body, 'Exit code: 3') && str_contains($body, 'hgabka:links:check')),
            '[host] Cron job "hgabka:links:check" failed',
            null,
        );

        new LoggerJobAlertNotifier($logger)->notify($this->alert());
    }

    public function testTheRecipientsOfTheCronBundleReplaceThoseOfTheLogger(): void
    {
        $logger = $this->createMock(ExceptionNotifier::class);
        $logger->expects(self::once())->method('sendWarningMail')->with(self::anything(), self::anything(), self::anything(), ['ops@example.com', 'noc@example.com']);

        new LoggerJobAlertNotifier($logger, ['ops@example.com', 'noc@example.com'])->notify($this->alert());
    }

    public function testTheSwitchOfTheLoggerIsNotLookedAt(): void
    {
        // whether the notices are sent is the setting of the cron bundle (notify.enabled)
        $logger = $this->createMock(ExceptionNotifier::class);
        $logger->expects(self::never())->method('isMailSendingEnabled');
        $logger->expects(self::once())->method('sendWarningMail');

        new LoggerJobAlertNotifier($logger)->notify($this->alert());
    }

    public function testTheBodyIsEscapedForTheHtmlOfTheMail(): void
    {
        $job = new JobDefinition('app:<b>x</b>', 'app:x', '', '0 * * * *', 3600, true);
        $logger = $this->createMock(ExceptionNotifier::class);
        $logger->expects(self::once())->method('sendWarningMail')->with(
            self::anything(),
            self::logicalAnd(self::stringContains('&lt;b&gt;'), self::logicalNot(self::stringContains('<b>'))),
            self::anything(),
            self::anything(),
        );

        new LoggerJobAlertNotifier($logger)->notify(new JobAlert($job, JobAlert::OVERDUE, null, new DateTimeImmutable('2026-12-21 13:00:00')));
    }

    private function alert(): JobAlert
    {
        $run = new CronRun('hgabka:links:check', 'hgabka:links:check', CronRun::BY_SCHEDULE, new DateTimeImmutable('2026-12-21 03:30:01'));
        $run->finish(CronRun::STATUS_FAILED, 3, null, new DateTimeImmutable('2026-12-21 03:30:05'));

        return new JobAlert(new JobDefinition('hgabka:links:check', 'hgabka:links:check', '', '30 3 * * *', 3600, true), JobAlert::FAILED, $run);
    }
}
