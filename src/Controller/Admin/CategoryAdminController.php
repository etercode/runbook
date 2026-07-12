<?php

namespace App\Controller\Admin;

use App\Dto\CreateCategoryRequest;
use App\Dto\UpdateCategoryRequest;
use App\Presenter\CategoryPresenter;
use App\Repository\CategoryRepository;
use App\Service\ContentException;
use App\Service\ContentManager;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Admin (ROLE_ADMIN) management of categories, including subcategories.
 */
class CategoryAdminController extends AbstractController
{
    public function __construct(
        private readonly ContentManager $content,
        private readonly CategoryRepository $categories,
        private readonly CategoryPresenter $presenter,
    ) {
    }

    #[Route('/api/admin/categories', name: 'api_admin_categories_create', methods: ['POST'], format: 'json')]
    public function create(
        #[MapRequestPayload] CreateCategoryRequest $payload,
    ): JsonResponse {
        try {
            $category = $this->content->createCategory($payload->name, $payload->description, $payload->slug, $payload->parentId);
        } catch (ContentException $e) {
            return $this->error($e);
        }

        return $this->json($this->presenter->one($category), Response::HTTP_CREATED);
    }

    #[Route('/api/admin/categories/{id}', name: 'api_admin_categories_update', methods: ['PATCH'], requirements: ['id' => '\d+'], format: 'json')]
    public function update(
        int $id,
        #[MapRequestPayload] UpdateCategoryRequest $payload,
    ): JsonResponse {
        $category = $this->categories->findOneActiveById($id);
        if (null === $category) {
            return $this->json(['error' => 'category_not_found'], Response::HTTP_NOT_FOUND);
        }

        try {
            $this->content->updateCategory(
                $category,
                $payload->name,
                $payload->description,
                clearDescription: true,
                parentId: $payload->parentId,
                clearParent: null === $payload->parentId,
            );
        } catch (ContentException $e) {
            return $this->error($e);
        }

        return $this->json($this->presenter->one($category));
    }

    #[Route('/api/admin/categories/{id}', name: 'api_admin_categories_delete', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function delete(int $id): Response
    {
        $category = $this->categories->findOneActiveById($id);
        if (null === $category) {
            return $this->json(['error' => 'category_not_found'], Response::HTTP_NOT_FOUND);
        }

        $this->content->deleteCategory($category);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    private function error(ContentException $e): JsonResponse
    {
        $status = match ($e->errorCode) {
            'category_slug_taken' => Response::HTTP_CONFLICT,
            'category_not_found', 'category_cycle' => Response::HTTP_UNPROCESSABLE_ENTITY,
            default => Response::HTTP_BAD_REQUEST,
        };

        return $this->json(['error' => $e->errorCode, 'message' => $e->getMessage()], $status);
    }
}
