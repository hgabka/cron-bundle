<?php

namespace Hgabka\CronBundle\Repository;

use DateTimeImmutable;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Exception\ORMException;
use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\ORMInvalidArgumentException;
use Hgabka\CronBundle\Entity\CronRun;

readonly class DoctrineRunStore implements RunStoreInterface
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    /**
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     */
    public function begin(CronRun $run): void
    {
        $this->em->persist($run);
        $this->em->flush();
    }

    /**
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     */
    public function finish(CronRun $run, string $status, ?int $exitCode, ?string $output, DateTimeImmutable $at): void
    {
        $run->finish($status, $exitCode, $output, $at);
        $this->em->persist($run);
        $this->em->flush();
    }

    /**
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     */
    public function started(CronRun $run, DateTimeImmutable $at): void
    {
        $run->start($at);
        $this->em->persist($run);
        $this->em->flush();
    }

    public function queued(): array
    {
        /** @var list<CronRun> $runs */
        $runs = $this->em->getRepository(CronRun::class)->findBy(['status' => CronRun::STATUS_QUEUED], ['id' => 'ASC']);

        return $runs;
    }

    /**
     * @throws ORMException
     * @throws ORMInvalidArgumentException
     */
    public function closeStaleQueued(DateTimeImmutable $madeBefore, DateTimeImmutable $now): int
    {
        $closed = (int) $this->em->createQuery('UPDATE ' . CronRun::class . ' r SET r.status = :released, r.finishedAt = :now WHERE r.status = :queued AND r.startedAt < :before')
            ->setParameter('released', CronRun::STATUS_RELEASED)
            ->setParameter('queued', CronRun::STATUS_QUEUED)
            ->setParameter('now', $now, 'datetime_immutable')
            ->setParameter('before', $madeBefore, 'datetime_immutable')
            ->execute();
        $this->refreshOpen();

        return $closed;
    }

    /**
     * @throws NonUniqueResultException
     */
    public function lastStarted(string $job): ?DateTimeImmutable
    {
        $row = $this->em->createQueryBuilder()
            ->select('r.startedAt')
            ->from(CronRun::class, 'r')
            ->where('r.job = :job')
            ->andWhere('r.status != :queued')
            ->setParameter('job', $job)
            ->setParameter('queued', CronRun::STATUS_QUEUED)
            ->orderBy('r.startedAt', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $row['startedAt'] ?? null;
    }

    public function lastRuns(array $jobs): array
    {
        if ([] === $jobs) {
            return [];
        }

        /** @var list<CronRun> $runs */
        $runs = $this->em->createQuery(
            'SELECT r FROM ' . CronRun::class . ' r WHERE r.id IN (SELECT MAX(r2.id) FROM ' . CronRun::class . ' r2 WHERE r2.job IN (:jobs) AND r2.status != :queued GROUP BY r2.job)'
        )->setParameter('jobs', $jobs)->setParameter('queued', CronRun::STATUS_QUEUED)->getResult();

        $byJob = [];
        foreach ($runs as $run) {
            $byJob[$run->getJob()] = $run;
        }

        return $byJob;
    }

    public function running(string $job): ?CronRun
    {
        return $this->em->getRepository(CronRun::class)->findOneBy(['job' => $job, 'status' => CronRun::STATUS_RUNNING], ['id' => 'DESC']);
    }

    public function history(string $job, int $limit = 50): array
    {
        return $this->em->getRepository(CronRun::class)->findBy(['job' => $job], ['id' => 'DESC'], $limit);
    }

    /**
     * @throws ORMException
     * @throws ORMInvalidArgumentException
     */
    public function closeStale(DateTimeImmutable $startedBefore, DateTimeImmutable $now): int
    {
        $closed = (int) $this->em->createQuery('UPDATE ' . CronRun::class . ' r SET r.status = :crashed, r.finishedAt = :now WHERE r.status = :running AND r.startedAt < :before')
            ->setParameter('crashed', CronRun::STATUS_CRASHED)
            ->setParameter('running', CronRun::STATUS_RUNNING)
            ->setParameter('now', $now, 'datetime_immutable')
            ->setParameter('before', $startedBefore, 'datetime_immutable')
            ->execute();
        $this->refreshOpen();

        return $closed;
    }

    /**
     * @throws ORMException
     * @throws ORMInvalidArgumentException
     */
    public function release(string $job, DateTimeImmutable $now): int
    {
        $closed = (int) $this->em->createQuery('UPDATE ' . CronRun::class . ' r SET r.status = :released, r.finishedAt = :now WHERE r.status IN (:open) AND r.job = :job')
            ->setParameter('released', CronRun::STATUS_RELEASED)
            ->setParameter('open', [CronRun::STATUS_RUNNING, CronRun::STATUS_QUEUED])
            ->setParameter('job', $job)
            ->setParameter('now', $now, 'datetime_immutable')
            ->execute();
        $this->refreshOpen();

        return $closed;
    }

    public function prune(DateTimeImmutable $before): int
    {
        return (int) $this->em->createQuery('DELETE FROM ' . CronRun::class . ' r WHERE r.startedAt < :before AND r.status != :running')
            ->setParameter('before', $before, 'datetime_immutable')
            ->setParameter('running', CronRun::STATUS_RUNNING)
            ->execute();
    }

    /**
     * A bulk UPDATE does not touch the runs the entity manager has loaded already: they still say "running". Reloads
     * them (the ones that really are running stay as they are, so the runs the runner holds are not detached).
     *
     * @throws ORMException
     * @throws ORMInvalidArgumentException
     */
    private function refreshOpen(): void
    {
        foreach ($this->em->getUnitOfWork()->getIdentityMap()[CronRun::class] ?? [] as $run) {
            if ($run instanceof CronRun && ($run->isRunning() || $run->isQueued())) {
                $this->em->refresh($run);
            }
        }
    }
}
