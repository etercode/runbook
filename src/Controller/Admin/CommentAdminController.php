<?php

namespace App\Controller\Admin;

use App\Dto\CommentAdminQuery;
use App\Dto\UpdateCommentRequest;
use App\Entity\Comment;
use App\Repository\CommentRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Admin (ROLE_ADMIN) comment moderation: list, edit body, soft-delete.
 */
class CommentAdminController extends AbstractController
{
    public function __construct(
        private readonly CommentRepository $comments,
        private readonly EntityManagerInterface $em,
    ) {
    }

    #[Route('/api/admin/comments', name: 'api_admin_comments_list', methods: ['GET'])]
    public function list(
        #[MapQueryString] CommentAdminQuery $query = new CommentAdminQuery(),
    ): JsonResponse {
        $items = $this->comments->findPaginatedForAdmin($query->limit, $query->offset, $query->q);

        return $this->json([
            'items' => array_map($this->serialize(...), $items),
            'total' => $this->comments->countForAdmin($query->q),
        ]);
    }

    #[Route('/api/admin/comments/{id}', name: 'api_admin_comments_update', methods: ['PATCH'], requirements: ['id' => '\d+'], format: 'json')]
    public function update(
        int $id,
        #[MapRequestPayload] UpdateCommentRequest $payload,
    ): JsonResponse {
        $comment = $this->comments->findOneActiveById($id);
        if (null === $comment) {
            return $this->json(['error' => 'comment_not_found'], Response::HTTP_NOT_FOUND);
        }

        $comment->setBody($payload->body);
        $this->em->flush();

        return $this->json($this->serialize($comment));
    }

    #[Route('/api/admin/comments/{id}', name: 'api_admin_comments_delete', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function delete(int $id): Response
    {
        $comment = $this->comments->findOneActiveById($id);
        if (null === $comment) {
            return $this->json(['error' => 'comment_not_found'], Response::HTTP_NOT_FOUND);
        }

        $comment->softDelete();
        $this->em->flush();

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(Comment $comment): array
    {
        $author = $comment->getAuthor();
        $post = $comment->getPost();

        return [
            'id' => $comment->getId(),
            'body' => $comment->getBody(),
            'parentId' => $comment->getParent()?->getId(),
            'createdAt' => $comment->getCreatedAt()?->format(\DateTimeInterface::ATOM),
            'updatedAt' => $comment->getUpdatedAt()?->format(\DateTimeInterface::ATOM),
            'author' => $author ? [
                'id' => $author->getId(),
                'username' => $author->getUsername(),
                'name' => $author->getName(),
            ] : null,
            'post' => $post ? [
                'id' => $post->getId(),
                'slug' => $post->getSlug(),
                'title' => $post->getTitle(),
            ] : null,
        ];
    }
}
