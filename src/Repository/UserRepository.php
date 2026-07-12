<?php

namespace App\Repository;

use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<User>
 */
class UserRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    /**
     * Active users, newest first, paginated (for the admin users list).
     *
     * @return list<User>
     */
    public function findPaginated(int $limit, int $offset): array
    {
        return $this->createQueryBuilder('u')
            ->andWhere('u.deletedAt IS NULL')
            ->orderBy('u.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery()
            ->getResult();
    }

    public function countActive(): int
    {
        return $this->count(['deletedAt' => null]);
    }

    /**
     * Whether a non-soft-deleted user already uses this email.
     * Uses COUNT so we don't hydrate an entity just to test existence.
     */
    public function existsActiveByEmail(string $email): bool
    {
        return $this->count(['email' => $email, 'deletedAt' => null]) > 0;
    }

    /**
     * Whether a non-soft-deleted user already uses this username.
     */
    public function existsActiveByUsername(string $username): bool
    {
        return $this->count(['username' => $username, 'deletedAt' => null]) > 0;
    }

    /**
     * Like existsActiveByUsername(), but ignores the given user id. Used when a
     * user updates their profile so keeping their own username is not a conflict.
     */
    public function existsActiveByUsernameExcludingId(string $username, int $excludedId): bool
    {
        return (int) $this->createQueryBuilder('u')
            ->select('COUNT(u.id)')
            ->andWhere('u.username = :username')
            ->andWhere('u.deletedAt IS NULL')
            ->andWhere('u.id != :excludedId')
            ->setParameter('username', $username)
            ->setParameter('excludedId', $excludedId)
            ->getQuery()
            ->getSingleScalarResult() > 0;
    }
}
