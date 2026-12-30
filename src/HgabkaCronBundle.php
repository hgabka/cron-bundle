<?php

namespace Hgabka\CronBundle;

use DateTimeZone;
use Hgabka\CronBundle\DependencyInjection\Compiler\CronJobPass;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\ParameterNotFoundException;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

use function in_array;
use function is_bool;
use function is_string;

class HgabkaCronBundle extends AbstractBundle
{
    protected string $extensionAlias = 'hgabka_cron';

    /**
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('console')
                    ->info('The console script the jobs are run with')
                    ->defaultValue('%kernel.project_dir%/bin/console')
                    ->cannotBeEmpty()
                ->end()
                ->arrayNode('arguments')
                    ->info('Added to the command line of every job, e.g. ["--env=prod", "--no-debug"]; empty: the environment and the debug mode of the project')
                    ->scalarPrototype()->end()
                    ->defaultValue([])
                ->end()
                ->scalarNode('timezone')
                    ->info('The time zone the schedules are written in, e.g. "Europe/Budapest"; empty: the default time zone of PHP (date.timezone). The times of the runs and of the admin are in the time zone of PHP in any case.')
                    ->defaultNull()
                    ->validate()
                        ->ifTrue(static fn (mixed $v): bool => null !== $v && (!is_string($v) || !in_array($v, DateTimeZone::listIdentifiers(), true)))
                        ->thenInvalid('The time zone %s is unknown (e.g. Europe/Budapest).')
                    ->end()
                ->end()
                ->integerNode('output_limit')
                    ->info('How many bytes of the end of the output of a job are kept (the output may hold personal data: only the admin sees it)')
                    ->defaultValue(8192)
                    ->min(0)
                ->end()
                ->integerNode('retention_days')
                    ->info('The runs older than this are deleted (the last run and the last successful one of a job stay)')
                    ->defaultValue(30)
                    ->min(1)
                ->end()
                ->integerNode('success_retention_days')
                    ->info('The successful runs are deleted sooner: after this many days (not later than retention_days)')
                    ->defaultValue(2)
                    ->min(1)
                ->end()
                ->arrayNode('notify')
                    ->info('Telling the operators when a job fails, times out, crashes or is overdue (once, when the trouble begins). It goes by the mail of the logger bundle.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->enumNode('enabled')
                            ->info('When the notices are sent: always, prod (the debug mode is off), debug or never. Like the mails of the logger bundle, but its switch is not looked at. Without the logger bundle nothing is sent.')
                            ->values(['always', 'prod', 'debug', 'never'])
                            ->defaultValue('prod')
                        ->end()
                        ->arrayNode('recipients')
                            ->info('Who gets the notices; an empty list: the recipients of the logger bundle (its notifier.mails.recipients)')
                            ->scalarPrototype()->end()
                            ->defaultValue(['hgabka@gmail.com'])
                        ->end()
                        ->arrayNode('exclude')
                            ->info('Names of the jobs that are not told about')
                            ->scalarPrototype()->end()
                            ->defaultValue([])
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('exclude')
                    ->info('Names of the jobs (the command and its options, as in the list: "hgabka:email:send-emails") that are not jobs here at all: not listed, not run, not told about. Unlike jobs: { name: false }, which only turns the job off and leaves it in the list.')
                    ->scalarPrototype()->end()
                    ->defaultValue([])
                ->end()
                ->arrayNode('jobs')
                    // the names of the jobs are commands and options ("hgabka:email:send-emails"): a dash in a key stays a dash
                    ->normalizeKeys(false)
                    ->info('Another schedule, off or on, or a job of the project: name => settings. The name of a job is its command and options unless the mark gave another.')
                    ->useAttributeAsKey('name')
                    ->arrayPrototype()
                        ->beforeNormalization()
                            // "hgabka:nodes:cron": false
                            ->ifTrue(static fn (mixed $v): bool => is_bool($v))
                            ->then(static fn (bool $v): array => ['enabled' => $v])
                        ->end()
                        ->children()
                            ->scalarNode('schedule')->defaultNull()->end()
                            ->scalarNode('command')->defaultNull()->info('the console command, when the name of the job is not it')->end()
                            ->scalarNode('options')->defaultNull()->end()
                            ->integerNode('timeout')->defaultNull()->min(1)->end()
                            ->booleanNode('enabled')->defaultNull()->end()
                            ->scalarNode('description')->defaultNull()->end()
                            ->scalarNode('title')->info('a short name for people, shown instead of the command (a translation key of "messages", or a text)')->defaultNull()->end()
                            ->booleanNode('manual')->info('false: the job may not be run by hand ("run now", hgabka:cron:run --job without --force)')->defaultNull()->end()
                        ->end()
                    ->end()
                    ->defaultValue([])
                ->end()
            ->end()
        ;
    }

    /**
     * @param array<string, mixed> $config
     *
     * @throws ParameterNotFoundException
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $arguments = $config['arguments'];
        if ([] === $arguments) {
            $arguments = [sprintf('--env=%s', is_string($env = $builder->getParameter('kernel.environment')) ? $env : 'prod')];
            if (!$builder->getParameter('kernel.debug')) {
                $arguments[] = '--no-debug';
            }
        }

        $container->parameters()
            ->set('hgabka_cron.console', $config['console'])
            ->set('hgabka_cron.arguments', $arguments)
            ->set('hgabka_cron.timezone', $config['timezone'])
            ->set('hgabka_cron.output_limit', $config['output_limit'])
            ->set('hgabka_cron.retention_days', $config['retention_days'])
            ->set('hgabka_cron.success_retention_days', $config['success_retention_days'])
            ->set('hgabka_cron.jobs', $config['jobs'])
            ->set('hgabka_cron.exclude', $config['exclude'])
            ->set('hgabka_cron.notify.enabled', self::notifyEnabled($config['notify']['enabled'], (bool) $builder->getParameter('kernel.debug')))
            ->set('hgabka_cron.notify.recipients', $config['notify']['recipients'])
            ->set('hgabka_cron.notify.exclude', $config['notify']['exclude'])
        ;

        $container->import('../config/services.php');
    }

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->extension('doctrine', [
            'orm' => [
                'mappings' => [
                    'HgabkaCronBundle' => [
                        'type' => 'attribute',
                        'is_bundle' => false,
                        'dir' => __DIR__ . '/Entity',
                        'prefix' => 'Hgabka\CronBundle\Entity',
                    ],
                ],
            ],
        ]);
    }

    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        $container->addCompilerPass(new CronJobPass());
    }

    private static function notifyEnabled(string $when, bool $debug): bool
    {
        return match ($when) {
            'always' => true,
            'prod' => !$debug,
            'debug' => $debug,
            default => false,
        };
    }
}
