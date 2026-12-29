<?php

namespace Hgabka\CronBundle\Tests\DependencyInjection;

use Hgabka\CronBundle\HgabkaCronBundle;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * The configuration as the extension of the bundle reads it.
 *
 * @coversNothing
 */
class ConfigurationTest extends TestCase
{
    public function testTheNamesOfTheJobsKeepTheirDashes(): void
    {
        $container = $this->load(['jobs' => [
            'hgabka:email:send-emails' => true,
            'hgabka:links:check --external' => ['schedule' => '0 5 * * 0'],
            'app:cleanup' => ['timeout' => 600, 'manual' => false],
        ]]);

        /** @var array<string, array<string, mixed>> $jobs */
        $jobs = $container->getParameter('hgabka_cron.jobs');
        self::assertSame(['hgabka:email:send-emails', 'hgabka:links:check --external', 'app:cleanup'], array_keys($jobs));
        self::assertTrue($jobs['hgabka:email:send-emails']['enabled'], 'a bare true or false is the switch of the job');
        self::assertFalse($jobs['app:cleanup']['manual']);
    }

    public function testTheNoticesAreOnInProductionToTheDefaultRecipient(): void
    {
        $container = $this->load([]);

        self::assertTrue($container->getParameter('hgabka_cron.notify.enabled'));
        self::assertSame(['hgabka@gmail.com'], $container->getParameter('hgabka_cron.notify.recipients'));
        self::assertSame([], $container->getParameter('hgabka_cron.notify.exclude'));
    }

    public function testTheSwitchOfTheNoticesFollowsTheDebugMode(): void
    {
        self::assertFalse($this->load([], true)->getParameter('hgabka_cron.notify.enabled'), 'prod: not from a development machine');
        self::assertTrue($this->load(['notify' => ['enabled' => 'debug']], true)->getParameter('hgabka_cron.notify.enabled'));
        self::assertTrue($this->load(['notify' => ['enabled' => 'always']], true)->getParameter('hgabka_cron.notify.enabled'));
        self::assertFalse($this->load(['notify' => ['enabled' => 'never']])->getParameter('hgabka_cron.notify.enabled'));
    }

    public function testTheRecipientsAreTheirOwn(): void
    {
        $container = $this->load(['notify' => ['recipients' => ['ops@example.com', 'noc@example.com'], 'exclude' => ['hgabka:links:check --external']]]);

        self::assertSame(['ops@example.com', 'noc@example.com'], $container->getParameter('hgabka_cron.notify.recipients'));
        self::assertSame(['hgabka:links:check --external'], $container->getParameter('hgabka_cron.notify.exclude'));
    }

    public function testTheTimeZoneIsThatOfPhpUnlessSaid(): void
    {
        self::assertNull($this->load([])->getParameter('hgabka_cron.timezone'));
        self::assertSame('Europe/Budapest', $this->load(['timezone' => 'Europe/Budapest'])->getParameter('hgabka_cron.timezone'));
    }

    public function testAnUnknownTimeZoneIsAConfigurationError(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load(['timezone' => 'Mars/Olympus']);
    }

    public function testTheExclusionListIsEmptyUnlessSaid(): void
    {
        self::assertSame([], $this->load([])->getParameter('hgabka_cron.exclude'));
        self::assertSame(['hgabka:email:send-emails', 'hgabka:links:check --external'], $this->load(['exclude' => ['hgabka:email:send-emails', 'hgabka:links:check --external']])->getParameter('hgabka_cron.exclude'));
    }

    /**
     * @param array<string, mixed> $config
     */
    private function load(array $config, bool $debug = false): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.environment', 'prod');
        $container->setParameter('kernel.debug', $debug);
        $container->setParameter('kernel.project_dir', '/srv/app');
        $container->setParameter('kernel.logs_dir', '/srv/app/var/log');

        new HgabkaCronBundle()->getContainerExtension()?->load([$config], $container);

        return $container;
    }
}
