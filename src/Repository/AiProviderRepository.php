<?php

namespace App\Repository;

use App\Entity\AiProvider;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<AiProvider>
 */
class AiProviderRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AiProvider::class);
    }

    /**
     * @return list<AiProvider>
     */
    public function findAllOrdered(): array
    {
        return $this->createQueryBuilder('p')
            ->andWhere('p.deletedAt IS NULL')
            ->orderBy('p.name', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findOneByName(string $name): ?AiProvider
    {
        return $this->findOneBy(['name' => $name, 'deletedAt' => null]);
    }

    public function findActive(): ?AiProvider
    {
        return $this->findOneBy(['active' => true, 'deletedAt' => null]);
    }
}
