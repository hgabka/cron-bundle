<?php

namespace Hgabka\CronBundle\Tests\Templates;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * Every template of the bundle must at least parse (the filters and functions of Sonata and Symfony are stubs).
 *
 * @coversNothing
 */
class TemplateSyntaxTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function templates(): iterable
    {
        foreach (glob(__DIR__ . '/../../templates/*/*.twig') ?: [] as $file) {
            yield basename($file) => [$file];
        }
    }

    #[DataProvider('templates')]
    public function testTheTemplateParses(string $file): void
    {
        $twig = new Environment(new ArrayLoader());
        $twig->addFilter(new TwigFilter('trans', static fn (mixed $value): mixed => $value));
        $twig->addFilter(new TwigFilter('format_datetime', static fn (mixed $value): mixed => $value));
        $twig->addFunction(new TwigFunction('csrf_token', static fn (): string => 'token'));

        $source = (string) file_get_contents($file);
        $twig->parse($twig->tokenize(new \Twig\Source($source, basename($file))));

        $this->addToAssertionCount(1);
    }

    public function testThereAreTemplates(): void
    {
        self::assertNotSame([], iterator_to_array(self::templates()));
    }
}
