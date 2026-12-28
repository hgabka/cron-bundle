<?php

namespace Hgabka\CronBundle\SystemCheck;

use DateTimeImmutable;
use Exception;
use Hgabka\CronBundle\Job\JobStateResolver;
use Hgabka\UtilsBundle\Helper\DateFormats;
use Hgabka\UtilsBundle\SystemCheck\CheckResult;
use Hgabka\UtilsBundle\SystemCheck\CheckStatus;
use Hgabka\UtilsBundle\SystemCheck\SystemCheckInterface;
use LogicException;

use function count;

/**
 * The jobs on the system information page (utils-bundle). Not a health check: the site works with a failed job.
 */
final readonly class CronCheck implements SystemCheckInterface
{
    public function __construct(private JobStateResolver $states)
    {
    }

    /**
     * @throws Exception
     * @throws LogicException
     */
    public function check(): CheckResult
    {
        $jobs = 0;
        $problems = [];
        $lastStart = null;
        foreach ($this->states->states(new DateTimeImmutable()) as $name => $state) {
            if (!$state->enabled || !$state->available) {
                continue;
            }

            ++$jobs;
            if ($state->status->isProblem()) {
                $problems[] = sprintf('%s (%s)', $name, $state->status->value);
            }
            $started = $state->lastRun?->getStartedAt();
            if (null !== $started && (null === $lastStart || $started > $lastStart)) {
                $lastStart = $started;
            }
        }

        $value = sprintf('%d', $jobs) . (null === $lastStart ? '' : ', ' . DateFormats::format($lastStart, true));

        // nothing has ever run: most likely the line of the crontab is missing
        if (0 < $jobs && null === $lastStart) {
            return new CheckResult('hg_cron.system_check.label', CheckStatus::Warning, $value, 'hg_cron.system_check.never_ran');
        }

        return new CheckResult(
            'hg_cron.system_check.label',
            0 === count($problems) ? CheckStatus::Ok : CheckStatus::Error,
            $value,
            0 === count($problems) ? null : implode(', ', $problems),
        );
    }
}
