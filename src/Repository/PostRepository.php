<?php

namespace App\Repository;

use App\Dto\PostQuery;
use App\Entity\Post;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ParameterType;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Post>
 */
class PostRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Post::class);
    }

    /**
     * Published, non-deleted posts matching the filters, newest first.
     *
     * @return list<Post>
     */
    public function findPublished(PostQuery $query): array
    {
        $qb = $this->publishedQueryBuilder();
        $this->applyFilters($qb, $query);

        $qb->orderBy('p.createdAt', 'DESC')
            ->setMaxResults($query->limit)
            ->setFirstResult($query->offset);

        return $qb->getQuery()->getResult();
    }

    /**
     * Total published posts matching the filters, ignoring limit/offset.
     */
    public function countPublished(PostQuery $query): int
    {
        $qb = $this->createQueryBuilder('p')
            ->select('COUNT(DISTINCT p.id)')
            ->andWhere('p.deletedAt IS NULL')
            ->andWhere('p.published = true')
            ->andWhere('p.listed = true');
        $this->applyFilters($qb, $query);

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * A published post by slug, with categories and steps loaded, for the
     * public detail view. Null if missing, deleted or a draft.
     */
    public function findOnePublishedBySlug(string $slug): ?Post
    {
        return $this->createQueryBuilder('p')
            ->leftJoin('p.categories', 'c')->addSelect('c')
            ->andWhere('p.slug = :slug')
            ->andWhere('p.deletedAt IS NULL')
            ->andWhere('p.published = true')
            ->setParameter('slug', $slug)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Any non-deleted post by id (drafts included) — used by authoring and MCP.
     */
    public function findOneActiveById(int $id): ?Post
    {
        return $this->findOneBy(['id' => $id, 'deletedAt' => null]);
    }

    /**
     * Whether a non-deleted post already uses this slug.
     */
    public function existsActiveBySlug(string $slug): bool
    {
        return $this->count(['slug' => $slug, 'deletedAt' => null]) > 0;
    }

    /**
     * Whether a non-deleted post other than $excludedId uses this slug.
     */
    public function existsActiveBySlugExcludingId(string $slug, int $excludedId): bool
    {
        return (int) $this->createQueryBuilder('p')
            ->select('COUNT(p.id)')
            ->andWhere('p.slug = :slug')
            ->andWhere('p.deletedAt IS NULL')
            ->andWhere('p.id != :excludedId')
            ->setParameter('slug', $slug)
            ->setParameter('excludedId', $excludedId)
            ->getQuery()
            ->getSingleScalarResult() > 0;
    }

    /**
     * All non-deleted posts (drafts included), newest first, for authoring.
     *
     * @return list<Post>
     */
    public function findAllForAuthoring(int $limit = 100, int $offset = 0): array
    {
        return $this->createQueryBuilder('p')
            ->andWhere('p.deletedAt IS NULL')
            ->orderBy('p.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery()
            ->getResult();
    }

    public function countAllForAuthoring(): int
    {
        return $this->count(['deletedAt' => null]);
    }

    /**
     * Typo-tolerant search over title, summary, and body using pg_trgm
     * similarity + ILIKE, ranked best-first. If nothing clears the similarity
     * threshold it falls back to the closest posts anyway, so a search never
     * comes back empty (as long as any published+listed posts exist).
     *
     * @return list<Post>
     */
    public function search(string $q, int $limit, int $offset): array
    {
        $ids = $this->searchIds($q, $limit, $offset);
        if ([] === $ids) {
            return [];
        }

        $posts = $this->createQueryBuilder('p')
            ->andWhere('p.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->getQuery()
            ->getResult();

        // Preserve the similarity ranking from the SQL query.
        $byId = [];
        foreach ($posts as $post) {
            $byId[$post->getId()] = $post;
        }

        return array_values(array_filter(array_map(static fn (int $id): ?Post => $byId[$id] ?? null, $ids)));
    }

    /**
     * Number of posts that clear the similarity threshold for $q (used for
     * pagination). Does not include the "closest anyway" fallback.
     */
    public function countSearch(string $q): int
    {
        $sql = 'SELECT COUNT(*) FROM posts
                WHERE deleted_at IS NULL AND published = true AND listed = true
                  AND ('.self::MATCH_CONDITION.')';

        return (int) $this->getEntityManager()->getConnection()
            ->executeQuery($sql, ['like' => '%'.$q.'%', 'q' => $q])
            ->fetchOne();
    }

    /**
     * A "did you mean" suggestion: the title word most similar to the query,
     * returned only when it's a near-miss that differs from what was typed.
     */
    public function suggest(string $q): ?string
    {
        $needle = mb_strtolower(trim($q));
        if ('' === $needle) {
            return null;
        }

        $sql = "SELECT word, similarity(word, :q) AS sim FROM (
                    SELECT DISTINCT unnest(regexp_split_to_array(lower(title), '\\s+')) AS word
                    FROM posts
                    WHERE deleted_at IS NULL AND published = true AND listed = true
                ) w
                WHERE length(word) >= 3
                ORDER BY sim DESC
                LIMIT 1";

        $row = $this->getEntityManager()->getConnection()
            ->executeQuery($sql, ['q' => $needle])
            ->fetchAssociative();

        if (false === $row) {
            return null;
        }

        $word = (string) $row['word'];
        $sim = (float) $row['sim'];

        // Suggest only a genuine near-miss (not an exact hit, not way off).
        return ($sim >= 0.3 && $sim < 1.0 && $word !== $needle) ? $word : null;
    }

    // Match title/summary by similarity or ILIKE; body by ILIKE / word_similarity
    // (full-string similarity is weak on long Markdown bodies).
    private const MATCH_CONDITION = "title ILIKE :like"
        ." OR COALESCE(summary,'') ILIKE :like"
        ." OR COALESCE(body,'') ILIKE :like"
        .' OR similarity(title, :q) > 0.15'
        ." OR similarity(COALESCE(summary,''), :q) > 0.15"
        ." OR word_similarity(:q, COALESCE(body,'')) > 0.4";

    /**
     * @return list<int>
     */
    private function searchIds(string $q, int $limit, int $offset): array
    {
        $conn = $this->getEntityManager()->getConnection();
        $order = "ORDER BY GREATEST(
                    similarity(title, :q),
                    similarity(COALESCE(summary,''), :q),
                    word_similarity(:q, COALESCE(body,''))
                  ) DESC,
                  (title ILIKE :like) DESC,
                  (COALESCE(summary,'') ILIKE :like) DESC,
                  (COALESCE(body,'') ILIKE :like) DESC,
                  created_at DESC";

        $rows = $conn->executeQuery(
            'SELECT id FROM posts
             WHERE deleted_at IS NULL AND published = true AND listed = true
               AND ('.self::MATCH_CONDITION.') '.$order.' LIMIT :limit OFFSET :offset',
            ['like' => '%'.$q.'%', 'q' => $q, 'limit' => $limit, 'offset' => $offset],
            ['limit' => ParameterType::INTEGER, 'offset' => ParameterType::INTEGER],
        )->fetchFirstColumn();

        if ([] !== $rows) {
            return array_map('intval', $rows);
        }

        // Fallback: closest posts regardless of threshold, so search never
        // returns nothing (only on the first page).
        if ($offset > 0) {
            return [];
        }
        $rows = $conn->executeQuery(
            "SELECT id FROM posts
             WHERE deleted_at IS NULL AND published = true AND listed = true
             ORDER BY GREATEST(
               similarity(title, :q),
               similarity(COALESCE(summary,''), :q),
               word_similarity(:q, COALESCE(body,''))
             ) DESC, created_at DESC
             LIMIT :limit",
            ['q' => $q, 'limit' => $limit],
            ['limit' => ParameterType::INTEGER],
        )->fetchFirstColumn();

        return array_map('intval', $rows);
    }

    private function publishedQueryBuilder(): QueryBuilder
    {
        // Categories are intentionally NOT fetch-joined here: this query is
        // paginated (setMaxResults) and fetch-joining a to-many collection with
        // a limit forces Doctrine into slow in-memory pagination. The presenter
        // lazy-loads each post's categories instead. `listed = true` keeps
        // guide-only step posts out of browse surfaces (feed / search /
        // category); they stay reachable by URL and inside their guide.
        return $this->createQueryBuilder('p')
            ->andWhere('p.deletedAt IS NULL')
            ->andWhere('p.published = true')
            ->andWhere('p.listed = true');
    }

    private function applyFilters(QueryBuilder $qb, PostQuery $query): void
    {
        if (null !== $query->q && '' !== trim($query->q)) {
            $qb->andWhere('LOWER(p.title) LIKE :q OR LOWER(COALESCE(p.summary, \'\')) LIKE :q OR LOWER(COALESCE(p.body, \'\')) LIKE :q')
                ->setParameter('q', '%'.strtolower(trim($query->q)).'%');
        }

        if (null !== $query->category && '' !== $query->category) {
            // A separate join so it doesn't collide with the fetch-join alias.
            $qb->innerJoin('p.categories', 'fc')
                ->andWhere('fc.slug = :categorySlug')
                ->andWhere('fc.deletedAt IS NULL')
                ->setParameter('categorySlug', $query->category);
        }
    }
}
