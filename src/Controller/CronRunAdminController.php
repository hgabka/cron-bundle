<?php

namespace Hgabka\CronBundle\Controller;

use DateTimeImmutable;
use Exception;
use Hgabka\CronBundle\Admin\CronRunAdmin;
use Hgabka\CronBundle\Entity\CronRun;
use Hgabka\CronBundle\Job\JobDefinition;
use Hgabka\CronBundle\Job\JobRegistry;
use Hgabka\CronBundle\Job\JobStateResolver;
use Hgabka\CronBundle\Repository\JobSettingStoreInterface;
use Hgabka\CronBundle\Repository\RunStoreInterface;
use InvalidArgumentException;
use LogicException;
use Sonata\AdminBundle\Controller\CRUDController;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * @extends CRUDController<CronRun>
 *
 * @property CronRunAdmin $admin
 */
#[AutoconfigureTag('controller.service_arguments')]
class CronRunAdminController extends CRUDController
{
    public const string TOKEN = 'hg_cron_job';

    public function __construct(
        private readonly JobRegistry $registry,
        private readonly JobStateResolver $states,
        private readonly JobSettingStoreInterface $settings,
        private readonly RunStoreInterface $runs,
    ) {
    }

    /**
     * "Run now": the request is only recorded, and the runner starts the job in its next round (the cron line of the
     * project, a minute at most). The web request starts no process: so the job runs with the PHP, the user and the
     * environment of the other jobs, and does not depend on the web server.
     *
     * @throws LogicException
     * @throws AccessDeniedException
     * @throws BadRequestException
     * @throws NotFoundHttpException
     * @throws Exception
     */
    public function runNowAction(Request $request): RedirectResponse
    {
        $job = $this->job($request, 'edit');
        $state = $this->states->states(new DateTimeImmutable())[$job->name];

        if (!$job->manual) {
            $this->addFlash('sonata_flash_error', $this->trans('hg_cron.flash.manual_forbidden', ['%job%' => $this->trans($job->label())]));
        } elseif (!$job->isAvailable()) {
            $this->addFlash('sonata_flash_error', $this->trans('hg_cron.flash.unavailable'));
        } elseif (null !== $state->running) {
            $this->addFlash('sonata_flash_info', $this->trans('hg_cron.flash.running'));
        } elseif ($state->queued) {
            $this->addFlash('sonata_flash_info', $this->trans('hg_cron.flash.already_queued', ['%job%' => $this->trans($job->label())]));
        } else {
            $this->runs->begin(CronRun::queued($job->name, $job->commandLine(), new DateTimeImmutable()));
            $this->addFlash('sonata_flash_success', $this->trans('hg_cron.flash.queued', ['%job%' => $this->trans($job->label())]));
        }

        return $this->backToList();
    }

    /**
     * closes the runs of a job that are stuck as "running": its process is gone, and nothing else would close them yet
     *
     * @throws LogicException
     * @throws AccessDeniedException
     * @throws BadRequestException
     * @throws NotFoundHttpException
     */
    public function releaseAction(Request $request): RedirectResponse
    {
        $job = $this->job($request, 'edit');
        $closed = $this->runs->release($job->name, new DateTimeImmutable());

        $this->addFlash($closed > 0 ? 'sonata_flash_success' : 'sonata_flash_info', $this->trans($closed > 0 ? 'hg_cron.flash.released' : 'hg_cron.flash.nothing_to_release', ['%job%' => $this->trans($job->label())]));

        return $this->backToList();
    }

    /**
     * turns a job on or off (back to what the configuration says when it is set to that)
     *
     * @throws LogicException
     * @throws AccessDeniedException
     * @throws BadRequestException
     * @throws NotFoundHttpException
     */
    public function toggleAction(Request $request): RedirectResponse
    {
        $job = $this->job($request, 'edit');
        $enabled = $this->states->enabled($job);

        // the opposite of what is now; when that is what the configuration says, the override goes away
        $this->settings->set($job->name, $enabled === $job->enabled ? !$enabled : null);
        $this->addFlash('sonata_flash_success', $this->trans($enabled ? 'hg_cron.flash.disabled' : 'hg_cron.flash.enabled', ['%job%' => $this->trans($job->label())]));

        return $this->backToList();
    }

    /**
     * @throws AccessDeniedException
     * @throws BadRequestException
     * @throws NotFoundHttpException
     * @throws LogicException
     */
    private function job(Request $request, string $permission): JobDefinition
    {
        $this->admin->checkAccess($permission);
        if (!$this->isCsrfTokenValid(self::TOKEN, $request->request->getString('_token'))) {
            throw new AccessDeniedException('Invalid CSRF token.');
        }

        $job = $this->registry->get($request->request->getString('job'));
        if (null === $job) {
            throw $this->createNotFoundException('No such job.');
        }

        return $job;
    }

    /**
     * @throws InvalidArgumentException
     */
    private function backToList(): RedirectResponse
    {
        return new RedirectResponse($this->admin->generateUrl('list'));
    }
}
