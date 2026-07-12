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
     * Active comments on a post, newest first, with authors loaded.
     *
     * @return list<Comment>
     */
    public function findForPost(Post $post): array
    {
        return $this->createQueryBuilder('c')
            ->innerJoin('c.author', 'a')->addSelect('a')
            ->andWhere('c.post = :post')
            ->andWhere('c.deletedAt IS NULL')
            ->setParameter('post', $post)
            ->orderBy('c.createdAt', 'DESC')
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
}
