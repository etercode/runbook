<?php

namespace App\Repository;

use App\Entity\AccessToken;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<AccessToken>
 */
class AccessTokenRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AccessToken::class);
    }

    public function findOneByToken(string $token): ?AccessToken
    {
        // Soft-deleted (revoked) tokens must not authenticate.
        return $this->findOneBy(['token' => $token, 'deletedAt' => null]);
    }

    public function findOneByRefreshToken(string $refreshToken): ?AccessToken
    {
        return $this->findOneBy(['refreshToken' => $refreshToken, 'deletedAt' => null]);
    }

    /**
     * Soft-delete (revoke) every active token of a user except the given one.
     * Used on password change to log out other sessions while keeping the
     * caller's current session alive. Returns the number of tokens revoked.
     */
    public function revokeAllForUserExcept(User $user, ?int $exceptId): int
    {
        return $this->createQueryBuilder('t')
            ->update()
            ->set('t.deletedAt', ':now')
            ->andWhere('t.user = :user')
            ->andWhere('t.deletedAt IS NULL')
            ->andWhere('t.id != :exceptId')
            ->setParameter('now', new \DateTimeImmutable())
            ->setParameter('user', $user)
            // -1 never matches a real id, so a null "current token" revokes all.
            ->setParameter('exceptId', $exceptId ?? -1)
            ->getQuery()
            ->execute();
    }

    /**
     * Active (non-revoked) sessions for a user, newest login first.
     *
     * @return list<AccessToken>
     */
    public function findActiveForUser(User $user): array
    {
        return $this->createQueryBuilder('t')
            ->andWhere('t.user = :user')
            ->andWhere('t.deletedAt IS NULL')
            ->setParameter('user', $user)
            ->orderBy('t.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Recent sessions for admin (active first), with users loaded.
     *
     * @return list<AccessToken>
     */
    public function findForAdmin(int $limit, int $offset, bool $activeOnly = false): array
    {
        $qb = $this->createQueryBuilder('t')
            ->innerJoin('t.user', 'u')->addSelect('u')
            ->andWhere('u.deletedAt IS NULL')
            ->orderBy('t.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->setFirstResult($offset);

        if ($activeOnly) {
            $qb->andWhere('t.deletedAt IS NULL')
                ->andWhere('t.expiresAt > :now')
                ->setParameter('now', new \DateTimeImmutable());
        }

        return $qb->getQuery()->getResult();
    }

    public function countForAdmin(bool $activeOnly = false): int
    {
        $qb = $this->createQueryBuilder('t')
            ->select('COUNT(t.id)')
            ->innerJoin('t.user', 'u')
            ->andWhere('u.deletedAt IS NULL');

        if ($activeOnly) {
            $qb->andWhere('t.deletedAt IS NULL')
                ->andWhere('t.expiresAt > :now')
                ->setParameter('now', new \DateTimeImmutable());
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * Sessions seen within the last $withinSeconds (live presence).
     *
     * @return list<AccessToken>
     */
    public function findLive(int $withinSeconds = 90): array
    {
        $since = (new \DateTimeImmutable())->modify(sprintf('-%d seconds', max(15, $withinSeconds)));

        return $this->createQueryBuilder('t')
            ->innerJoin('t.user', 'u')->addSelect('u')
            ->andWhere('t.deletedAt IS NULL')
            ->andWhere('u.deletedAt IS NULL')
            ->andWhere('u.bannedAt IS NULL')
            ->andWhere('t.lastSeenAt IS NOT NULL')
            ->andWhere('t.lastSeenAt >= :since')
            ->setParameter('since', $since)
            ->orderBy('t.lastSeenAt', 'DESC')
            ->getQuery()
            ->getResult();
    }
}
