<?php

namespace Hgabka\CronBundle\Alert;

use Hgabka\LoggerBundle\Helper\ExceptionNotifier;
use Symfony\Component\DependencyInjection\Exception\ServiceCircularReferenceException;
use Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException;
use Symfony\Component\HttpFoundation\Exception\SuspiciousOperationException;

use const ENT_QUOTES;
use const ENT_SUBSTITUTE;

/**
 * The notice goes by the mail of the logger bundle: its sender, return path and format. Who gets it, and whether it is
 * sent at all, is the setting of the cron bundle: the switch of the logger (mails.enabled) is not looked at.
 */
readonly class LoggerJobAlertNotifier implements JobAlertNotifierInterface
{
    /**
     * @param list<string> $recipients empty: the recipients of the logger bundle
     */
    public function __construct(
        private ExceptionNotifier $notifier,
        private array $recipients = [],
    ) {
    }

    /**
     * @throws ServiceCircularReferenceException
     * @throws ServiceNotFoundException
     * @throws SuspiciousOperationException
     */
    public function notify(JobAlert $alert): void
    {
        // the body is put in a <pre> as it is
        $this->notifier->sendWarningMail(
            $alert->summary(),
            htmlspecialchars($alert->details(), ENT_QUOTES | ENT_SUBSTITUTE),
            '[host] ' . $alert->summary(),
            [] === $this->recipients ? null : $this->recipients,
        );
    }
}
