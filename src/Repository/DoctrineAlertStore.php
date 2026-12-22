<?php

namespace Hgabka\CronBundle\Repository;

use DateTimeImmutable;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Exception\ORMException;
use Hgabka\CronBundle\Entity\CronJobAlert;

readonly class DoctrineAlertStore implements AlertStoreInterface
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function kinds(): array
    {
        $kinds = [];
        foreach ($this->em->getRepository(CronJobAlert::class)->findAll() as $alert) {
            $kinds[$alert->getJob()] = $alert->getKind();
        }

        return $kinds;
    }

    /**
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     */
    public function mark(string $job, string $kind, DateTimeImmutable $at): void
    {
        $alert = $this->em->find(CronJobAlert::class, $job);
        if (null === $alert) {
            $this->em->persist(new CronJobAlert($job, $kind, $at));
        } else {
            $alert->renew($kind, $at);
        }
        $this->em->flush();
    }

    /**
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     */
    public function clear(string $job): void
    {
        $alert = $this->em->find(CronJobAlert::class, $job);
        if (null !== $alert) {
            $this->em->remove($alert);
            $this->em->flush();
        }
    }
}
