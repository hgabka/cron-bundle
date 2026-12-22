<?php

namespace Hgabka\CronBundle\Repository;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Exception\ORMException;
use Hgabka\CronBundle\Entity\CronJobSetting;

readonly class DoctrineJobSettingStore implements JobSettingStoreInterface
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function overrides(): array
    {
        $overrides = [];
        foreach ($this->em->getRepository(CronJobSetting::class)->findAll() as $setting) {
            $overrides[$setting->getJob()] = $setting->isEnabled();
        }

        return $overrides;
    }

    /**
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     */
    public function set(string $job, ?bool $enabled): void
    {
        $setting = $this->em->find(CronJobSetting::class, $job);

        if (null === $enabled) {
            if (null !== $setting) {
                $this->em->remove($setting);
                $this->em->flush();
            }

            return;
        }

        if (null === $setting) {
            $this->em->persist(new CronJobSetting($job, $enabled));
        } else {
            $setting->setEnabled($enabled);
        }
        $this->em->flush();
    }
}
