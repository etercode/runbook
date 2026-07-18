<?php

namespace App\Controller;

use App\Dto\PostQuery;
use App\Entity\User;
use App\Presenter\PostPresenter;
use App\Repository\CommentRepository;
use App\Repository\PostRepository;
use App\Repository\PostStepRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Public, read-only post endpoints. When a valid access token is sent the
 * viewer's per-post flags (liked, bookmarked) are included, but auth is not
 * required. Authoring lives under /api/admin.
 */
class PostController extends AbstractController
{
    public function __construct(
        private readonly PostRepository $posts,
        private readonly PostStepRepository $steps,
        private readonly CommentRepository $comments,
        private readonly PostPresenter $presenter,
    ) {
    }

    /**
     * Lists published posts with optional search/category filters and
     * pagination, plus the total for the same filters.
     */
    #[Route('/api/posts', name: 'api_posts_list', methods: ['GET'])]
    public function list(
        #[MapQueryString(validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)]
        PostQuery $query = new PostQuery(),
        #[CurrentUser] ?User $viewer = null,
    ): JsonResponse {
        $posts = $this->posts->findPublished($query);

        return $this->json([
            'items' => $this->presenter->list($posts, $viewer),
            'total' => $this->posts->countPublished($query),
        ]);
    }

    /**
     * A single published post by slug, with its ordered steps and comments.
     */
    #[Route('/api/posts/{slug}', name: 'api_posts_show', methods: ['GET'], requirements: ['slug' => '[a-z0-9-]+'])]
    public function show(
        string $slug,
        #[CurrentUser] ?User $viewer = null,
    ): JsonResponse {
        $post = $this->posts->findOnePublishedBySlug($slug);
        if (null === $post) {
            return $this->json(['error' => 'post_not_found'], Response::HTTP_NOT_FOUND);
        }

        $parents = $this->steps->findParentsOf($post);
        $partOfSteps = [];
        foreach ($parents as $parent) {
            $partOfSteps[(int) $parent->getId()] = $this->steps->findOrderedForParent($parent);
        }

        return $this->json($this->presenter->detail(
            $post,
            $this->steps->findOrderedForParent($post),
            $this->comments->findForPost($post),
            $viewer,
            $parents,
            $partOfSteps,
        ));
    }
}
