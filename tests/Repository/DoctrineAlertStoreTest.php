<?php

namespace Hgabka\CronBundle\Tests\Repository;

use DateTimeImmutable;
use Hgabka\CronBundle\Repository\DoctrineAlertStore;
use Hgabka\CronBundle\Tests\Support\OrmTestCase;

/**
 * @coversNothing
 */
class DoctrineAlertStoreTest extends OrmTestCase
{
    public function testMarkRenewAndClear(): void
    {
        $store = new DoctrineAlertStore($this->em);
        self::assertSame([], $store->kinds());

        $store->mark('a', 'failed', new DateTimeImmutable('2026-12-21 10:00:00'));
        $store->mark('b', 'overdue', new DateTimeImmutable('2026-12-21 10:00:00'));
        self::assertSame(['a' => 'failed', 'b' => 'overdue'], $store->kinds());

        // the kind of a trouble that is told already changes (a failure, then a timeout)
        $store->mark('a', 'timeout', new DateTimeImmutable('2026-12-21 11:00:00'));
        $store->clear('b');
        $store->clear('never-told');
        $this->em->clear();

        self::assertSame(['a' => 'timeout'], $store->kinds());
    }
}
