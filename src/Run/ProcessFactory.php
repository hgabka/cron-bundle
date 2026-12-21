<?php

namespace Hgabka\CronBundle\Run;

use Hgabka\CronBundle\Job\JobDefinition;
use Symfony\Component\Process\Process;

use const PHP_BINARY;

/**
 * Makes the process of a job: the console of the project with the command and its options. It is only made by the
 * runner, which is a command line process itself, so the PHP of the runner is the PHP of the jobs.
 */
class ProcessFactory
{
    /** the environment variable that tells the process which run it is: the runner records it, the process does not */
    public const string RUN_ENV = 'HGABKA_CRON_RUN';

    /**
     * @param string       $console   the path of bin/console
     * @param string       $workDir   the root of the project
     * @param list<string> $arguments added to every command (the environment: "--env=prod", "--no-debug")
     */
    public function __construct(
        private readonly string $console,
        private readonly string $workDir,
        private readonly array $arguments = [],
        private readonly string $php = PHP_BINARY,
    ) {
    }

    public function create(JobDefinition $job, int $runId): Process
    {
        return new Process(
            [$this->php, $this->console, ...$job->arguments(), '--no-interaction', '--no-ansi', ...$this->arguments],
            $this->workDir,
            [self::RUN_ENV => (string) $runId],
            null,
            (float) $job->timeout,
        );
    }
}
