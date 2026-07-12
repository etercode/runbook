<?php

namespace App\Repository;

use App\Entity\Bookmark;
use App\Entity\Post;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Bookmark>
 */
class BookmarkRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Bookmark::class);
    }

    public function findOneByPostAndUser(Post $post, User $user): ?Bookmark
    {
        return $this->findOneBy(['post' => $post, 'user' => $user]);
    }

    /**
     * Posts the user has bookmarked, most recently bookmarked first. Only
     * published, non-deleted posts are returned.
     *
     * @return list<Post>
     */
    public function findBookmarkedPosts(User $user, int $limit = 50, int $offset = 0): array
    {
        // Post is the query root (Doctrine ORM 3 rejects selecting only a
        // joined alias).
        return $this->getEntityManager()->createQueryBuilder()
            ->select('p')
            ->from(Post::class, 'p')
            ->innerJoin(Bookmark::class, 'b', 'WITH', 'b.post = p')
            ->andWhere('b.user = :user')
            ->andWhere('p.deletedAt IS NULL')
            ->andWhere('p.published = true')
            ->setParameter('user', $user)
            ->orderBy('b.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery()
            ->getResult();
    }

    /**
     * Of the given post ids, which the user has bookmarked.
     *
     * @param list<int> $postIds
     *
     * @return list<int> post ids the user bookmarked
     */
    public function bookmarkedPostIds(User $user, array $postIds): array
    {
        if ([] === $postIds) {
            return [];
        }

        $rows = $this->createQueryBuilder('b')
            ->select('IDENTITY(b.post) AS postId')
            ->andWhere('b.user = :user')
            ->andWhere('b.post IN (:ids)')
            ->setParameter('user', $user)
            ->setParameter('ids', $postIds)
            ->getQuery()
            ->getResult();

        return array_map(static fn (array $r): int => (int) $r['postId'], $rows);
    }
}
