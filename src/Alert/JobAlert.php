<?php

namespace Hgabka\CronBundle\Alert;

use DateTimeImmutable;
use Hgabka\CronBundle\Entity\CronRun;
use Hgabka\CronBundle\Job\JobDefinition;

/**
 * A notice for the operators: a job is in trouble.
 */
final readonly class JobAlert
{
    /** the last run ended with an error (a non-zero exit code) */
    public const string FAILED = CronRun::STATUS_FAILED;

    /** the last run was stopped: it took longer than the job may */
    public const string TIMEOUT = CronRun::STATUS_TIMEOUT;

    /** the process of the last run is gone and nobody closed the run */
    public const string CRASHED = CronRun::STATUS_CRASHED;

    /** the job did not start at its time */
    public const string OVERDUE = 'overdue';

    /**
     * @param string                 $kind one of the constants
     * @param null|CronRun           $run  the run that went wrong (none for an overdue job)
     * @param null|DateTimeImmutable $slot the time the job should have started at (an overdue job)
     */
    public function __construct(
        public JobDefinition $job,
        public string $kind,
        public ?CronRun $run = null,
        public ?DateTimeImmutable $slot = null,
    ) {
    }

    /** a line that says what happened: the subject of the notice */
    public function summary(): string
    {
        return match ($this->kind) {
            self::TIMEOUT => sprintf('Cron job "%s" timed out', $this->job->name),
            self::CRASHED => sprintf('Cron job "%s" crashed', $this->job->name),
            self::OVERDUE => sprintf('Cron job "%s" is overdue', $this->job->name),
            default => sprintf('Cron job "%s" failed', $this->job->name),
        };
    }

    /** what happened, for the body of the notice (no output of the job: it may hold personal data) */
    public function details(): string
    {
        $lines = [$this->summary() . '.', ''];
        $lines[] = 'Job:      ' . $this->job->name;
        $lines[] = 'Command:  ' . $this->job->commandLine();
        $lines[] = 'Schedule: ' . $this->job->schedule;

        if (null !== $this->run) {
            $lines[] = 'Run:      #' . $this->run->getId() . ', started ' . $this->run->getStartedAt()->format('Y-m-d H:i:s') . ' by ' . $this->run->getStartedBy();
            if (null !== $this->run->getExitCode()) {
                $lines[] = 'Exit code: ' . $this->run->getExitCode();
            }
            if (self::TIMEOUT === $this->kind) {
                $lines[] = sprintf('The job was stopped after its time limit of %d seconds.', $this->job->timeout);
            }
            if (self::CRASHED === $this->kind) {
                $lines[] = 'Its process is gone and nobody closed the run (killed, the server restarted).';
            }
        }

        if (self::OVERDUE === $this->kind && null !== $this->slot) {
            $lines[] = 'It should have started at ' . $this->slot->format('Y-m-d H:i:s T') . ' and did not.';
            $lines[] = 'Is the cron line of the runner there (hgabka:cron:run, every minute), and does it run?';
        }

        $lines[] = '';
        $lines[] = 'The output of the run is in the "Scheduled jobs" page of the admin.';
        $lines[] = 'This notice is sent once; the next one comes when the job is well again and goes wrong again.';

        return implode("\n", $lines);
    }
}
