<?php

namespace App\Controller\Admin;

use App\Repository\AiSettingsRepository;
use App\Service\AskHelpPrompt;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Admin view/edit of AI system prompts.
 */
class AiSettingsAdminController extends AbstractController
{
    public function __construct(
        private readonly AiSettingsRepository $settings,
        private readonly AskHelpPrompt $askHelpPrompt,
        private readonly EntityManagerInterface $em,
    ) {
    }

    #[Route('/api/admin/ai-settings', name: 'api_admin_ai_settings_get', methods: ['GET'])]
    public function get(): JsonResponse
    {
        return $this->json($this->serialize());
    }

    #[Route('/api/admin/ai-settings', name: 'api_admin_ai_settings_update', methods: ['PATCH'], format: 'json')]
    public function update(Request $request): JsonResponse
    {
        $raw = json_decode($request->getContent() ?: '{}', true);
        if (!\is_array($raw)) {
            return $this->json(['error' => 'invalid_json'], Response::HTTP_BAD_REQUEST);
        }

        $row = $this->settings->getSingleton();

        if (\array_key_exists('askHelpSystemPrompt', $raw)) {
            $value = $raw['askHelpSystemPrompt'];
            if (null === $value) {
                $row->setAskHelpSystemPrompt(null);
            } elseif (\is_string($value)) {
                if (mb_strlen($value) > 20000) {
                    return $this->json(['error' => 'prompt_too_long', 'message' => 'System prompt must be under 20,000 characters.'], Response::HTTP_UNPROCESSABLE_ENTITY);
                }
                $trimmed = trim($value);
                // Storing the built-in text as custom is pointless — keep default.
                $row->setAskHelpSystemPrompt(
                    '' === $trimmed || $trimmed === AskHelpPrompt::DEFAULT ? null : $trimmed,
                );
            } else {
                return $this->json(['error' => 'invalid_prompt'], Response::HTTP_UNPROCESSABLE_ENTITY);
            }
        }

        $this->em->flush();

        return $this->json($this->serialize());
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(): array
    {
        $custom = $this->askHelpPrompt->customPrompt();

        return [
            'askHelpSystemPrompt' => $this->askHelpPrompt->systemPrompt(),
            'askHelpSystemPromptCustom' => $custom,
            'askHelpSystemPromptDefault' => $this->askHelpPrompt->defaultPrompt(),
            'askHelpSystemPromptIsCustom' => $this->askHelpPrompt->isCustom(),
        ];
    }
}
