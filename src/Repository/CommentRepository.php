<?php

namespace App\Repository;

use App\Entity\Comment;
use App\Entity\Post;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Comment>
 */
class CommentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Comment::class);
    }

    /**
     * Active comments on a post, oldest first (thread-friendly), with authors loaded.
     *
     * @return list<Comment>
     */
    public function findForPost(Post $post): array
    {
        return $this->createQueryBuilder('c')
            ->innerJoin('c.author', 'a')->addSelect('a')
            ->leftJoin('c.parent', 'p')->addSelect('p')
            ->andWhere('c.post = :post')
            ->andWhere('c.deletedAt IS NULL')
            ->setParameter('post', $post)
            ->orderBy('c.createdAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function countForPost(Post $post): int
    {
        return $this->count(['post' => $post, 'deletedAt' => null]);
    }

    /**
     * Active comment counts keyed by post id, for a set of posts (list view).
     *
     * @param list<int> $postIds
     *
     * @return array<int, int> post id => comment count
     */
    public function countsForPosts(array $postIds): array
    {
        if ([] === $postIds) {
            return [];
        }

        $rows = $this->createQueryBuilder('c')
            ->select('IDENTITY(c.post) AS postId', 'COUNT(c.id) AS total')
            ->andWhere('c.post IN (:ids)')
            ->andWhere('c.deletedAt IS NULL')
            ->setParameter('ids', $postIds)
            ->groupBy('c.post')
            ->getQuery()
            ->getResult();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(int) $row['postId']] = (int) $row['total'];
        }

        return $counts;
    }

    public function findOneActiveById(int $id): ?Comment
    {
        return $this->findOneBy(['id' => $id, 'deletedAt' => null]);
    }

    /**
     * Active comments for admin moderation, newest first.
     *
     * @return list<Comment>
     */
    public function findPaginatedForAdmin(int $limit, int $offset, ?string $q = null): array
    {
        $qb = $this->createQueryBuilder('c')
            ->innerJoin('c.author', 'a')->addSelect('a')
            ->innerJoin('c.post', 'p')->addSelect('p')
            ->leftJoin('c.parent', 'parent')->addSelect('parent')
            ->andWhere('c.deletedAt IS NULL')
            ->orderBy('c.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->setFirstResult($offset);

        if (null !== $q && '' !== trim($q)) {
            $qb->andWhere('LOWER(c.body) LIKE :q OR LOWER(a.name) LIKE :q OR LOWER(a.username) LIKE :q OR LOWER(p.title) LIKE :q')
                ->setParameter('q', '%'.mb_strtolower(trim($q)).'%');
        }

        return $qb->getQuery()->getResult();
    }

    public function countForAdmin(?string $q = null): int
    {
        $qb = $this->createQueryBuilder('c')
            ->select('COUNT(c.id)')
            ->innerJoin('c.author', 'a')
            ->innerJoin('c.post', 'p')
            ->andWhere('c.deletedAt IS NULL');

        if (null !== $q && '' !== trim($q)) {
            $qb->andWhere('LOWER(c.body) LIKE :q OR LOWER(a.name) LIKE :q OR LOWER(a.username) LIKE :q OR LOWER(p.title) LIKE :q')
                ->setParameter('q', '%'.mb_strtolower(trim($q)).'%');
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }
}
