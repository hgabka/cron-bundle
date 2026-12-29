<?php

namespace Hgabka\CronBundle\Tests\Translations;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * @coversNothing
 */
class TranslationsTest extends TestCase
{
    public function testEveryLocaleHasTheSameKeys(): void
    {
        self::assertEqualsCanonicalizing(array_keys($this->keys('hu')), array_keys($this->keys('en')));
    }

    public function testNoTextIsEmpty(): void
    {
        foreach (['hu', 'en'] as $locale) {
            self::assertSame([], array_keys(array_filter($this->keys($locale), static fn (string $text): bool => '' === trim($text))), $locale);
        }
    }

    /**
     * What Sonata asks for with the underscore label strategy: the breadcrumbs of the admin of CronRun.
     */
    public function testTheKeysOfSonataAreThere(): void
    {
        foreach (['hu', 'en'] as $locale) {
            $keys = $this->keys($locale);
            foreach (['breadcrumb.link_cron_run_list', 'breadcrumb.link_cron_run_show', 'hg_cron.group', 'hg_cron.admin.label', 'hg_cron.block.run'] as $key) {
                self::assertArrayHasKey($key, $keys, $locale);
            }
        }
    }

    /**
     * Every key the templates, the admin and the controller use is translated.
     */
    public function testEveryUsedKeyIsTranslated(): void
    {
        $source = '';
        foreach (array_merge(glob(__DIR__ . '/../../templates/*/*.twig') ?: [], glob(__DIR__ . '/../../src/*/*.php') ?: []) as $file) {
            $source .= file_get_contents($file);
        }

        preg_match_all("/['\"](hg_cron\.[a-z_.]+)['\"]/", $source, $literal);
        // a key that ends with a dot is the start of one that is built (the statuses below)
        $used = array_filter($literal[1], static fn (string $key): bool => !str_ends_with($key, '.'));
        // the keys built from a status or a route: 'hg_cron.job_status.' ~ state.status.value
        $keys = $this->keys('hu');
        foreach (['ok', 'failed', 'overdue', 'running', 'queued', 'disabled', 'unavailable', 'never'] as $status) {
            $used[] = 'hg_cron.job_status.' . $status;
        }
        foreach (['queued', 'running', 'ok', 'failed', 'timeout', 'crashed', 'released'] as $status) {
            $used[] = 'hg_cron.run_status.' . $status;
        }
        foreach (['scheduled', 'manual', 'external'] as $by) {
            $used[] = 'hg_cron.started_by.' . $by;
        }

        $missing = [];
        foreach (array_unique($used) as $key) {
            if (!isset($keys[$key]) && !array_filter(array_keys($keys), static fn (string $k): bool => str_starts_with($k, $key . '.'))) {
                $missing[] = $key;
            }
        }

        self::assertSame([], $missing);
    }

    /**
     * @return array<string, string> the flat keys
     */
    private function keys(string $locale): array
    {
        /** @var array<string, mixed> $tree */
        $tree = Yaml::parseFile(__DIR__ . '/../../translations/messages.' . $locale . '.yaml');
        $flat = [];
        $walk = static function (array $node, string $prefix) use (&$walk, &$flat): void {
            foreach ($node as $key => $value) {
                is_array($value) ? $walk($value, $prefix . $key . '.') : $flat[$prefix . $key] = (string) $value;
            }
        };
        $walk($tree, '');

        return $flat;
    }
}
