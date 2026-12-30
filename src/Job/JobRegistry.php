<?php

namespace Hgabka\CronBundle\Job;

use Cron\CronExpression;
use LogicException;

use function count;
use function in_array;

/**
 * The jobs of the project: what the commands are marked with (#[AsCronJob], collected when the container is built)
 * and what the project says in its configuration (another schedule, off, a job of its own).
 */
class JobRegistry
{
    /** @var null|array<string, JobDefinition> */
    private ?array $jobs = null;

    /** @var list<string> */
    private array $matchedExclusions = [];

    /**
     * @param list<array{name: string, command: string, options: string, schedule: string, timeout: int, enabled: bool, requires: null|string, description: null|string, source: string, manual?: bool, title?: null|string}> $marked
     * @param array<string, array{schedule: null|string, options: null|string, timeout: null|int, enabled: null|bool, command: null|string, description: null|string, manual?: null|bool, title?: null|string}>               $configured
     */
    public function __construct(
        private readonly array $marked = [],
        private readonly array $configured = [],
        /** @var list<string> the names of the jobs that are not jobs here at all (not listed, not run, not told about) */
        private readonly array $excluded = [],
    ) {
    }

    /**
     * @throws LogicException
     *
     * @return array<string, JobDefinition> by the name of the job
     */
    public function all(): array
    {
        if (null !== $this->jobs) {
            return $this->jobs;
        }

        $jobs = [];
        $this->matchedExclusions = [];
        foreach ($this->marked as $mark) {
            if ($this->isExcluded($mark['name'])) {
                continue;
            }
            if (isset($jobs[$mark['name']])) {
                throw new LogicException(sprintf('The cron job "%s" is declared twice (%s and %s): give one of them a name.', $mark['name'], $jobs[$mark['name']]->source, $mark['source']));
            }
            $jobs[$mark['name']] = new JobDefinition($mark['name'], $mark['command'], $mark['options'], $mark['schedule'], $mark['timeout'], $mark['enabled'], $mark['requires'], $mark['description'], $mark['source'], $mark['manual'] ?? true, $mark['title'] ?? null);
        }

        foreach ($this->configured as $name => $config) {
            // the exclusion wins over the configuration of the job (a job that is turned on and excluded is excluded)
            if ($this->isExcluded((string) $name)) {
                continue;
            }
            if (isset($jobs[$name])) {
                $jobs[$name] = $jobs[$name]->with($config['schedule'], $config['options'], $config['timeout'], $config['enabled'], $config['description'], $config['manual'] ?? null, $config['title'] ?? null);

                continue;
            }

            // a job of the project: a command of its own (the name of the job, unless it says another)
            $command = $config['command'] ?? $name;
            if (null === $config['schedule']) {
                throw new LogicException(sprintf('The cron job "%s" is not declared by a command: give it a schedule (hgabka_cron: jobs: "%s": { schedule: "0 * * * *" }), or check the name.', $name, $name));
            }
            $jobs[$name] = new JobDefinition($name, $command, $config['options'] ?? '', $config['schedule'], $config['timeout'] ?? 3600, $config['enabled'] ?? true, null, $config['description'], 'config', $config['manual'] ?? true, $config['title'] ?? null);
        }

        foreach ($jobs as $job) {
            if (!CronExpression::isValidExpression($job->schedule)) {
                throw new LogicException(sprintf('The schedule "%s" of the cron job "%s" is not a cron expression.', $job->schedule, $job->name));
            }
        }

        ksort($jobs);

        return $this->jobs = $jobs;
    }

    /**
     * The names in the exclusion list that no job has: a typo, or the bundle of the job is not installed.
     *
     * @throws LogicException
     *
     * @return list<string>
     */
    public function unmatchedExclusions(): array
    {
        $this->all();

        return array_values(array_diff($this->excluded, $this->matchedExclusions));
    }

    /**
     * @throws LogicException
     */
    public function get(string $name): ?JobDefinition
    {
        return $this->all()[$name] ?? null;
    }

    /**
     * The job a command that was run (by the crontab of the project, by hand) is: the one of the command whose options
     * are all there, the one with the most of them. Null when the command is no job or runs with other options.
     *
     * @param list<string> $arguments the arguments of the run, without the script
     *
     * @throws LogicException
     */
    public function match(string $command, array $arguments): ?JobDefinition
    {
        $best = null;
        $bestCount = -1;

        foreach ($this->all() as $job) {
            if ($job->command !== $command) {
                continue;
            }

            $needed = array_slice($job->arguments(), 1);
            if ([] !== array_diff($needed, $arguments)) {
                continue;
            }

            if (count($needed) > $bestCount) {
                $best = $job;
                $bestCount = count($needed);
            }
        }

        return $best;
    }

    private function isExcluded(string $name): bool
    {
        if (!in_array($name, $this->excluded, true)) {
            return false;
        }
        $this->matchedExclusions[] = $name;

        return true;
    }
}
