<?php

namespace App\Controller\Admin;

use App\Dto\UpdateAiProviderRequest;
use App\Entity\AiProvider;
use App\Repository\AiProviderRepository;
use App\Service\SecretBox;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Admin configuration of AI providers (keys encrypted at rest).
 */
class AiProviderAdminController extends AbstractController
{
    public function __construct(
        private readonly AiProviderRepository $providers,
        private readonly SecretBox $secrets,
        private readonly EntityManagerInterface $em,
    ) {
    }

    #[Route('/api/admin/ai-providers', name: 'api_admin_ai_providers_list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $this->ensureDefaults();

        return $this->json([
            'items' => array_map($this->serialize(...), $this->providers->findAllOrdered()),
            'catalog' => AiProvider::CATALOG,
        ]);
    }

    #[Route('/api/admin/ai-providers/{name}', name: 'api_admin_ai_providers_update', methods: ['PATCH'], requirements: ['name' => 'gemini|deepseek'], format: 'json')]
    public function update(
        string $name,
        Request $request,
        #[MapRequestPayload] UpdateAiProviderRequest $payload,
    ): JsonResponse {
        $this->ensureDefaults();
        $provider = $this->providers->findOneByName($name);
        if (null === $provider) {
            return $this->json(['error' => 'provider_not_found'], Response::HTTP_NOT_FOUND);
        }

        if (null !== $payload->model) {
            $provider->setModel(trim($payload->model));
        }

        $raw = json_decode($request->getContent() ?: '{}', true);
        if (\is_array($raw) && \array_key_exists('apiKey', $raw)) {
            $key = \is_string($raw['apiKey']) ? $raw['apiKey'] : '';
            $provider->setApiKeyEnc($this->secrets->encrypt($key));
        }

        if (true === $payload->active) {
            foreach ($this->providers->findAllOrdered() as $other) {
                $other->setActive($other->getId() === $provider->getId());
            }
        } elseif (false === $payload->active) {
            $provider->setActive(false);
        }

        $this->em->flush();

        return $this->json($this->serialize($provider));
    }

    /**
     * Ensure gemini + deepseek rows exist (idempotent).
     */
    private function ensureDefaults(): void
    {
        $changed = false;
        foreach (AiProvider::CATALOG as $name => $meta) {
            if (null !== $this->providers->findOneByName($name)) {
                continue;
            }
            $row = (new AiProvider())
                ->setName($name)
                ->setModel((string) $meta['defaultModel'])
                ->setActive(AiProvider::GEMINI === $name);
            $this->em->persist($row);
            $changed = true;
        }
        if ($changed) {
            $this->em->flush();
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(AiProvider $provider): array
    {
        $catalog = AiProvider::CATALOG[$provider->getName()] ?? [];

        return [
            'id' => $provider->getId(),
            'name' => $provider->getName(),
            'label' => $catalog['label'] ?? $provider->getName(),
            'model' => $provider->getModel(),
            'models' => $catalog['models'] ?? [],
            'hasApiKey' => $provider->hasApiKey(),
            'active' => $provider->isActive(),
            'updatedAt' => $provider->getUpdatedAt()?->format(\DateTimeInterface::ATOM),
        ];
    }
}
