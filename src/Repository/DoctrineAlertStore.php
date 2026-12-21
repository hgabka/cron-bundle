<?php

namespace Hgabka\CronBundle\Repository;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Hgabka\CronBundle\Entity\CronJobAlert;

class DoctrineAlertStore implements AlertStoreInterface
{
    public function __construct(private readonly EntityManagerInterface $em)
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

    public function clear(string $job): void
    {
        $alert = $this->em->find(CronJobAlert::class, $job);
        if (null !== $alert) {
            $this->em->remove($alert);
            $this->em->flush();
        }
    }
}
