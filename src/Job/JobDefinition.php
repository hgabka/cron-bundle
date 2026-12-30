<?php

namespace Hgabka\CronBundle\Job;

use InvalidArgumentException;

/**
 * A job: a console command with options, and when it runs. It comes from the #[AsCronJob] marks of the commands
 * and from the configuration of the project (see JobRegistry).
 */
final readonly class JobDefinition
{
    /**
     * @param string      $name     the name of the job: the command and its options unless the mark gave another
     * @param string      $command  the name of the console command
     * @param string      $options  added to the command line
     * @param null|string $requires a class the job needs: without it the job is not available
     * @param string      $source   where it was declared: the class of the command, or "config"
     * @param bool        $manual   whether it may be run by hand
     *
     * @throws InvalidArgumentException
     */
    public function __construct(
        public string $name,
        public string $command,
        public string $options,
        public string $schedule,
        public int $timeout,
        public bool $enabled,
        public ?string $requires = null,
        public ?string $description = null,
        public string $source = 'config',
        /** whether it may be run by hand ("run now", hgabka:cron:run --job) */
        public bool $manual = true,
        /** a short name for people; a translation key or a text */
        public ?string $title = null,
    ) {
        if (1 !== preg_match('/^[A-Za-z0-9][A-Za-z0-9:_\-\.]*$/', $command)) {
            throw new InvalidArgumentException(sprintf('"%s" is not the name of a console command.', $command));
        }
    }

    /** what people see: the title, or the name of the job without one */
    public function label(): string
    {
        return null === $this->title || '' === $this->title ? $this->name : $this->title;
    }

    /** the command and the options as they are typed: "hgabka:links:check --external" */
    public function commandLine(): string
    {
        return trim($this->command . ' ' . $this->options);
    }

    /**
     * The arguments of the console script, after its path.
     *
     * @return list<string>
     */
    public function arguments(): array
    {
        preg_match_all('/"[^"]*"|\'[^\']*\'|\S+/', $this->options, $matches);

        return [$this->command, ...array_map(static fn (string $token): string => trim($token, '"\''), $matches[0])];
    }

    /** whether what the job needs is there (an HTTP client, ...) */
    public function isAvailable(): bool
    {
        return null === $this->requires || class_exists($this->requires) || interface_exists($this->requires);
    }

    /**
     * @throws InvalidArgumentException
     */
    public function with(?string $schedule = null, ?string $options = null, ?int $timeout = null, ?bool $enabled = null, ?string $description = null, ?bool $manual = null, ?string $title = null): self
    {
        return new self(
            $this->name,
            $this->command,
            $options ?? $this->options,
            $schedule ?? $this->schedule,
            $timeout ?? $this->timeout,
            $enabled ?? $this->enabled,
            $this->requires,
            $description ?? $this->description,
            $this->source,
            $manual ?? $this->manual,
            $title ?? $this->title,
        );
    }
}
