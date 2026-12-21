<?php

namespace Hgabka\CronBundle;

use Hgabka\CronBundle\DependencyInjection\Compiler\CronJobPass;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

class HgabkaCronBundle extends AbstractBundle
{
    protected string $extensionAlias = 'hgabka_cron';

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
                ->integerNode('output_limit')
                    ->info('How many bytes of the end of the output of a job are kept (the output may hold personal data: only the admin sees it)')
                    ->defaultValue(8192)
                    ->min(0)
                ->end()
                ->integerNode('retention_days')
                    ->info('The runs older than this are deleted')
                    ->defaultValue(30)
                    ->min(1)
                ->end()
                ->arrayNode('jobs')
                    ->info('Another schedule, off or on, or a job of the project: name => settings. The name of a job is its command and options unless the mark gave another.')
                    ->useAttributeAsKey('name')
                    ->arrayPrototype()
                        ->beforeNormalization()
                            // "hgabka:nodes:cron": false
                            ->ifTrue(static fn (mixed $v): bool => \is_bool($v))
                            ->then(static fn (bool $v): array => ['enabled' => $v])
                        ->end()
                        ->children()
                            ->scalarNode('schedule')->defaultNull()->end()
                            ->scalarNode('command')->defaultNull()->info('the console command, when the name of the job is not it')->end()
                            ->scalarNode('options')->defaultNull()->end()
                            ->integerNode('timeout')->defaultNull()->min(1)->end()
                            ->booleanNode('enabled')->defaultNull()->end()
                            ->scalarNode('description')->defaultNull()->end()
                        ->end()
                    ->end()
                    ->defaultValue([])
                ->end()
            ->end()
        ;
    }

    /**
     * @param array<string, mixed> $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $arguments = $config['arguments'];
        if ([] === $arguments) {
            $arguments = [sprintf('--env=%s', \is_string($env = $builder->getParameter('kernel.environment')) ? $env : 'prod')];
            if (!$builder->getParameter('kernel.debug')) {
                $arguments[] = '--no-debug';
            }
        }

        $container->parameters()
            ->set('hgabka_cron.console', $config['console'])
            ->set('hgabka_cron.arguments', $arguments)
            ->set('hgabka_cron.output_limit', $config['output_limit'])
            ->set('hgabka_cron.retention_days', $config['retention_days'])
            ->set('hgabka_cron.jobs', $config['jobs'])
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
}
