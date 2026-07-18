<?php

namespace App\Presenter;

use App\Entity\Category;
use App\Entity\Comment;
use App\Entity\Post;
use App\Entity\PostStep;
use App\Entity\User;
use App\Repository\BookmarkRepository;
use App\Repository\CommentRepository;
use App\Repository\PostLikeRepository;

/**
 * Builds the public JSON shape of posts. Counts (likes, comments) and the
 * viewer's per-post flags (liked, bookmarked) are fetched in batch so a list
 * never triggers a query per post.
 */
class PostPresenter
{
    public function __construct(
        private readonly PostLikeRepository $likes,
        private readonly CommentRepository $comments,
        private readonly BookmarkRepository $bookmarks,
    ) {
    }

    /**
     * @param list<Post> $posts
     *
     * @return list<array<string, mixed>>
     */
    public function list(array $posts, ?User $viewer): array
    {
        $ids = array_map(static fn (Post $p): int => (int) $p->getId(), $posts);

        $likeCounts = $this->likes->countsForPosts($ids);
        $commentCounts = $this->comments->countsForPosts($ids);
        $likedIds = null !== $viewer ? $this->likes->likedPostIds($viewer, $ids) : [];
        $bookmarkedIds = null !== $viewer ? $this->bookmarks->bookmarkedPostIds($viewer, $ids) : [];

        $items = [];
        foreach ($posts as $post) {
            $id = (int) $post->getId();
            $items[] = $this->item(
                $post,
                $likeCounts[$id] ?? 0,
                $commentCounts[$id] ?? 0,
                \in_array($id, $likedIds, true),
                \in_array($id, $bookmarkedIds, true),
            );
        }

        return $items;
    }

    /**
     * Full detail payload: the post, its ordered steps (references to child
     * posts), its comments, and the guides this post is itself a step of.
     * Each "part of" guide includes its ordered steps so a lesson page can
     * render the full track without a second round-trip.
     *
     * @param list<PostStep>              $steps
     * @param list<Comment>               $comments
     * @param list<Post>                  $partOf
     * @param array<int, list<PostStep>>  $partOfSteps keyed by parent post id
     *
     * @return array<string, mixed>
     */
    public function detail(
        Post $post,
        array $steps,
        array $comments,
        ?User $viewer,
        array $partOf = [],
        array $partOfSteps = [],
    ): array {
        $liked = null !== $viewer && [] !== $this->likes->likedPostIds($viewer, [(int) $post->getId()]);
        $bookmarked = null !== $viewer && [] !== $this->bookmarks->bookmarkedPostIds($viewer, [(int) $post->getId()]);

        $data = $this->item(
            $post,
            $this->likes->countForPost($post),
            \count($comments),
            $liked,
            $bookmarked,
        );

        $data['body'] = $post->getBody();
        $data['steps'] = array_map($this->step(...), $steps);
        $data['comments'] = array_map($this->comment(...), $comments);
        $data['partOf'] = array_map(
            function (Post $guide) use ($partOfSteps): array {
                $summary = $this->childSummary($guide) ?? [];
                $guideSteps = $partOfSteps[(int) $guide->getId()] ?? [];
                $summary['steps'] = array_map($this->step(...), $guideSteps);

                return $summary;
            },
            $partOf,
        );

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function item(Post $post, int $likeCount, int $commentCount, bool $liked, bool $bookmarked): array
    {
        return [
            'id' => $post->getId(),
            'slug' => $post->getSlug(),
            'title' => $post->getTitle(),
            'summary' => $post->getSummary(),
            'isGuide' => $post->isGuide(),
            'stepCount' => $post->getSteps()->count(),
            'published' => $post->isPublished(),
            'listed' => $post->isListed(),
            'author' => $this->author($post->getAuthor()),
            'categories' => array_map($this->category(...), $post->getCategories()->toArray()),
            'likeCount' => $likeCount,
            'commentCount' => $commentCount,
            'liked' => $liked,
            'bookmarked' => $bookmarked,
            'createdAt' => $post->getCreatedAt()?->format(\DateTimeInterface::ATOM),
            'updatedAt' => $post->getUpdatedAt()?->format(\DateTimeInterface::ATOM),
        ];
    }

    /**
     * A step is a positioned reference to another (child) post.
     *
     * @return array<string, mixed>
     */
    private function step(PostStep $step): array
    {
        return [
            'position' => $step->getPosition(),
            'note' => $step->getNote(),
            'post' => $this->childSummary($step->getChild()),
        ];
    }

    /**
     * Compact summary of a referenced post (used for a guide's steps and for a
     * post's "part of" guides).
     *
     * @return array<string, mixed>|null
     */
    private function childSummary(?Post $post): ?array
    {
        if (null === $post) {
            return null;
        }

        return [
            'id' => $post->getId(),
            'slug' => $post->getSlug(),
            'title' => $post->getTitle(),
            'summary' => $post->getSummary(),
            'isGuide' => $post->isGuide(),
            'stepCount' => $post->getSteps()->count(),
            'categories' => array_map($this->category(...), $post->getCategories()->toArray()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function comment(Comment $comment): array
    {
        return [
            'id' => $comment->getId(),
            'body' => $comment->getBody(),
            'parentId' => $comment->getParent()?->getId(),
            'author' => $this->author($comment->getAuthor()),
            'createdAt' => $comment->getCreatedAt()?->format(\DateTimeInterface::ATOM),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function category(\App\Entity\Category $category): array
    {
        return [
            'id' => $category->getId(),
            'name' => $category->getName(),
            'slug' => $category->getSlug(),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function author(?User $user): ?array
    {
        if (null === $user) {
            return null;
        }

        return [
            'id' => $user->getId(),
            'username' => $user->getUsername(),
            'name' => $user->getName(),
        ];
    }
}
