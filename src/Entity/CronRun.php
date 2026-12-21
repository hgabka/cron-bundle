<?php

namespace Hgabka\CronBundle\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

/**
 * One run of a job.
 */
#[ORM\Entity]
#[ORM\Table(name: 'hg_cron_run')]
#[ORM\Index(name: 'idx_hg_cron_run_job_started', columns: ['job', 'started_at'])]
#[ORM\Index(name: 'idx_hg_cron_run_started', columns: ['started_at'])]
class CronRun
{
    public const string STATUS_RUNNING = 'running';
    public const string STATUS_OK = 'ok';
    public const string STATUS_FAILED = 'failed';
    public const string STATUS_TIMEOUT = 'timeout';

    /** the process is gone and nobody closed the run (killed, the server restarted) */
    public const string STATUS_CRASHED = 'crashed';

    /** closed by hand: it was stuck as "running" (see RunStoreInterface::release) */
    public const string STATUS_RELEASED = 'released';

    /** asked for (the admin's "run now"), not started yet: the runner starts it in its next round */
    public const string STATUS_QUEUED = 'queued';

    public const array STATUSES = [self::STATUS_QUEUED, self::STATUS_RUNNING, self::STATUS_OK, self::STATUS_FAILED, self::STATUS_TIMEOUT, self::STATUS_CRASHED, self::STATUS_RELEASED];

    /** started by the runner at the time of the job */
    public const string BY_SCHEDULE = 'scheduled';

    /** started by hand: in the admin, or with hgabka:cron:run --job */
    public const string BY_HAND = 'manual';

    /** started by something else, e.g. the crontab of the project; it is only recorded */
    public const string BY_OTHER = 'external';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\Column(length: 191)]
        private string $job,
        #[ORM\Column(name: 'command_line', length: 500)]
        private string $commandLine,
        #[ORM\Column(name: 'started_by', length: 12)]
        private string $startedBy,
        #[ORM\Column(name: 'started_at', type: 'datetime_immutable')]
        private DateTimeImmutable $startedAt,
        #[ORM\Column(nullable: true)]
        private ?int $pid = null,
    ) {
    }

    #[ORM\Column(length: 12)]
    private string $status = self::STATUS_RUNNING;

    #[ORM\Column(name: 'finished_at', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $finishedAt = null;

    #[ORM\Column(name: 'exit_code', type: 'smallint', nullable: true)]
    private ?int $exitCode = null;

    /** the end of what the job wrote (only of the runs the runner started) */
    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $output = null;

    /** a request to run the job now, which the runner takes in its next round */
    public static function queued(string $job, string $commandLine, DateTimeImmutable $at): self
    {
        $run = new self($job, $commandLine, self::BY_HAND, $at);
        $run->status = self::STATUS_QUEUED;

        return $run;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getJob(): string
    {
        return $this->job;
    }

    public function getCommandLine(): string
    {
        return $this->commandLine;
    }

    public function getStartedBy(): string
    {
        return $this->startedBy;
    }

    public function getStartedAt(): DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function getPid(): ?int
    {
        return $this->pid;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function isQueued(): bool
    {
        return self::STATUS_QUEUED === $this->status;
    }

    /** the runner took a queued run: from now on it is running */
    public function start(DateTimeImmutable $at): void
    {
        $this->status = self::STATUS_RUNNING;
        $this->startedAt = $at;
    }

    public function isRunning(): bool
    {
        return self::STATUS_RUNNING === $this->status;
    }

    public function isOk(): bool
    {
        return self::STATUS_OK === $this->status;
    }

    public function getFinishedAt(): ?DateTimeImmutable
    {
        return $this->finishedAt;
    }

    public function getExitCode(): ?int
    {
        return $this->exitCode;
    }

    public function getOutput(): ?string
    {
        return $this->output;
    }

    /** the seconds the run took (until now, while it is running) */
    public function getDuration(?DateTimeImmutable $now = null): int
    {
        $end = $this->finishedAt ?? $now ?? new DateTimeImmutable();

        return max(0, $end->getTimestamp() - $this->startedAt->getTimestamp());
    }

    public function finish(string $status, ?int $exitCode, ?string $output, DateTimeImmutable $at): void
    {
        $this->status = $status;
        $this->exitCode = $exitCode;
        $this->output = $output;
        $this->finishedAt = $at;
    }

    public function setPid(?int $pid): void
    {
        $this->pid = $pid;
    }
}
