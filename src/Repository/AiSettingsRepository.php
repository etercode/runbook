<?php

namespace App\Repository;

use App\Entity\AiSettings;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<AiSettings>
 */
class AiSettingsRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AiSettings::class);
    }

    public function getSingleton(): AiSettings
    {
        $row = $this->find(AiSettings::SINGLETON_ID);
        if (null !== $row) {
            return $row;
        }

        $row = new AiSettings();
        $this->getEntityManager()->persist($row);
        $this->getEntityManager()->flush();

        return $row;
    }
}
