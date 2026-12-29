<?php

namespace Hgabka\CronBundle\Tests\Command;

use Doctrine\ORM\Tools\SchemaTool;
use Hgabka\CronBundle\Command\ReleaseCommand;
use Hgabka\CronBundle\Command\RunCommand;
use Hgabka\CronBundle\Command\StatusCommand;
use Hgabka\CronBundle\Job\JobRegistry;
use Hgabka\CronBundle\Job\JobStateResolver;
use Hgabka\CronBundle\Repository\DoctrineJobSettingStore;
use Hgabka\CronBundle\Repository\DoctrineRunStore;
use Hgabka\CronBundle\Run\JobRunner;
use Hgabka\CronBundle\Run\ProcessFactory;
use Hgabka\CronBundle\Schedule\DueCalculator;
use Hgabka\CronBundle\Tests\Support\OrmTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

/**
 * Before the migration has made the tables, the commands say so, they do not end in the exception of the database.
 *
 * @coversNothing
 */
class MissingTablesTest extends OrmTestCase
{
    private DoctrineRunStore $runs;

    private JobRegistry $registry;

    private JobStateResolver $states;

    protected function setUp(): void
    {
        parent::setUp();
        new SchemaTool($this->em)->dropSchema($this->em->getMetadataFactory()->getAllMetadata());

        $this->runs = new DoctrineRunStore($this->em);
        $this->registry = new JobRegistry([], ['app:report' => ['schedule' => '* * * * *', 'options' => null, 'timeout' => null, 'enabled' => null, 'command' => null, 'description' => null]]);
        $due = new DueCalculator();
        $this->states = new JobStateResolver($this->registry, $this->runs, new DoctrineJobSettingStore($this->em), $due);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function commands(): iterable
    {
        yield 'run' => ['run'];
        yield 'status' => ['status'];
        yield 'release' => ['release'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('commands')]
    public function testTheCommandSaysTheTablesAreMissing(string $which): void
    {
        $due = new DueCalculator();
        $runner = new JobRunner($this->states, $this->runs, $due, new ProcessFactory('console', __DIR__), new LockFactory(new InMemoryStore()));
        [$command, $input] = match ($which) {
            'run' => [new RunCommand($runner, $this->registry), []],
            'status' => [new StatusCommand($this->states, $this->registry), []],
            'release' => [new ReleaseCommand($this->registry, $this->runs), ['job' => 'app:report']],
        };

        $tester = new CommandTester($command);
        $exit = $tester->execute($input);

        self::assertSame(Command::FAILURE, $exit);
        self::assertStringContainsString('tables of the cron bundle are missing', $tester->getDisplay());
        self::assertStringContainsString('doctrine:migrations:migrate', $tester->getDisplay());
    }
}
