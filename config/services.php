<?php

use Hgabka\CronBundle\Admin\CronRunAdmin;
use Hgabka\CronBundle\Alert\AlertChecker;
use Hgabka\CronBundle\Alert\JobAlertNotifierInterface;
use Hgabka\CronBundle\Alert\LoggerJobAlertNotifier;
use Hgabka\CronBundle\Alert\NullJobAlertNotifier;
use Hgabka\CronBundle\Job\JobRegistry;
use Hgabka\CronBundle\Repository\AlertStoreInterface;
use Hgabka\CronBundle\Repository\DoctrineAlertStore;
use Hgabka\CronBundle\Repository\DoctrineJobSettingStore;
use Hgabka\CronBundle\Repository\DoctrineRunStore;
use Hgabka\CronBundle\Repository\JobSettingStoreInterface;
use Hgabka\CronBundle\Repository\RunStoreInterface;
use Hgabka\CronBundle\Run\JobRunner;
use Hgabka\CronBundle\Run\ProcessFactory;
use Hgabka\CronBundle\Schedule\DueCalculator;
use Hgabka\CronBundle\SystemCheck\CronCheck;
use Hgabka\LoggerBundle\Helper\ExceptionNotifier;
use Hgabka\UtilsBundle\SystemCheck\SystemCheckInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\FlockStore;

use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

return static function (ContainerConfigurator $container): void {
    $services = $container->services()
        ->defaults()
            ->autowire()
            ->autoconfigure()
    ;

    $services->load('Hgabka\\CronBundle\\', '../src/')
        ->exclude('../src/{Admin,Alert,DependencyInjection,Entity,Job,Run,SystemCheck,HgabkaCronBundle.php}')
    ;

    // the marks of the commands are filled in by the CronJobPass
    $services->set('hgabka_cron.job_registry', JobRegistry::class)
        ->args([[], param('hgabka_cron.jobs'), param('hgabka_cron.exclude')])
    ;
    $services->alias(JobRegistry::class, 'hgabka_cron.job_registry');

    $services->set(DueCalculator::class)->args([param('hgabka_cron.timezone')]);
    $services->set(\Hgabka\CronBundle\Job\JobStateResolver::class);
    $services->set(ProcessFactory::class)
        ->args([param('hgabka_cron.console'), param('kernel.project_dir'), param('hgabka_cron.arguments')])
    ;

    // a lock of this machine: the projects run on one server (a lock between servers is not needed)
    $services->set('hgabka_cron.lock_factory', LockFactory::class)
        ->args([service('hgabka_cron.lock_store')])
    ;
    $services->set('hgabka_cron.lock_store', FlockStore::class);

    // the notice about a job in trouble: by the mail of the logger bundle, when it is there
    if (class_exists(ExceptionNotifier::class)) {
        $services->set(LoggerJobAlertNotifier::class)->args([service(ExceptionNotifier::class), param('hgabka_cron.notify.recipients')]);
        $services->alias(JobAlertNotifierInterface::class, LoggerJobAlertNotifier::class);
    } else {
        $services->set(NullJobAlertNotifier::class);
        $services->alias(JobAlertNotifierInterface::class, NullJobAlertNotifier::class);
    }
    $services->set(AlertChecker::class)
        ->arg('$enabled', param('hgabka_cron.notify.enabled'))
        ->arg('$exclude', param('hgabka_cron.notify.exclude'))
        ->arg('$dispatcher', service('event_dispatcher'))
    ;

    $services->set(JobRunner::class)
        ->arg('$locks', service('hgabka_cron.lock_factory'))
        ->arg('$alerts', service(AlertChecker::class))
        ->arg('$outputLimit', param('hgabka_cron.output_limit'))
        ->arg('$retentionDays', param('hgabka_cron.retention_days'))
        ->arg('$successRetentionDays', param('hgabka_cron.success_retention_days'))
    ;

    $services->set(DoctrineRunStore::class);
    $services->alias(RunStoreInterface::class, DoctrineRunStore::class);
    $services->set(DoctrineAlertStore::class);
    $services->alias(AlertStoreInterface::class, DoctrineAlertStore::class);
    $services->set(DoctrineJobSettingStore::class);
    $services->alias(JobSettingStoreInterface::class, DoctrineJobSettingStore::class);

    // the jobs on the system information page, where the utils bundle has one (8.18)
    if (interface_exists(SystemCheckInterface::class)) {
        $services->set(CronCheck::class)->tag('hgabka_utils.system_check');
    }

    // the Sonata roles come from this service id (not from the class name): ROLE_HG_CRON_ADMIN_JOB_{LIST,VIEW,EDIT,ALL}: LIST and VIEW see the jobs and the runs, EDIT runs a job now and turns it on or off
    $services->set('hg_cron.admin.job', CronRunAdmin::class);
};
