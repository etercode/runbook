<?php

namespace App\Controller\Admin;

use App\Dto\PaginationQuery;
use App\Dto\UpdateUserRequest;
use App\Entity\User;
use App\Repository\AccessTokenRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Admin (ROLE_ADMIN) user management: list, grant/revoke admin, ban/unban, delete.
 */
class UserAdminController extends AbstractController
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly EntityManagerInterface $em,
        private readonly AccessTokenRepository $accessTokens,
    ) {
    }

    #[Route('/api/admin/users', name: 'api_admin_users_list', methods: ['GET'])]
    public function list(
        #[MapQueryString] PaginationQuery $query = new PaginationQuery(),
    ): JsonResponse {
        $users = $this->users->findPaginated($query->limit, $query->offset);

        return $this->json([
            'items' => array_map($this->serialize(...), $users),
            'total' => $this->users->countActive(),
        ]);
    }

    #[Route('/api/admin/users/{id}', name: 'api_admin_users_update', methods: ['PATCH'], requirements: ['id' => '\d+'], format: 'json')]
    public function update(
        int $id,
        #[MapRequestPayload] UpdateUserRequest $payload,
        #[CurrentUser] User $me,
    ): JsonResponse {
        $user = $this->users->findOneBy(['id' => $id, 'deletedAt' => null]);
        if (null === $user) {
            return $this->json(['error' => 'user_not_found'], Response::HTTP_NOT_FOUND);
        }
        if ($user->getId() === $me->getId() && !$payload->admin) {
            return $this->json(['error' => 'cannot_demote_self'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $roles = array_values(array_filter($user->getRoles(), static fn (string $r): bool => 'ROLE_USER' !== $r));
        $roles = array_values(array_filter($roles, static fn (string $r): bool => 'ROLE_ADMIN' !== $r));
        if ($payload->admin) {
            $roles[] = 'ROLE_ADMIN';
        }
        $user->setRoles($roles);
        $this->em->flush();

        return $this->json($this->serialize($user));
    }

    #[Route('/api/admin/users/{id}/ban', name: 'api_admin_users_ban', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function ban(int $id, #[CurrentUser] User $me): JsonResponse
    {
        $user = $this->users->findOneBy(['id' => $id, 'deletedAt' => null]);
        if (null === $user) {
            return $this->json(['error' => 'user_not_found'], Response::HTTP_NOT_FOUND);
        }
        if ($user->getId() === $me->getId()) {
            return $this->json(['error' => 'cannot_ban_self'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $user->ban();
        $this->em->flush();
        $this->accessTokens->revokeAllForUserExcept($user, null);

        return $this->json($this->serialize($user));
    }

    #[Route('/api/admin/users/{id}/unban', name: 'api_admin_users_unban', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function unban(int $id): JsonResponse
    {
        $user = $this->users->findOneBy(['id' => $id, 'deletedAt' => null]);
        if (null === $user) {
            return $this->json(['error' => 'user_not_found'], Response::HTTP_NOT_FOUND);
        }

        $user->unban();
        $this->em->flush();

        return $this->json($this->serialize($user));
    }

    #[Route('/api/admin/users/{id}', name: 'api_admin_users_delete', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function delete(int $id, #[CurrentUser] User $me): Response
    {
        $user = $this->users->findOneBy(['id' => $id, 'deletedAt' => null]);
        if (null === $user) {
            return $this->json(['error' => 'user_not_found'], Response::HTTP_NOT_FOUND);
        }
        if ($user->getId() === $me->getId()) {
            return $this->json(['error' => 'cannot_delete_self'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $user->softDelete();
        $this->em->flush();
        $this->accessTokens->revokeAllForUserExcept($user, null);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(User $user): array
    {
        return [
            'id' => $user->getId(),
            'email' => $user->getEmail(),
            'username' => $user->getUsername(),
            'name' => $user->getName(),
            'admin' => $user->isAdmin(),
            'banned' => $user->isBanned(),
            'bannedAt' => $user->getBannedAt()?->format(\DateTimeInterface::ATOM),
            'createdAt' => $user->getCreatedAt()?->format(\DateTimeInterface::ATOM),
        ];
    }
}
