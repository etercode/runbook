<?php

namespace App\Controller;

use App\Dto\PostQuery;
use App\Entity\User;
use App\Presenter\CategoryPresenter;
use App\Presenter\PostPresenter;
use App\Repository\CategoryRepository;
use App\Repository\PostRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Public, read-only category endpoints.
 */
class CategoryController extends AbstractController
{
    public function __construct(
        private readonly CategoryRepository $categories,
        private readonly PostRepository $posts,
        private readonly CategoryPresenter $categoryPresenter,
        private readonly PostPresenter $postPresenter,
    ) {
    }

    /**
     * All categories with their published-post counts.
     */
    #[Route('/api/categories', name: 'api_categories_list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        return $this->json([
            'items' => $this->categoryPresenter->list($this->categories->findAllActive()),
        ]);
    }

    /**
     * A single category by slug, with its published posts.
     */
    #[Route('/api/categories/{slug}', name: 'api_categories_show', methods: ['GET'], requirements: ['slug' => '[a-z0-9-]+'])]
    public function show(
        string $slug,
        #[CurrentUser] ?User $viewer = null,
    ): JsonResponse {
        $category = $this->categories->findOneActiveBySlug($slug);
        if (null === $category) {
            return $this->json(['error' => 'category_not_found'], Response::HTTP_NOT_FOUND);
        }

        $posts = $this->posts->findPublished(new PostQuery(category: $slug, limit: 100));

        return $this->json([
            'category' => $this->categoryPresenter->one($category),
            'items' => $this->postPresenter->list($posts, $viewer),
        ]);
    }
}
