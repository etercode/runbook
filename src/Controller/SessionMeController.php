<?php

namespace App\Controller;

use App\Entity\AccessToken;
use App\Entity\User;
use App\Repository\AccessTokenRepository;
use App\Service\AccessTokenManager;
use App\Service\DeviceInfo;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Authenticated user: list and revoke their own login sessions/devices.
 */
class SessionMeController extends AbstractController
{
    public function __construct(
        private readonly AccessTokenRepository $tokens,
        private readonly AccessTokenManager $tokenManager,
    ) {
    }

    #[Route('/api/me/sessions', name: 'api_me_sessions_list', methods: ['GET'])]
    public function list(#[CurrentUser] User $user, Request $request): JsonResponse
    {
        $currentId = $this->currentToken($request)?->getId();
        $items = $this->tokens->findActiveForUser($user);

        return $this->json([
            'items' => array_map(
                fn (AccessToken $t) => $this->serialize($t, $currentId === $t->getId()),
                $items,
            ),
        ]);
    }

    #[Route('/api/me/sessions/{id}', name: 'api_me_sessions_revoke', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function revoke(int $id, #[CurrentUser] User $user, Request $request): Response
    {
        $token = $this->tokens->find($id);
        if (
            null === $token
            || null !== $token->getDeletedAt()
            || $token->getUser()?->getId() !== $user->getId()
        ) {
            return $this->json(['error' => 'session_not_found'], Response::HTTP_NOT_FOUND);
        }

        $this->tokenManager->revoke($token);

        $wasCurrent = $this->currentToken($request)?->getId() === $id;

        return $this->json(['current' => $wasCurrent], Response::HTTP_OK);
    }

    /**
     * Sign out every other device; keep the session making this request.
     */
    #[Route('/api/me/sessions/others', name: 'api_me_sessions_revoke_others', methods: ['DELETE'])]
    public function revokeOthers(#[CurrentUser] User $user, Request $request): JsonResponse
    {
        $current = $this->currentToken($request);
        $revoked = $this->tokens->revokeAllForUserExcept($user, $current?->getId());

        return $this->json(['revoked' => $revoked]);
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(AccessToken $token, bool $current): array
    {
        $ua = $token->getUserAgent();
        $label = $token->getDeviceLabel() ?: DeviceInfo::label($ua);
        $active = null === $token->getDeletedAt() && !$token->isExpired();

        return [
            'id' => $token->getId(),
            'ipAddress' => $token->getIpAddress(),
            'device' => $label,
            'userAgent' => $ua,
            'path' => $token->getCurrentPath(),
            'lastSeenAt' => $token->getLastSeenAt()?->format(\DateTimeInterface::ATOM),
            'createdAt' => $token->getCreatedAt()?->format(\DateTimeInterface::ATOM),
            'expiresAt' => $token->getExpiresAt()?->format(\DateTimeInterface::ATOM),
            'active' => $active,
            'current' => $current,
        ];
    }

    private function currentToken(Request $request): ?AccessToken
    {
        $header = $request->headers->get('Authorization', '');
        if (!str_starts_with($header, 'Bearer ')) {
            return null;
        }

        return $this->tokens->findOneByToken(substr($header, 7));
    }
}
