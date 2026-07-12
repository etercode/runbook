<?php

namespace App\Controller\Admin;

use App\Dto\SessionAdminQuery;
use App\Entity\AccessToken;
use App\Repository\AccessTokenRepository;
use App\Service\AccessTokenManager;
use App\Service\DeviceInfo;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Admin monitoring: login sessions/devices and live page presence.
 */
class MonitorAdminController extends AbstractController
{
    public function __construct(
        private readonly AccessTokenRepository $tokens,
        private readonly AccessTokenManager $tokenManager,
    ) {
    }

    #[Route('/api/admin/sessions', name: 'api_admin_sessions_list', methods: ['GET'])]
    public function sessions(
        #[MapQueryString] SessionAdminQuery $query = new SessionAdminQuery(),
    ): JsonResponse {
        $items = $this->tokens->findForAdmin($query->limit, $query->offset, $query->activeOnly);

        return $this->json([
            'items' => array_map(fn (AccessToken $t) => $this->serialize($t, false), $items),
            'total' => $this->tokens->countForAdmin($query->activeOnly),
        ]);
    }

    #[Route('/api/admin/sessions/{id}', name: 'api_admin_sessions_revoke', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function revoke(int $id): Response
    {
        $token = $this->tokens->find($id);
        if (null === $token || null !== $token->getDeletedAt()) {
            return $this->json(['error' => 'session_not_found'], Response::HTTP_NOT_FOUND);
        }

        $this->tokenManager->revoke($token);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route('/api/admin/live', name: 'api_admin_live', methods: ['GET'])]
    public function live(): JsonResponse
    {
        $items = $this->tokens->findLive(90);

        return $this->json([
            'items' => array_map(fn (AccessToken $t) => $this->serialize($t, true), $items),
            'total' => \count($items),
            'asOf' => (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(AccessToken $token, bool $live): array
    {
        $user = $token->getUser();
        $ua = $token->getUserAgent();
        $label = $token->getDeviceLabel() ?: DeviceInfo::label($ua);
        $active = null === $token->getDeletedAt() && !$token->isExpired();

        $data = [
            'id' => $token->getId(),
            'ipAddress' => $token->getIpAddress(),
            'userAgent' => $ua,
            'device' => $label,
            'path' => $token->getCurrentPath(),
            'lastSeenAt' => $token->getLastSeenAt()?->format(\DateTimeInterface::ATOM),
            'createdAt' => $token->getCreatedAt()?->format(\DateTimeInterface::ATOM),
            'expiresAt' => $token->getExpiresAt()?->format(\DateTimeInterface::ATOM),
            'active' => $active,
            'revoked' => null !== $token->getDeletedAt(),
            'user' => $user ? [
                'id' => $user->getId(),
                'name' => $user->getName(),
                'username' => $user->getUsername(),
                'email' => $user->getEmail(),
                'admin' => $user->isAdmin(),
            ] : null,
        ];

        if ($live) {
            $seen = $token->getLastSeenAt();
            $data['secondsAgo'] = $seen ? max(0, time() - $seen->getTimestamp()) : null;
        }

        return $data;
    }
}
