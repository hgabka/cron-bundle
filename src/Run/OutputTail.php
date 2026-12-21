<?php

namespace Hgabka\CronBundle\Run;

use function strlen;

/**
 * The end of what a job wrote, as much as is kept.
 */
final class OutputTail
{
    private string $buffer = '';

    private bool $truncated = false;

    public function __construct(private readonly int $limit)
    {
    }

    public function append(string $chunk): void
    {
        $this->buffer .= $chunk;

        if (strlen($this->buffer) > $this->limit) {
            $this->buffer = substr($this->buffer, -$this->limit);
            $this->truncated = true;
        }
    }

    /** null when the job wrote nothing */
    public function get(): ?string
    {
        if ('' === $this->buffer) {
            return null;
        }

        // a cut in the middle of a multibyte character is not shown as garbage
        $text = $this->truncated ? mb_scrub($this->buffer) : $this->buffer;

        return ($this->truncated ? "…\n" : '') . $text;
    }
}
