<?php

namespace App\Controller\Admin;

use App\Repository\CategoryRepository;
use App\Repository\CommentRepository;
use App\Repository\PostRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Admin (ROLE_ADMIN) dashboard counters.
 */
class StatsController extends AbstractController
{
    public function __construct(
        private readonly PostRepository $posts,
        private readonly CategoryRepository $categories,
        private readonly UserRepository $users,
        private readonly CommentRepository $comments,
        private readonly EntityManagerInterface $em,
    ) {
    }

    #[Route('/api/admin/stats', name: 'api_admin_stats', methods: ['GET'])]
    public function stats(): JsonResponse
    {
        // Guides = active posts that have at least one step.
        $guides = (int) $this->em->createQuery(
            'SELECT COUNT(DISTINCT s.parent) FROM App\Entity\PostStep s
             JOIN s.parent p WHERE p.deletedAt IS NULL'
        )->getSingleScalarResult();

        return $this->json([
            'posts' => $this->posts->countAllForAuthoring(),
            'guides' => $guides,
            'categories' => $this->categories->count(['deletedAt' => null]),
            'users' => $this->users->countActive(),
            'comments' => $this->comments->count(['deletedAt' => null]),
        ]);
    }
}
