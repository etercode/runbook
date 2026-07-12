<?php

namespace App\Controller;

use App\Dto\CreateCommentRequest;
use App\Entity\Bookmark;
use App\Entity\Comment;
use App\Entity\PostLike;
use App\Entity\User;
use App\Presenter\PostPresenter;
use App\Repository\BookmarkRepository;
use App\Repository\CommentRepository;
use App\Repository\PostLikeRepository;
use App\Repository\PostRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Authenticated per-user interactions with posts: like/unlike, bookmark/
 * unbookmark, commenting, and listing the current user's bookmarks. All
 * routes require a valid access token (enforced by the firewall).
 */
class InteractionController extends AbstractController
{
    public function __construct(
        private readonly PostRepository $posts,
        private readonly EntityManagerInterface $em,
    ) {
    }

    /**
     * Like a post (idempotent — liking twice keeps a single like). Returns the
     * new like count.
     */
    #[Route('/api/posts/{id}/like', name: 'api_post_like', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function like(
        int $id,
        #[CurrentUser] User $user,
        PostLikeRepository $likes,
    ): JsonResponse {
        $post = $this->posts->findOneActiveById($id);
        if (null === $post) {
            return $this->json(['error' => 'post_not_found'], Response::HTTP_NOT_FOUND);
        }

        if (null === $likes->findOneByPostAndUser($post, $user)) {
            $this->em->persist((new PostLike())->setPost($post)->setUser($user));
            $this->em->flush();
        }

        return $this->json(['liked' => true, 'likeCount' => $likes->countForPost($post)]);
    }

    /**
     * Remove the current user's like (idempotent).
     */
    #[Route('/api/posts/{id}/like', name: 'api_post_unlike', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function unlike(
        int $id,
        #[CurrentUser] User $user,
        PostLikeRepository $likes,
    ): JsonResponse {
        $post = $this->posts->findOneActiveById($id);
        if (null === $post) {
            return $this->json(['error' => 'post_not_found'], Response::HTTP_NOT_FOUND);
        }

        $like = $likes->findOneByPostAndUser($post, $user);
        if (null !== $like) {
            $this->em->remove($like);
            $this->em->flush();
        }

        return $this->json(['liked' => false, 'likeCount' => $likes->countForPost($post)]);
    }

    /**
     * Bookmark a post (idempotent).
     */
    #[Route('/api/posts/{id}/bookmark', name: 'api_post_bookmark', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function bookmark(
        int $id,
        #[CurrentUser] User $user,
        BookmarkRepository $bookmarks,
    ): JsonResponse {
        $post = $this->posts->findOneActiveById($id);
        if (null === $post) {
            return $this->json(['error' => 'post_not_found'], Response::HTTP_NOT_FOUND);
        }

        if (null === $bookmarks->findOneByPostAndUser($post, $user)) {
            $this->em->persist((new Bookmark())->setPost($post)->setUser($user));
            $this->em->flush();
        }

        return $this->json(['bookmarked' => true]);
    }

    /**
     * Remove the current user's bookmark (idempotent).
     */
    #[Route('/api/posts/{id}/bookmark', name: 'api_post_unbookmark', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function unbookmark(
        int $id,
        #[CurrentUser] User $user,
        BookmarkRepository $bookmarks,
    ): JsonResponse {
        $post = $this->posts->findOneActiveById($id);
        if (null === $post) {
            return $this->json(['error' => 'post_not_found'], Response::HTTP_NOT_FOUND);
        }

        $bookmark = $bookmarks->findOneByPostAndUser($post, $user);
        if (null !== $bookmark) {
            $this->em->remove($bookmark);
            $this->em->flush();
        }

        return $this->json(['bookmarked' => false]);
    }

    /**
     * Add a comment to a post. Optional parentId creates a reply on the same post.
     */
    #[Route('/api/posts/{id}/comments', name: 'api_post_comment_add', methods: ['POST'], requirements: ['id' => '\d+'], format: 'json')]
    public function addComment(
        int $id,
        #[MapRequestPayload] CreateCommentRequest $payload,
        #[CurrentUser] User $user,
        CommentRepository $comments,
    ): JsonResponse {
        $post = $this->posts->findOneActiveById($id);
        if (null === $post) {
            return $this->json(['error' => 'post_not_found'], Response::HTTP_NOT_FOUND);
        }

        $parent = null;
        if (null !== $payload->parentId) {
            $parent = $comments->findOneActiveById($payload->parentId);
            if (null === $parent || $parent->getPost()?->getId() !== $post->getId()) {
                return $this->json(['error' => 'parent_not_found'], Response::HTTP_UNPROCESSABLE_ENTITY);
            }
            // Keep threads one level deep: reply to a reply attaches to the root.
            if (null !== $parent->getParent()) {
                $parent = $parent->getParent();
            }
        }

        $comment = (new Comment())
            ->setPost($post)
            ->setAuthor($user)
            ->setBody($payload->body)
            ->setParent($parent);

        $this->em->persist($comment);
        $this->em->flush();

        return $this->json([
            'id' => $comment->getId(),
            'body' => $comment->getBody(),
            'parentId' => $comment->getParent()?->getId(),
            'author' => [
                'id' => $user->getId(),
                'username' => $user->getUsername(),
                'name' => $user->getName(),
            ],
            'createdAt' => $comment->getCreatedAt()?->format(\DateTimeInterface::ATOM),
        ], Response::HTTP_CREATED);
    }

    /**
     * Delete a comment. The author may delete their own; an admin may delete any.
     */
    #[Route('/api/comments/{id}', name: 'api_comment_delete', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function deleteComment(
        int $id,
        #[CurrentUser] User $user,
        CommentRepository $comments,
    ): Response {
        $comment = $comments->findOneActiveById($id);
        if (null === $comment) {
            return $this->json(['error' => 'comment_not_found'], Response::HTTP_NOT_FOUND);
        }

        if ($comment->getAuthor()?->getId() !== $user->getId() && !$user->isAdmin()) {
            return $this->json(['error' => 'forbidden'], Response::HTTP_FORBIDDEN);
        }

        $comment->softDelete();
        $this->em->flush();

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    /**
     * The current user's bookmarked posts, most recent first.
     */
    #[Route('/api/bookmarks', name: 'api_bookmarks_list', methods: ['GET'])]
    public function bookmarks(
        #[CurrentUser] User $user,
        BookmarkRepository $bookmarks,
        PostPresenter $presenter,
    ): JsonResponse {
        $posts = $bookmarks->findBookmarkedPosts($user);

        return $this->json(['items' => $presenter->list($posts, $user)]);
    }
}
