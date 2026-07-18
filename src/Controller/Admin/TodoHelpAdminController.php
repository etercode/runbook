<?php

namespace App\Controller\Admin;

use App\Dto\AskTodoHelpRequest;
use App\Entity\User;
use App\Repository\TodoRepository;
use App\Service\TodoHelpService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Admin-only AI help on a personal todo → creates a published post.
 */
class TodoHelpAdminController extends AbstractController
{
    public function __construct(
        private readonly TodoRepository $todos,
        private readonly TodoHelpService $help,
    ) {
    }

    #[Route('/api/admin/todos/{id}/ask-help', name: 'api_admin_todos_ask_help', methods: ['POST'], requirements: ['id' => '\d+'], format: 'json')]
    public function askHelp(
        int $id,
        #[CurrentUser] User $admin,
        #[MapRequestPayload] AskTodoHelpRequest $payload,
    ): JsonResponse {
        // Ask help runs from the admin's own todos page.
        $todo = $this->todos->findOneActiveForUser($id, $admin);
        if (null === $todo) {
            return $this->json(['error' => 'todo_not_found'], Response::HTTP_NOT_FOUND);
        }

        try {
            $result = $this->help->askHelp($todo, $payload->prompt);
        } catch (\InvalidArgumentException $e) {
            return $this->json(['error' => 'invalid_prompt', 'message' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (\RuntimeException $e) {
            return $this->json(['error' => 'ai_failed', 'message' => $e->getMessage()], Response::HTTP_BAD_GATEWAY);
        }

        $post = $result['post'];

        return $this->json([
            'provider' => $result['provider'],
            'post' => [
                'id' => $post->getId(),
                'slug' => $post->getSlug(),
                'title' => $post->getTitle(),
                'summary' => $post->getSummary(),
            ],
        ], Response::HTTP_CREATED);
    }
}
