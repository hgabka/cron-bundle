<?php

namespace Hgabka\CronBundle\Admin;

use DateTimeImmutable;
use Exception;
use Hgabka\CronBundle\Controller\CronRunAdminController;
use Hgabka\CronBundle\Entity\CronRun;
use Hgabka\CronBundle\Job\JobState;
use Hgabka\CronBundle\Job\JobStateResolver;
use Hgabka\UtilsBundle\Helper\DateFormats;
use LogicException;
use Override;
use Sonata\AdminBundle\Admin\AbstractAdmin;
use Sonata\AdminBundle\Datagrid\DatagridInterface;
use Sonata\AdminBundle\Datagrid\DatagridMapper;
use Sonata\AdminBundle\Datagrid\ListMapper;
use Sonata\AdminBundle\Route\RouteCollectionInterface;
use Sonata\AdminBundle\Show\ShowMapper;
use Sonata\DoctrineORMAdminBundle\Filter\ChoiceFilter;
use Sonata\DoctrineORMAdminBundle\Filter\StringFilter;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Contracts\Service\Attribute\Required;

/**
 * The jobs (above the list) and the history of their runs. Nothing is created or edited here: "run now" and
 * "turn on / off" are routes of the controller.
 *
 * @extends AbstractAdmin<CronRun>
 */
#[AutoconfigureTag('sonata.admin', [
    'model_class' => CronRun::class,
    'controller' => CronRunAdminController::class,
    'manager_type' => 'orm',
    'group' => 'hg_cron.group',
    'label' => 'hg_cron.admin.label',
    'icon' => '<i class="fa fa-clock"></i>',
    'label_translator_strategy' => 'sonata.admin.label.strategy.underscore',
    'translation_domain' => 'messages',
])]
class CronRunAdmin extends AbstractAdmin
{
    private const string LIST_TEMPLATE = '@HgabkaCron/Admin/list.html.twig';

    private JobStateResolver $states;

    private string $baseListTemplate = '@SonataAdmin/CRUD/base_list.html.twig';

    #[Required]
    public function setStates(JobStateResolver $states): void
    {
        $this->states = $states;
    }

    /**
     * @throws Exception
     *
     * @return array<string, JobState>
     */
    public function getJobStates(): array
    {
        return $this->states->states(new DateTimeImmutable());
    }

    /**
     * The list template of the project (its layout, breadcrumbs, filters), which the list of this admin builds on: not
     * the base of Sonata, that would skip what the project overrides.
     */
    public function getBaseListTemplate(): string
    {
        return $this->baseListTemplate;
    }

    /**
     * A run in a title and a breadcrumb: the job and when it started.
     *
     * @param CronRun $object
     */
    #[Override]
    public function toString(object $object): string
    {
        return sprintf('%s (%s)', $object->getJob(), DateFormats::format($object->getStartedAt(), true));
    }

    #[Override]
    protected function configure(): void
    {
        $registry = $this->getTemplateRegistry();
        $current = $registry->getTemplate('list');
        // configure() may run more than once: the second time the "list" template is ours already, and taking it for
        // the base of the project would make the template extend itself
        if (self::LIST_TEMPLATE !== $current) {
            $this->baseListTemplate = $current;
        }
        $registry->setTemplate('list', self::LIST_TEMPLATE);
    }

    #[Override]
    protected function generateBaseRoutePattern(bool $isChildAdmin = false): string
    {
        return 'cron';
    }

    #[Override]
    protected function configureDefaultSortValues(array &$sortValues): void
    {
        $sortValues[DatagridInterface::SORT_BY] = 'startedAt';
        $sortValues[DatagridInterface::SORT_ORDER] = 'DESC';
    }

    #[Override]
    protected function configureRoutes(RouteCollectionInterface $collection): void
    {
        $collection->clearExcept(['list', 'show']);
        $collection->add('run_now', 'run-now', [], ['_method' => 'POST']);
        $collection->add('toggle', 'toggle', [], ['_method' => 'POST']);
        $collection->add('release', 'release', [], ['_method' => 'POST']);
    }

    #[Override]
    protected function configureBatchActions(array $actions): array
    {
        return [];
    }

    /**
     * @throws LogicException
     */
    #[Override]
    protected function configureListFields(ListMapper $list): void
    {
        $list
            ->add('job', null, ['label' => 'hg_cron.label.job', 'sortable' => true])
            ->add('startedAt', null, ['label' => 'hg_cron.label.started_at', 'sortable' => true, 'template' => '@HgabkaCron/Admin/list_datetime.html.twig'])
            ->add('duration', null, ['label' => 'hg_cron.label.duration', 'template' => '@HgabkaCron/Admin/list_duration.html.twig'])
            ->add('status', null, ['label' => 'hg_cron.label.status', 'sortable' => true, 'template' => '@HgabkaCron/Admin/list_status.html.twig'])
            ->add('startedBy', null, ['label' => 'hg_cron.label.started_by', 'template' => '@HgabkaCron/Admin/list_started_by.html.twig'])
            ->add('exitCode', null, ['label' => 'hg_cron.label.exit_code'])
            ->add(ListMapper::NAME_ACTIONS, null, ['actions' => ['show' => []]])
        ;
    }

    /**
     * @throws LogicException
     */
    #[Override]
    protected function configureDatagridFilters(DatagridMapper $filter): void
    {
        $filter
            ->add('job', StringFilter::class, ['label' => 'hg_cron.label.job'])
            ->add('status', ChoiceFilter::class, [
                'label' => 'hg_cron.label.status',
                'field_type' => ChoiceType::class,
                'field_options' => [
                    'choices' => array_combine(
                        array_map(static fn (string $s): string => 'hg_cron.run_status.' . $s, CronRun::STATUSES),
                        CronRun::STATUSES,
                    ),
                    'choice_translation_domain' => 'messages',
                ],
            ])
        ;
    }

    /**
     * @throws LogicException
     */
    #[Override]
    protected function configureShowFields(ShowMapper $show): void
    {
        $show
            ->with('hg_cron.block.run', ['label' => 'hg_cron.block.run'])
            ->add('job', null, ['label' => 'hg_cron.label.job'])
            ->add('commandLine', null, ['label' => 'hg_cron.label.command_line'])
            ->add('startedAt', null, ['label' => 'hg_cron.label.started_at', 'template' => '@HgabkaCron/Admin/show_datetime.html.twig'])
            ->add('finishedAt', null, ['label' => 'hg_cron.label.finished_at', 'template' => '@HgabkaCron/Admin/show_datetime.html.twig'])
            ->add('status', null, ['label' => 'hg_cron.label.status', 'template' => '@HgabkaCron/Admin/list_status.html.twig'])
            ->add('startedBy', null, ['label' => 'hg_cron.label.started_by', 'template' => '@HgabkaCron/Admin/list_started_by.html.twig'])
            ->add('exitCode', null, ['label' => 'hg_cron.label.exit_code'])
            ->add('output', null, ['label' => 'hg_cron.label.output', 'template' => '@HgabkaCron/Admin/show_output.html.twig'])
            ->end()
        ;
    }
}
