<?php

namespace Hgabka\CronBundle\Repository;

use Doctrine\ORM\EntityManagerInterface;
use Hgabka\CronBundle\Entity\CronJobSetting;

class DoctrineJobSettingStore implements JobSettingStoreInterface
{
    public function __construct(private readonly EntityManagerInterface $em)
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
