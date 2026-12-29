<?php

namespace Hgabka\CronBundle\Tests\Repository;

use DateTimeImmutable;
use Hgabka\CronBundle\Entity\CronRun;
use Hgabka\CronBundle\Repository\DoctrineJobSettingStore;
use Hgabka\CronBundle\Repository\DoctrineRunStore;
use Hgabka\CronBundle\Tests\Support\OrmTestCase;

/**
 * @coversNothing
 */
class DoctrineRunStoreTest extends OrmTestCase
{
    public function testFinishRecordsTheEnd(): void
    {
        $store = new DoctrineRunStore($this->em);
        $run = $this->makeRun($store, 'a', '2026-12-21 10:00:00');
        self::assertTrue($run->isRunning());

        $store->finish($run, CronRun::STATUS_OK, 0, 'done', new DateTimeImmutable('2026-12-21 10:00:07'));
        $this->em->clear();

        $found = $store->history('a')[0];
        self::assertSame(CronRun::STATUS_OK, $found->getStatus());
        self::assertSame(0, $found->getExitCode());
        self::assertSame('done', $found->getOutput());
        self::assertSame(7, $found->getDuration());
    }

    public function testLastStartedAndLastRunsAreOfTheNewestRun(): void
    {
        $store = new DoctrineRunStore($this->em);
        $this->makeRun($store, 'a', '2026-12-21 08:00:00', CronRun::STATUS_FAILED);
        $newest = $this->makeRun($store, 'a', '2026-12-21 09:00:00', CronRun::STATUS_OK);
        $this->makeRun($store, 'b', '2026-12-21 07:00:00', CronRun::STATUS_OK);

        self::assertSame('2026-12-21 09:00:00', $store->lastStarted('a')?->format('Y-m-d H:i:s'));
        self::assertNull($store->lastStarted('nope'));

        $last = $store->lastRuns(['a', 'b', 'nope']);
        self::assertSame(['a', 'b'], array_keys($last));
        self::assertSame($newest->getId(), $last['a']->getId());
        self::assertSame([], $store->lastRuns([]));
    }

    public function testRunningAndHistory(): void
    {
        $store = new DoctrineRunStore($this->em);
        $this->makeRun($store, 'a', '2026-12-21 08:00:00', CronRun::STATUS_OK);
        self::assertNull($store->running('a'));

        $running = $this->makeRun($store, 'a', '2026-12-21 09:00:00');
        self::assertSame($running->getId(), $store->running('a')?->getId());

        $history = $store->history('a', 10);
        self::assertCount(2, $history);
        self::assertSame($running->getId(), $history[0]->getId(), 'the newest first');
        self::assertCount(1, $store->history('a', 1));
    }

    public function testCloseStaleClosesOnlyOldRunsThatAreRunning(): void
    {
        $store = new DoctrineRunStore($this->em);
        $old = $this->makeRun($store, 'a', '2026-12-19 10:00:00');
        $fresh = $this->makeRun($store, 'a', '2026-12-21 10:00:00');
        $finished = $this->makeRun($store, 'b', '2026-12-19 10:00:00', CronRun::STATUS_OK);

        $closed = $store->closeStale(new DateTimeImmutable('2026-12-21 09:00:00'), new DateTimeImmutable('2026-12-21 10:05:00'));
        $this->em->clear();

        self::assertSame(1, $closed);
        self::assertSame(CronRun::STATUS_CRASHED, $store->history('a')[1]->getStatus());
        self::assertTrue($store->history('a')[0]->isRunning());
        self::assertSame(CronRun::STATUS_OK, $store->history('b')[0]->getStatus());
        self::assertNotNull($old->getId() + $fresh->getId() + $finished->getId());
    }

    public function testReleaseClosesTheRunningRunsOfOneJobOnly(): void
    {
        $store = new DoctrineRunStore($this->em);
        $this->makeRun($store, 'a', '2026-12-21 10:00:00');
        $this->makeRun($store, 'a', '2026-12-21 09:00:00', CronRun::STATUS_OK);
        $this->makeRun($store, 'b', '2026-12-21 10:00:00');

        self::assertSame(1, $store->release('a', new DateTimeImmutable('2026-12-21 10:30:00')));
        self::assertSame(0, $store->release('a', new DateTimeImmutable('2026-12-21 10:31:00')));
        $this->em->clear();

        // the newest (by id) first
        self::assertSame(CronRun::STATUS_OK, $store->history('a')[0]->getStatus());
        self::assertSame(CronRun::STATUS_RELEASED, $store->history('a')[1]->getStatus());
        self::assertTrue($store->history('b')[0]->isRunning());
    }

    public function testAWaitingRequestIsNotARun(): void
    {
        $store = new DoctrineRunStore($this->em);
        $this->makeRun($store, 'a', '2026-12-21 08:00:00', CronRun::STATUS_OK);
        $request = CronRun::queued('a', 'a', new DateTimeImmutable('2026-12-21 09:00:00'));
        $store->begin($request);

        self::assertSame('2026-12-21 08:00:00', $store->lastStarted('a')?->format('Y-m-d H:i:s'), 'the request is no start');
        self::assertSame(CronRun::STATUS_OK, $store->lastRuns(['a'])['a']->getStatus(), 'and no last run');
        self::assertNull($store->running('a'));
        self::assertSame([$request->getId()], array_map(static fn (CronRun $run): ?int => $run->getId(), $store->queued()));
    }

    public function testARequestBecomesARunningRunWhenStarted(): void
    {
        $store = new DoctrineRunStore($this->em);
        $request = CronRun::queued('a', 'a', new DateTimeImmutable('2026-12-21 09:00:00'));
        $store->begin($request);

        $store->started($request, new DateTimeImmutable('2026-12-21 09:01:00'));
        $this->em->clear();

        self::assertSame([], $store->queued());
        $run = $store->running('a');
        self::assertSame('2026-12-21 09:01:00', $run?->getStartedAt()->format('Y-m-d H:i:s'));
    }

    public function testCloseStaleQueuedClosesTheOldRequestsOnly(): void
    {
        $store = new DoctrineRunStore($this->em);
        $store->begin(CronRun::queued('a', 'a', new DateTimeImmutable('2026-12-21 08:00:00')));
        $store->begin(CronRun::queued('b', 'b', new DateTimeImmutable('2026-12-21 10:00:00')));

        self::assertSame(1, $store->closeStaleQueued(new DateTimeImmutable('2026-12-21 09:00:00'), new DateTimeImmutable('2026-12-21 10:05:00')));
        self::assertCount(1, $store->queued());
        self::assertSame('b', $store->queued()[0]->getJob());
    }

    public function testReleaseAlsoCancelsAWaitingRequest(): void
    {
        $store = new DoctrineRunStore($this->em);
        $store->begin(CronRun::queued('a', 'a', new DateTimeImmutable('2026-12-21 08:00:00')));

        self::assertSame(1, $store->release('a', new DateTimeImmutable('2026-12-21 08:30:00')));
        self::assertSame([], $store->queued());
    }

    public function testPruneKeepsTheNewAndTheRunning(): void
    {
        $store = new DoctrineRunStore($this->em);
        $this->makeRun($store, 'a', '2026-11-01 10:00:00', CronRun::STATUS_OK);
        $this->makeRun($store, 'a', '2026-11-02 10:00:00');
        $this->makeRun($store, 'a', '2026-12-20 10:00:00', CronRun::STATUS_OK);

        self::assertSame(1, $store->prune(new DateTimeImmutable('2026-11-21 00:00:00')));
        $this->em->clear();
        self::assertCount(2, $store->history('a'));
    }

    public function testJobSettings(): void
    {
        $settings = new DoctrineJobSettingStore($this->em);
        self::assertSame([], $settings->overrides());

        $settings->set('a', false);
        $settings->set('b', true);
        self::assertSame(['a' => false, 'b' => true], $settings->overrides());

        $settings->set('a', true);
        $settings->set('b', null);
        $settings->set('never-set', null);
        self::assertSame(['a' => true], $settings->overrides());
    }

    public function testSuccessfulRunsGoSoonerAndTheLastOnesStay(): void
    {
        $store = new DoctrineRunStore($this->em);
        $this->makeRun($store, 'often', '2026-12-10 10:00:00', CronRun::STATUS_OK); // goes: old success
        $this->makeRun($store, 'often', '2026-12-10 10:15:00', CronRun::STATUS_FAILED); // stays: failure within 30 days
        $this->makeRun($store, 'often', '2026-12-19 10:00:00', CronRun::STATUS_OK); // goes
        $this->makeRun($store, 'often', '2026-12-20 10:00:00', CronRun::STATUS_OK); // stays: recent
        $this->makeRun($store, 'rarely', '2026-09-01 10:00:00', CronRun::STATUS_OK); // stays: the last successful one
        $this->makeRun($store, 'rarely', '2026-09-02 10:00:00', CronRun::STATUS_FAILED); // stays: the last one

        self::assertSame(2, $store->prune(new DateTimeImmutable('2026-11-21 00:00:00'), new DateTimeImmutable('2026-12-19 12:00:00')));
        $this->em->clear();
        self::assertCount(2, $store->history('often'));
        self::assertCount(2, $store->history('rarely'));
    }

    private function makeRun(DoctrineRunStore $store, string $job, string $at, string $status = CronRun::STATUS_RUNNING): CronRun
    {
        $run = new CronRun($job, $job, CronRun::BY_SCHEDULE, new DateTimeImmutable($at));
        $store->begin($run);
        if (CronRun::STATUS_RUNNING !== $status) {
            $store->finish($run, $status, CronRun::STATUS_OK === $status ? 0 : 1, 'out', new DateTimeImmutable($at . ' +5 seconds'));
        }

        return $run;
    }
}
