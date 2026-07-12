<?php

namespace App\Repository;

use App\Entity\Post;
use App\Entity\PostLike;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<PostLike>
 */
class PostLikeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PostLike::class);
    }

    public function findOneByPostAndUser(Post $post, User $user): ?PostLike
    {
        return $this->findOneBy(['post' => $post, 'user' => $user]);
    }

    public function countForPost(Post $post): int
    {
        return $this->count(['post' => $post]);
    }

    /**
     * Like counts keyed by post id, for a set of posts (list view).
     *
     * @param list<int> $postIds
     *
     * @return array<int, int> post id => like count
     */
    public function countsForPosts(array $postIds): array
    {
        if ([] === $postIds) {
            return [];
        }

        $rows = $this->createQueryBuilder('l')
            ->select('IDENTITY(l.post) AS postId', 'COUNT(l.id) AS total')
            ->andWhere('l.post IN (:ids)')
            ->setParameter('ids', $postIds)
            ->groupBy('l.post')
            ->getQuery()
            ->getResult();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(int) $row['postId']] = (int) $row['total'];
        }

        return $counts;
    }

    /**
     * Of the given post ids, which the user has liked. Used to set per-post
     * "liked" flags without a query per post.
     *
     * @param list<int> $postIds
     *
     * @return list<int> post ids the user liked
     */
    public function likedPostIds(User $user, array $postIds): array
    {
        if ([] === $postIds) {
            return [];
        }

        $rows = $this->createQueryBuilder('l')
            ->select('IDENTITY(l.post) AS postId')
            ->andWhere('l.user = :user')
            ->andWhere('l.post IN (:ids)')
            ->setParameter('user', $user)
            ->setParameter('ids', $postIds)
            ->getQuery()
            ->getResult();

        return array_map(static fn (array $r): int => (int) $r['postId'], $rows);
    }
}
