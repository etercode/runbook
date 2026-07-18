<?php

namespace App\Controller\Admin;

use App\Dto\AddStepRequest;
use App\Dto\CreatePostRequest;
use App\Dto\ReorderStepsRequest;
use App\Dto\UpdatePostRequest;
use App\Dto\UpdateStepNoteRequest;
use App\Entity\Post;
use App\Entity\User;
use App\Presenter\PostPresenter;
use App\Repository\CommentRepository;
use App\Repository\PostRepository;
use App\Repository\PostStepRepository;
use App\Service\ContentException;
use App\Service\ContentManager;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Admin (ROLE_ADMIN) authoring of posts and their steps. Steps are references
 * to other posts (grouping posts into a guide). The same operations the MCP
 * server performs for the AI, exposed over HTTP for the admin UI — both go
 * through {@see ContentManager}.
 */
class PostAdminController extends AbstractController
{
    public function __construct(
        private readonly ContentManager $content,
        private readonly PostRepository $posts,
        private readonly PostStepRepository $steps,
        private readonly CommentRepository $comments,
        private readonly PostPresenter $presenter,
    ) {
    }

    /**
     * All posts including drafts, newest first, paginated.
     */
    #[Route('/api/admin/posts', name: 'api_admin_posts_list', methods: ['GET'])]
    public function list(
        #[MapQueryString] \App\Dto\PaginationQuery $query = new \App\Dto\PaginationQuery(),
        #[CurrentUser] ?User $admin = null,
    ): JsonResponse {
        $posts = $this->posts->findAllForAuthoring($query->limit, $query->offset);

        return $this->json([
            'items' => $this->presenter->list($posts, $admin),
            'total' => $this->posts->countAllForAuthoring(),
        ]);
    }

    /**
     * A single post (draft included) with its ordered steps, for editing.
     */
    #[Route('/api/admin/posts/{id}', name: 'api_admin_posts_show', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function show(int $id, #[CurrentUser] User $admin): JsonResponse
    {
        $post = $this->posts->findOneActiveById($id);
        if (null === $post) {
            return $this->json(['error' => 'post_not_found'], Response::HTTP_NOT_FOUND);
        }

        return $this->json($this->serialize($post, $admin));
    }

    #[Route('/api/admin/posts', name: 'api_admin_posts_create', methods: ['POST'], format: 'json')]
    public function create(
        #[MapRequestPayload] CreatePostRequest $payload,
        #[CurrentUser] User $admin,
    ): JsonResponse {
        try {
            $post = $this->content->createPost(
                $admin,
                $payload->title,
                $payload->summary,
                $payload->body,
                $payload->published,
                $payload->categoryIds,
                $payload->listed,
            );
        } catch (ContentException $e) {
            return $this->error($e);
        }

        return $this->json($this->serialize($post, $admin), Response::HTTP_CREATED);
    }

    #[Route('/api/admin/posts/{id}', name: 'api_admin_posts_update', methods: ['PATCH'], requirements: ['id' => '\d+'], format: 'json')]
    public function update(
        int $id,
        #[MapRequestPayload] UpdatePostRequest $payload,
        #[CurrentUser] User $admin,
    ): JsonResponse {
        $post = $this->posts->findOneActiveById($id);
        if (null === $post) {
            return $this->json(['error' => 'post_not_found'], Response::HTTP_NOT_FOUND);
        }

        try {
            // Admin edit is a full replace: summary/body are cleared when null.
            $this->content->updatePost(
                $post,
                $payload->title,
                $payload->summary,
                $payload->body,
                $payload->published,
                $payload->categoryIds,
                clearSummary: true,
                clearBody: true,
                listed: $payload->listed,
            );
        } catch (ContentException $e) {
            return $this->error($e);
        }

        return $this->json($this->serialize($post, $admin));
    }

    #[Route('/api/admin/posts/{id}', name: 'api_admin_posts_delete', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function delete(int $id): Response
    {
        $post = $this->posts->findOneActiveById($id);
        if (null === $post) {
            return $this->json(['error' => 'post_not_found'], Response::HTTP_NOT_FOUND);
        }

        $this->content->deletePost($post);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    /**
     * Add a step to a guide: either reference an existing post (`childPostId`)
     * or create a new post from the payload and attach it in one call.
     */
    #[Route('/api/admin/posts/{id}/steps', name: 'api_admin_steps_add', methods: ['POST'], requirements: ['id' => '\d+'], format: 'json')]
    public function addStep(
        int $id,
        #[MapRequestPayload] AddStepRequest $payload,
        #[CurrentUser] User $admin,
    ): JsonResponse {
        $parent = $this->posts->findOneActiveById($id);
        if (null === $parent) {
            return $this->json(['error' => 'post_not_found'], Response::HTTP_NOT_FOUND);
        }

        try {
            if (null !== $payload->childPostId) {
                $child = $this->posts->findOneActiveById($payload->childPostId);
                if (null === $child) {
                    return $this->json(['error' => 'child_post_not_found'], Response::HTTP_UNPROCESSABLE_ENTITY);
                }
            } elseif (null !== $payload->title && '' !== trim($payload->title)) {
                // A post created just to be a step defaults to unlisted so it
                // stays out of the main feed; it's still reachable by URL.
                $child = $this->content->createPost(
                    $admin,
                    $payload->title,
                    $payload->summary,
                    $payload->body,
                    true,
                    $payload->categoryIds,
                    listed: false,
                );
            } else {
                return $this->json(['error' => 'childPostId_or_title_required'], Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            $this->content->addStep($parent, $child, $payload->position, $payload->note);
        } catch (ContentException $e) {
            return $this->error($e);
        }

        return $this->json($this->serialize($parent, $admin), Response::HTTP_CREATED);
    }

    #[Route('/api/admin/posts/{id}/steps/{childId}', name: 'api_admin_steps_remove', methods: ['DELETE'], requirements: ['id' => '\d+', 'childId' => '\d+'])]
    public function removeStep(int $id, int $childId, #[CurrentUser] User $admin): JsonResponse
    {
        $parent = $this->posts->findOneActiveById($id);
        $child = $this->posts->findOneActiveById($childId);
        if (null === $parent || null === $child) {
            return $this->json(['error' => 'post_not_found'], Response::HTTP_NOT_FOUND);
        }

        $this->content->removeStep($parent, $child);

        return $this->json($this->serialize($parent, $admin));
    }

    /**
     * Set or clear the guide-specific note on a step.
     */
    #[Route('/api/admin/posts/{id}/steps/{childId}', name: 'api_admin_steps_note', methods: ['PATCH'], requirements: ['id' => '\d+', 'childId' => '\d+'], format: 'json')]
    public function setStepNote(
        int $id,
        int $childId,
        #[MapRequestPayload] UpdateStepNoteRequest $payload,
        #[CurrentUser] User $admin,
    ): JsonResponse {
        $parent = $this->posts->findOneActiveById($id);
        $child = $this->posts->findOneActiveById($childId);
        if (null === $parent || null === $child) {
            return $this->json(['error' => 'post_not_found'], Response::HTTP_NOT_FOUND);
        }

        $this->content->setStepNote($parent, $child, $payload->note);

        return $this->json($this->serialize($parent, $admin));
    }

    #[Route('/api/admin/posts/{id}/steps/order', name: 'api_admin_steps_reorder', methods: ['PATCH'], requirements: ['id' => '\d+'], format: 'json')]
    public function reorderSteps(
        int $id,
        #[MapRequestPayload] ReorderStepsRequest $payload,
        #[CurrentUser] User $admin,
    ): JsonResponse {
        $parent = $this->posts->findOneActiveById($id);
        if (null === $parent) {
            return $this->json(['error' => 'post_not_found'], Response::HTTP_NOT_FOUND);
        }

        $this->content->reorderSteps($parent, $payload->postIds);

        return $this->json($this->serialize($parent, $admin));
    }

    /**
     * Full detail payload (post + step references + comments + parent guides).
     *
     * @return array<string, mixed>
     */
    private function serialize(Post $post, User $admin): array
    {
        $parents = $this->steps->findParentsOf($post);
        $partOfSteps = [];
        foreach ($parents as $parent) {
            $partOfSteps[(int) $parent->getId()] = $this->steps->findOrderedForParent($parent);
        }

        return $this->presenter->detail(
            $post,
            $this->steps->findOrderedForParent($post),
            $this->comments->findForPost($post),
            $admin,
            $parents,
            $partOfSteps,
        );
    }

    private function error(ContentException $e): JsonResponse
    {
        $status = match ($e->errorCode) {
            'category_not_found', 'self_step', 'duplicate_step', 'step_cycle' => Response::HTTP_UNPROCESSABLE_ENTITY,
            'category_slug_taken' => Response::HTTP_CONFLICT,
            default => Response::HTTP_BAD_REQUEST,
        };

        return $this->json(['error' => $e->errorCode, 'message' => $e->getMessage()], $status);
    }
}
