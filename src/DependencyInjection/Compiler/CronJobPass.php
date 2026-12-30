<?php

namespace Hgabka\CronBundle\DependencyInjection\Compiler;

use Hgabka\UtilsBundle\Attribute\AsCronJob;
use ReflectionClass;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\OutOfBoundsException;
use Symfony\Component\DependencyInjection\Exception\ParameterNotFoundException;
use Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException;

use function is_string;

/**
 * Collects the #[AsCronJob] marks of the console commands into the job registry.
 */
readonly class CronJobPass implements CompilerPassInterface
{
    /**
     * @throws OutOfBoundsException
     * @throws ParameterNotFoundException
     * @throws ServiceNotFoundException
     */
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition('hgabka_cron.job_registry')) {
            return;
        }

        $marked = [];
        foreach ($container->findTaggedServiceIds('console.command') as $id => $tags) {
            $class = $container->getParameterBag()->resolveValue($container->getDefinition($id)->getClass() ?? $id);
            if (!is_string($class) || !class_exists($class)) {
                continue;
            }

            $attributes = new ReflectionClass($class)->getAttributes(AsCronJob::class);
            if ([] === $attributes) {
                continue;
            }

            $command = $tags[0]['command'] ?? null;
            if (!is_string($command) || '' === $command) {
                continue;
            }

            foreach ($attributes as $attribute) {
                $mark = $attribute->newInstance();
                $line = trim($command . ' ' . $mark->options);
                $marked[] = [
                    'name' => $mark->name ?? $line,
                    'command' => $command,
                    'options' => $mark->options,
                    'schedule' => $mark->schedule,
                    'timeout' => $mark->timeout,
                    'enabled' => $mark->enabled,
                    'requires' => $mark->requires,
                    'description' => $mark->description,
                    'source' => $class,
                    'manual' => $mark->manual,
                    'title' => $mark->title,
                ];
            }
        }

        $container->getDefinition('hgabka_cron.job_registry')->replaceArgument(0, $marked);
    }
}
