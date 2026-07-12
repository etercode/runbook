<?php

namespace App\Controller;

use App\Dto\PresenceHeartbeatRequest;
use App\Entity\User;
use App\Repository\AccessTokenRepository;
use App\Service\DeviceInfo;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Authenticated clients ping this to report the page they are viewing.
 */
class PresenceController extends AbstractController
{
    #[Route('/api/presence', name: 'api_presence_heartbeat', methods: ['POST'], format: 'json')]
    public function heartbeat(
        Request $request,
        #[MapRequestPayload] PresenceHeartbeatRequest $payload,
        #[CurrentUser] User $user,
        AccessTokenRepository $tokens,
        EntityManagerInterface $em,
    ): JsonResponse {
        $raw = $this->extractBearer($request);
        if (null === $raw) {
            return $this->json(['error' => 'missing_token'], Response::HTTP_UNAUTHORIZED);
        }

        $token = $tokens->findOneByToken($raw);
        if (null === $token || $token->getUser()?->getId() !== $user->getId()) {
            return $this->json(['error' => 'invalid_token'], Response::HTTP_UNAUTHORIZED);
        }

        $ua = substr((string) $request->headers->get('User-Agent'), 0, 255);
        $path = '/' === ($payload->path[0] ?? '') ? $payload->path : '/'.$payload->path;

        $token
            ->setLastSeenAt(new \DateTimeImmutable())
            ->setCurrentPath(substr($path, 0, 500))
            ->setIpAddress($request->getClientIp() ?? $token->getIpAddress())
            ->setUserAgent($ua ?: $token->getUserAgent())
            ->setDeviceLabel(DeviceInfo::label($ua ?: $token->getUserAgent()));

        $em->flush();

        return $this->json(['ok' => true]);
    }

    private function extractBearer(Request $request): ?string
    {
        $header = (string) $request->headers->get('Authorization', '');
        if (preg_match('/^Bearer\s+(\S+)/i', $header, $m)) {
            return $m[1];
        }

        return null;
    }
}
