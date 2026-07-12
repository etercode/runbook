<?php

namespace App\Repository;

use App\Entity\Post;
use App\Entity\PostStep;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<PostStep>
 */
class PostStepRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PostStep::class);
    }

    /**
     * The ordered step links of a guide, with each child post (and its
     * categories) fetch-joined so the presenter doesn't fire a query per step.
     *
     * @return list<PostStep>
     */
    public function findOrderedForParent(Post $parent): array
    {
        return $this->createQueryBuilder('s')
            ->innerJoin('s.child', 'c')->addSelect('c')
            ->leftJoin('c.categories', 'cat')->addSelect('cat')
            ->andWhere('s.parent = :parent')
            ->andWhere('c.deletedAt IS NULL')
            ->setParameter('parent', $parent)
            ->orderBy('s.position', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * The guides that include the given post as a step (its "part of" list).
     * Post is the query root (selecting only a joined alias is rejected in
     * Doctrine ORM 3).
     *
     * @return list<Post>
     */
    public function findParentsOf(Post $child): array
    {
        return $this->getEntityManager()->createQueryBuilder()
            ->select('p')
            ->from(Post::class, 'p')
            ->innerJoin(PostStep::class, 's', 'WITH', 's.parent = p')
            ->andWhere('s.child = :child')
            ->andWhere('p.deletedAt IS NULL')
            ->setParameter('child', $child)
            ->orderBy('p.title', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findOneByParentAndChild(Post $parent, Post $child): ?PostStep
    {
        return $this->findOneBy(['parent' => $parent, 'child' => $child]);
    }

    /**
     * Ids of the direct child posts (steps) of a guide. Cheap lookup used for
     * cycle detection when adding a step.
     *
     * @return list<int>
     */
    public function childPostIds(int $parentId): array
    {
        $rows = $this->createQueryBuilder('s')
            ->select('IDENTITY(s.child) AS childId')
            ->andWhere('s.parent = :parentId')
            ->setParameter('parentId', $parentId)
            ->getQuery()
            ->getResult();

        return array_map(static fn (array $r): int => (int) $r['childId'], $rows);
    }

    public function existsLink(Post $parent, Post $child): bool
    {
        return $this->count(['parent' => $parent, 'child' => $child]) > 0;
    }

    public function nextPosition(Post $parent): int
    {
        $max = $this->createQueryBuilder('s')
            ->select('MAX(s.position)')
            ->andWhere('s.parent = :parent')
            ->setParameter('parent', $parent)
            ->getQuery()
            ->getSingleScalarResult();

        return (int) $max + 1;
    }
}
