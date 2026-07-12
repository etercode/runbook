<?php

namespace App\Service;

use App\Entity\Category;
use App\Entity\Post;
use App\Entity\PostStep;
use App\Entity\User;
use App\Repository\CategoryRepository;
use App\Repository\PostRepository;
use App\Repository\PostStepRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * The single source of truth for authoring content: creating and editing posts,
 * grouping posts into guides (ordered step references), and categories. Both
 * the admin HTTP controllers and the MCP server (the AI) go through this
 * service, so the rules — slug uniqueness, step ordering, no self/duplicate
 * links — live in exactly one place.
 */
class ContentManager
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly PostRepository $posts,
        private readonly PostStepRepository $steps,
        private readonly CategoryRepository $categories,
        private readonly SlugGenerator $slugger,
    ) {
    }

    /**
     * @param list<int> $categoryIds
     */
    public function createPost(
        User $author,
        string $title,
        ?string $summary = null,
        ?string $body = null,
        bool $published = true,
        array $categoryIds = [],
        bool $listed = true,
    ): Post {
        $post = (new Post())
            ->setAuthor($author)
            ->setTitle($title)
            ->setSlug($this->slugger->generate($title, fn (string $s): bool => $this->posts->existsActiveBySlug($s)))
            ->setSummary($summary)
            ->setBody($body)
            ->setPublished($published)
            ->setListed($listed);

        $this->applyCategories($post, $categoryIds);

        $this->em->persist($post);
        $this->em->flush();

        return $post;
    }

    /**
     * Partial update: only non-null arguments change. The slug is intentionally
     * stable across title edits so existing links keep working.
     *
     * @param list<int>|null $categoryIds null leaves categories unchanged
     */
    public function updatePost(
        Post $post,
        ?string $title = null,
        ?string $summary = null,
        ?string $body = null,
        ?bool $published = null,
        ?array $categoryIds = null,
        bool $clearSummary = false,
        bool $clearBody = false,
        ?bool $listed = null,
    ): Post {
        if (null !== $title) {
            $post->setTitle($title);
        }
        if (null !== $summary) {
            $post->setSummary($summary);
        } elseif ($clearSummary) {
            $post->setSummary(null);
        }
        if (null !== $body) {
            $post->setBody($body);
        } elseif ($clearBody) {
            $post->setBody(null);
        }
        if (null !== $published) {
            $post->setPublished($published);
        }
        if (null !== $listed) {
            $post->setListed($listed);
        }
        if (null !== $categoryIds) {
            $this->applyCategories($post, $categoryIds);
        }

        $this->em->flush();

        return $post;
    }

    public function deletePost(Post $post): void
    {
        $post->softDelete();
        $this->em->flush();
    }

    /**
     * Add an existing post as a step of a guide (append, or insert at a 1-based
     * position), with an optional guide-specific note. A post cannot be a step
     * of itself, be added twice, or create a cycle (e.g. A→B→A).
     */
    public function addStep(Post $parent, Post $child, ?int $position = null, ?string $note = null): PostStep
    {
        if ($parent->getId() === $child->getId()) {
            throw ContentException::selfStep();
        }
        if ($this->steps->existsLink($parent, $child)) {
            throw ContentException::duplicateStep();
        }
        if ($this->wouldCycle($parent, $child)) {
            throw ContentException::stepCycle();
        }

        $step = (new PostStep())
            ->setParent($parent)
            ->setChild($child)
            ->setPosition($this->steps->nextPosition($parent))
            ->setNote($note);

        $parent->addStep($step);
        $this->em->persist($step);
        $this->em->flush();

        if (null !== $position) {
            $this->moveStep($parent, $step, $position);
        }

        return $step;
    }

    /**
     * Set (or clear, with null) the guide-specific note on an existing step.
     */
    public function setStepNote(Post $parent, Post $child, ?string $note): void
    {
        $step = $this->steps->findOneByParentAndChild($parent, $child);
        if (null === $step) {
            return;
        }

        $step->setNote(null !== $note && '' !== trim($note) ? $note : null);
        $this->em->flush();
    }

    /**
     * Remove a post from a guide's steps (does not delete the referenced post).
     */
    public function removeStep(Post $parent, Post $child): void
    {
        $step = $this->steps->findOneByParentAndChild($parent, $child);
        if (null === $step) {
            return;
        }

        $parent->removeStep($step);
        $this->em->flush();

        $this->renumber($parent);
    }

    /**
     * Reorder a guide's steps to match the given child-post id order. Ids not
     * listed keep their relative order after the listed ones.
     *
     * @param list<int> $orderedChildIds
     */
    public function reorderSteps(Post $parent, array $orderedChildIds): void
    {
        $byChildId = [];
        foreach ($this->steps->findOrderedForParent($parent) as $step) {
            $byChildId[$step->getChild()?->getId()] = $step;
        }

        $ordered = [];
        foreach ($orderedChildIds as $id) {
            if (isset($byChildId[$id])) {
                $ordered[] = $byChildId[$id];
                unset($byChildId[$id]);
            }
        }
        foreach ($byChildId as $step) {
            $ordered[] = $step;
        }

        $this->assignPositions($ordered);
        $this->em->flush();
    }

    public function createCategory(string $name, ?string $description = null, ?string $slug = null, ?int $parentId = null): Category
    {
        $desired = null !== $slug && '' !== trim($slug) ? $this->slugger->slugify($slug) : $this->slugger->slugify($name);
        if ('' === $desired) {
            $desired = 'category';
        }
        if ($this->categories->existsActiveBySlug($desired)) {
            throw ContentException::slugTaken($desired);
        }

        $category = (new Category())
            ->setName($name)
            ->setSlug($desired)
            ->setDescription($description)
            ->setParent($this->resolveParent($parentId));

        $this->em->persist($category);
        $this->em->flush();

        return $category;
    }

    /**
     * Partial update of a category. Pass parentId to re-parent (null + the
     * clearParent flag makes it top-level). Guards against self/cycle parents.
     */
    public function updateCategory(
        Category $category,
        ?string $name = null,
        ?string $description = null,
        bool $clearDescription = false,
        ?int $parentId = null,
        bool $clearParent = false,
    ): Category {
        if (null !== $name) {
            $category->setName($name);
        }
        if (null !== $description) {
            $category->setDescription($description);
        } elseif ($clearDescription) {
            $category->setDescription(null);
        }

        if ($clearParent) {
            $category->setParent(null);
        } elseif (null !== $parentId) {
            $parent = $this->resolveParent($parentId);
            if (null !== $parent && $this->categoryWouldCycle($category, $parent)) {
                throw ContentException::categoryCycle();
            }
            $category->setParent($parent);
        }

        $this->em->flush();

        return $category;
    }

    public function deleteCategory(Category $category): void
    {
        // Re-parent any subcategories up to this category's parent, then soft-delete.
        foreach ($category->getChildren() as $child) {
            $child->setParent($category->getParent());
        }
        $category->softDelete();
        $this->em->flush();
    }

    private function resolveParent(?int $parentId): ?Category
    {
        if (null === $parentId) {
            return null;
        }
        $parent = $this->categories->findOneActiveById($parentId);
        if (null === $parent) {
            throw ContentException::categoryNotFound($parentId);
        }

        return $parent;
    }

    /**
     * True if setting $candidate as $category's parent would form a loop
     * (candidate is the category itself or one of its descendants).
     */
    private function categoryWouldCycle(Category $category, Category $candidate): bool
    {
        $node = $candidate;
        $guard = 0;
        while (null !== $node && $guard++ < 50) {
            if ($node->getId() === $category->getId()) {
                return true;
            }
            $node = $node->getParent();
        }

        return false;
    }

    /**
     * Replace a post's category set with exactly the given category ids.
     *
     * @param list<int> $categoryIds
     */
    public function assignCategories(Post $post, array $categoryIds): void
    {
        $this->applyCategories($post, $categoryIds);
        $this->em->flush();
    }

    /**
     * Move a step to a new 1-based position within its guide, shifting the rest.
     */
    private function moveStep(Post $parent, PostStep $step, int $position): void
    {
        $ordered = $this->steps->findOrderedForParent($parent);
        $ordered = array_values(array_filter($ordered, static fn (PostStep $s): bool => $s->getId() !== $step->getId()));
        $index = max(0, min($position - 1, \count($ordered)));
        array_splice($ordered, $index, 0, [$step]);

        $this->assignPositions($ordered);
        $this->em->flush();
    }

    /**
     * @param list<int> $categoryIds
     */
    private function applyCategories(Post $post, array $categoryIds): void
    {
        $post->clearCategories();
        $ids = array_values(array_unique(array_map('intval', $categoryIds)));
        $found = [];
        foreach ($this->categories->findActiveByIds($ids) as $category) {
            $post->addCategory($category);
            $found[] = $category->getId();
        }

        // Fail loudly if a caller referenced a category that does not exist.
        foreach ($ids as $id) {
            if (!\in_array($id, $found, true)) {
                throw ContentException::categoryNotFound($id);
            }
        }
    }

    /**
     * True if making $child a step of $parent would create a cycle — i.e. the
     * parent is already somewhere in the child's own step-tree (so the guide
     * would eventually contain itself). Walks descendants breadth-first with a
     * visited set (which also makes it safe against any pre-existing loop).
     */
    private function wouldCycle(Post $parent, Post $child): bool
    {
        $parentId = (int) $parent->getId();
        $queue = [(int) $child->getId()];
        $seen = [];

        while ([] !== $queue) {
            $current = array_shift($queue);
            if ($current === $parentId) {
                return true;
            }
            if (isset($seen[$current])) {
                continue;
            }
            $seen[$current] = true;
            foreach ($this->steps->childPostIds($current) as $childId) {
                $queue[] = $childId;
            }
        }

        return false;
    }

    private function renumber(Post $parent): void
    {
        $this->assignPositions($this->steps->findOrderedForParent($parent));
        $this->em->flush();
    }

    /**
     * @param list<PostStep> $ordered
     */
    private function assignPositions(array $ordered): void
    {
        $position = 1;
        foreach ($ordered as $step) {
            $step->setPosition($position++);
        }
    }
}
