<?php

namespace App\Controller;

use App\Dto\CreateTodoRequest;
use App\Dto\TodoQuery;
use App\Dto\UpdateTodoRequest;
use App\Entity\Todo;
use App\Entity\User;
use App\Presenter\TodoPresenter;
use App\Repository\TodoRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Authenticated personal todos. Every route is scoped to the current user.
 */
class TodoController extends AbstractController
{
    public function __construct(
        private readonly TodoRepository $todos,
        private readonly TodoPresenter $presenter,
        private readonly EntityManagerInterface $em,
    ) {
    }

    #[Route('/api/todos', name: 'api_todos_list', methods: ['GET'])]
    public function list(
        #[CurrentUser] User $user,
        #[MapQueryString] TodoQuery $query = new TodoQuery(),
    ): JsonResponse {
        $items = $this->todos->findForUser($user, $query->status, $query->limit, $query->offset);
        $counts = $this->todos->countsByStatus($user);

        return $this->json([
            'items' => $this->presenter->list($items),
            'total' => $this->todos->countForUser($user, $query->status),
            'openCount' => $counts['open'],
            'doneCount' => $counts['done'],
        ]);
    }

    #[Route('/api/todos', name: 'api_todos_create', methods: ['POST'], format: 'json')]
    public function create(
        #[CurrentUser] User $user,
        #[MapRequestPayload] CreateTodoRequest $payload,
    ): JsonResponse {
        $todo = (new Todo())
            ->setUser($user)
            ->setName(trim($payload->name))
            ->setDescription($this->normalizeDescription($payload->description))
            ->setStatus($payload->status ?? Todo::STATUS_OPEN);

        $this->em->persist($todo);
        $this->em->flush();

        return $this->json($this->presenter->one($todo), Response::HTTP_CREATED);
    }

    #[Route('/api/todos/{id}', name: 'api_todos_update', methods: ['PATCH'], requirements: ['id' => '\d+'], format: 'json')]
    public function update(
        int $id,
        Request $request,
        #[CurrentUser] User $user,
        #[MapRequestPayload] UpdateTodoRequest $payload,
    ): JsonResponse {
        $todo = $this->todos->findOneActiveForUser($id, $user);
        if (null === $todo) {
            return $this->json(['error' => 'todo_not_found'], Response::HTTP_NOT_FOUND);
        }

        if (null !== $payload->name) {
            $todo->setName(trim($payload->name));
        }
        if (null !== $payload->status) {
            $todo->setStatus($payload->status);
        }

        $raw = json_decode($request->getContent() ?: '{}', true);
        if (\is_array($raw) && \array_key_exists('description', $raw)) {
            $value = $raw['description'];
            $todo->setDescription($this->normalizeDescription(\is_string($value) ? $value : null));
        }

        $this->em->flush();

        return $this->json($this->presenter->one($todo));
    }

    #[Route('/api/todos/{id}', name: 'api_todos_delete', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function delete(
        int $id,
        #[CurrentUser] User $user,
    ): Response {
        $todo = $this->todos->findOneActiveForUser($id, $user);
        if (null === $todo) {
            return $this->json(['error' => 'todo_not_found'], Response::HTTP_NOT_FOUND);
        }

        $todo->softDelete();
        $this->em->flush();

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    private function normalizeDescription(?string $description): ?string
    {
        if (null === $description) {
            return null;
        }
        $trimmed = trim($description);

        return '' === $trimmed ? null : $trimmed;
    }
}
