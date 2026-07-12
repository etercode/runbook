<?php

namespace App\Repository;

use App\Entity\Category;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Category>
 */
class CategoryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Category::class);
    }

    /**
     * All active categories, alphabetical.
     *
     * @return list<Category>
     */
    public function findAllActive(): array
    {
        return $this->createQueryBuilder('c')
            ->andWhere('c.deletedAt IS NULL')
            ->orderBy('c.name', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findOneActiveBySlug(string $slug): ?Category
    {
        return $this->findOneBy(['slug' => $slug, 'deletedAt' => null]);
    }

    public function findOneActiveById(int $id): ?Category
    {
        return $this->findOneBy(['id' => $id, 'deletedAt' => null]);
    }

    public function existsActiveBySlug(string $slug): bool
    {
        return $this->count(['slug' => $slug, 'deletedAt' => null]) > 0;
    }

    /**
     * Load active categories by id, preserving no particular order. Used when
     * assigning a set of categories to a post.
     *
     * @param list<int> $ids
     *
     * @return list<Category>
     */
    public function findActiveByIds(array $ids): array
    {
        if ([] === $ids) {
            return [];
        }

        return $this->createQueryBuilder('c')
            ->andWhere('c.id IN (:ids)')
            ->andWhere('c.deletedAt IS NULL')
            ->setParameter('ids', $ids)
            ->getQuery()
            ->getResult();
    }

    /**
     * Number of published, non-deleted posts per active category id.
     *
     * @return array<int, int> category id => post count
     */
    public function publishedPostCounts(): array
    {
        $rows = $this->createQueryBuilder('c')
            ->select('c.id AS id', 'COUNT(p.id) AS total')
            ->leftJoin('c.posts', 'p', 'WITH', 'p.deletedAt IS NULL AND p.published = true AND p.listed = true')
            ->andWhere('c.deletedAt IS NULL')
            ->groupBy('c.id')
            ->getQuery()
            ->getResult();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(int) $row['id']] = (int) $row['total'];
        }

        return $counts;
    }
}
