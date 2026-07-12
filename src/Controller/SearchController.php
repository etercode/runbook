<?php

namespace App\Controller;

use App\Dto\PostQuery;
use App\Entity\User;
use App\Presenter\PostPresenter;
use App\Repository\PostRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Public, typo-tolerant search (pg_trgm) over title, summary, and body.
 * Ranks posts by similarity so a misspelled query still finds the right
 * thing, always returns the closest matches (never empty), and offers a
 * "did you mean" suggestion.
 */
class SearchController extends AbstractController
{
    public function __construct(
        private readonly PostRepository $posts,
        private readonly PostPresenter $presenter,
    ) {
    }

    #[Route('/api/search', name: 'api_search', methods: ['GET'])]
    public function search(
        #[MapQueryString(validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)]
        PostQuery $query = new PostQuery(),
        #[CurrentUser] ?User $viewer = null,
    ): JsonResponse {
        $q = trim((string) $query->q);
        if ('' === $q) {
            return $this->json(['items' => [], 'total' => 0, 'suggestion' => null, 'exact' => true, 'query' => '']);
        }

        $posts = $this->posts->search($q, $query->limit, $query->offset);
        $exactTotal = $this->posts->countSearch($q);

        return $this->json([
            'query' => $q,
            'items' => $this->presenter->list($posts, $viewer),
            'total' => $exactTotal,
            // No threshold-clearing matches: we're showing closest-anyway results.
            'exact' => $exactTotal > 0,
            'suggestion' => $this->posts->suggest($q),
        ]);
    }
}
