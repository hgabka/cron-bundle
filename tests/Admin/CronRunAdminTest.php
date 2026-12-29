<?php

namespace Hgabka\CronBundle\Tests\Admin;

use DateTimeImmutable;
use Hgabka\CronBundle\Admin\CronRunAdmin;
use Hgabka\CronBundle\Entity\CronRun;
use Locale;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use Sonata\AdminBundle\Templating\MutableTemplateRegistry;

/**
 * @coversNothing
 */
class CronRunAdminTest extends TestCase
{
    public function testARunHasATitleNotTheNameOfTheClass(): void
    {
        $run = new CronRun('hgabka:nodes:cron', 'hgabka:nodes:cron', CronRun::BY_SCHEDULE, new DateTimeImmutable('2026-12-21 12:44:03'));

        Locale::setDefault('hu');

        self::assertSame('hgabka:nodes:cron (2026. december 21. 12:44)', $this->admin()->toString($run));
    }

    public function testTheListBuildsOnTheListTemplateOfTheProject(): void
    {
        $admin = $this->admin();
        $this->configure($admin);

        self::assertSame('admin_layout/base_list.html.twig', $admin->getBaseListTemplate());
        self::assertSame('@HgabkaCron/Admin/list.html.twig', $admin->getTemplateRegistry()->getTemplate('list'));
    }

    /**
     * Sonata may configure the admin more than once. The second time the "list" template is the one of the bundle: it
     * must not become its own base (the template would extend itself and the page never ends).
     */
    public function testConfiguringTwiceKeepsTheTemplateOfTheProjectAsTheBase(): void
    {
        $admin = $this->admin();
        $this->configure($admin);
        $this->configure($admin);

        self::assertSame('admin_layout/base_list.html.twig', $admin->getBaseListTemplate());
    }

    private function admin(): CronRunAdmin
    {
        $admin = new CronRunAdmin('hg_cron.admin.job', CronRun::class, 'controller');
        $admin->setTemplateRegistry(new MutableTemplateRegistry(['list' => 'admin_layout/base_list.html.twig']));

        return $admin;
    }

    private function configure(CronRunAdmin $admin): void
    {
        new ReflectionMethod($admin, 'configure')->invoke($admin);
    }
}
