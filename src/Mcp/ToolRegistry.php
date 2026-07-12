<?php

namespace App\Mcp;

use App\Entity\Category;
use App\Entity\Post;
use App\Entity\PostStep;
use App\Entity\User;
use App\Repository\CategoryRepository;
use App\Repository\PostRepository;
use App\Repository\PostStepRepository;
use App\Repository\UserRepository;
use App\Service\ContentException;
use App\Service\ContentManager;

/**
 * Defines the MCP tools the AI uses to write and repair Runbook content, and
 * executes them against {@see ContentManager} — the same domain service the
 * admin HTTP API uses. Steps are references to other posts (grouping posts into
 * a guide). All content is authored as the user configured in MCP_AUTHOR_EMAIL
 * (must be an active ROLE_ADMIN user).
 */
class ToolRegistry
{
    private ?User $author = null;

    public function __construct(
        private readonly ContentManager $content,
        private readonly PostRepository $posts,
        private readonly PostStepRepository $steps,
        private readonly CategoryRepository $categories,
        private readonly UserRepository $users,
        private readonly string $authorEmail,
    ) {
    }

    /**
     * JSON-schema tool definitions advertised via tools/list.
     *
     * @return list<array<string, mixed>>
     */
    public function definitions(): array
    {
        $postId = ['id' => ['type' => 'integer', 'description' => 'The post id.']];

        return [
            [
                'name' => 'list_posts',
                'description' => 'List all posts (drafts included) newest first, with id, slug, title, publish state, and how many steps each has. Use this to find a post to read, edit, or add as a step of a guide.',
                'inputSchema' => $this->schema([]),
            ],
            [
                'name' => 'get_post',
                'description' => 'Get one post in full: its body, its ordered steps (each step is a reference to another post), and the guides it is itself part of. Use before editing so you can see the current content you may need to fix.',
                'inputSchema' => $this->schema($postId, ['id']),
            ],
            [
                'name' => 'create_post',
                'description' => 'Create a new learning post. A post is a standalone write-up; group several posts into a guide with add_step. Returns the created post (with its new id and slug).',
                'inputSchema' => $this->schema([
                    'title' => ['type' => 'string', 'description' => 'Post title.'],
                    'summary' => ['type' => 'string', 'description' => 'Optional one/two-sentence summary shown in listings.'],
                    'body' => ['type' => 'string', 'description' => 'Main content (Markdown). Use fenced code blocks with a language, e.g. ```php.'],
                    'published' => ['type' => 'boolean', 'description' => 'Whether the post is public. Defaults to true.'],
                    'listed' => ['type' => 'boolean', 'description' => 'Whether it shows in the main feed/search/category listings. Defaults to true. Set false for a fragment that only makes sense inside a guide.'],
                    'categoryIds' => $this->intArray('Category ids to attach.'),
                ], ['title']),
            ],
            [
                'name' => 'update_post',
                'description' => 'Update an existing post. Partial: only the fields you pass change (the slug stays stable). Use this to fix a mistake in a post you previously created.',
                'inputSchema' => $this->schema([
                    'id' => ['type' => 'integer', 'description' => 'The post id.'],
                    'title' => ['type' => 'string'],
                    'summary' => ['type' => 'string'],
                    'body' => ['type' => 'string'],
                    'published' => ['type' => 'boolean'],
                    'listed' => ['type' => 'boolean', 'description' => 'Whether it shows in the main feed/search/category listings.'],
                    'categoryIds' => $this->intArray('Replace the category set with these ids.'),
                ], ['id']),
            ],
            [
                'name' => 'delete_post',
                'description' => 'Soft-delete a post (hides it everywhere, and removes it as a step from any guide).',
                'inputSchema' => $this->schema($postId, ['id']),
            ],
            [
                'name' => 'add_step',
                'description' => 'Add a post as a step of a guide (turning postId into a guide). Either pass childPostId to reference an EXISTING post, or pass title (+ optional summary/body/categoryIds) to create a NEW post and attach it in one call. Optionally pass a 1-based position; otherwise it is appended.',
                'inputSchema' => $this->schema([
                    'postId' => ['type' => 'integer', 'description' => 'The guide the step is added to.'],
                    'childPostId' => ['type' => 'integer', 'description' => 'Id of an existing post to add as a step.'],
                    'title' => ['type' => 'string', 'description' => 'Title for a new post to create and add as a step (when childPostId is omitted).'],
                    'summary' => ['type' => 'string'],
                    'body' => ['type' => 'string', 'description' => 'Body (Markdown) for the new post.'],
                    'categoryIds' => $this->intArray('Category ids for the new post.'),
                    'position' => ['type' => 'integer', 'description' => 'Optional 1-based position.'],
                    'note' => ['type' => 'string', 'description' => 'Optional guide-specific lead-in (Markdown) shown above this step.'],
                ], ['postId']),
            ],
            [
                'name' => 'set_step_note',
                'description' => 'Set or clear the guide-specific note shown above a step. Pass an empty note to clear it.',
                'inputSchema' => $this->schema([
                    'postId' => ['type' => 'integer', 'description' => 'The guide.'],
                    'childPostId' => ['type' => 'integer', 'description' => 'The step (child post).'],
                    'note' => ['type' => 'string', 'description' => 'The note (Markdown), or empty to clear.'],
                ], ['postId', 'childPostId']),
            ],
            [
                'name' => 'remove_step',
                'description' => 'Remove a step from a guide. This only detaches the reference; the child post itself is not deleted.',
                'inputSchema' => $this->schema([
                    'postId' => ['type' => 'integer', 'description' => 'The guide.'],
                    'childPostId' => ['type' => 'integer', 'description' => 'The step (child post) to remove.'],
                ], ['postId', 'childPostId']),
            ],
            [
                'name' => 'reorder_steps',
                'description' => 'Reorder a guide\'s steps to match the given list of child-post ids.',
                'inputSchema' => $this->schema([
                    'postId' => ['type' => 'integer'],
                    'postIds' => $this->intArray('Child-post ids in the desired order.'),
                ], ['postId', 'postIds']),
            ],
            [
                'name' => 'list_categories',
                'description' => 'List all categories with their ids and slugs. Use to find category ids for create_post / assign_categories.',
                'inputSchema' => $this->schema([]),
            ],
            [
                'name' => 'create_category',
                'description' => 'Create a category (topic) that posts can belong to.',
                'inputSchema' => $this->schema([
                    'name' => ['type' => 'string'],
                    'description' => ['type' => 'string'],
                    'slug' => ['type' => 'string', 'description' => 'Optional slug; derived from the name when omitted.'],
                ], ['name']),
            ],
            [
                'name' => 'assign_categories',
                'description' => 'Replace a post\'s categories with exactly the given category ids.',
                'inputSchema' => $this->schema([
                    'postId' => ['type' => 'integer'],
                    'categoryIds' => $this->intArray('The complete set of category ids for the post.'),
                ], ['postId', 'categoryIds']),
            ],
        ];
    }

    /**
     * Execute a tool call. Returns the MCP tool result: a list of content
     * blocks plus an isError flag (domain errors are surfaced to the model
     * rather than crashing the protocol).
     *
     * @param array<string, mixed> $args
     *
     * @return array{content: list<array<string, mixed>>, isError: bool}
     */
    public function call(string $name, array $args): array
    {
        try {
            return $this->ok($this->dispatch($name, $args));
        } catch (ContentException $e) {
            return $this->fail($e->getMessage());
        } catch (ToolException $e) {
            return $this->fail($e->getMessage());
        } catch (\Throwable $e) {
            return $this->fail('Unexpected error: '.$e->getMessage());
        }
    }

    /**
     * @param array<string, mixed> $args
     *
     * @return array<string, mixed>|list<mixed>
     */
    private function dispatch(string $name, array $args): array
    {
        return match ($name) {
            'list_posts' => array_map($this->summary(...), $this->posts->findAllForAuthoring()),
            'get_post' => $this->detail($this->requirePost($this->int($args, 'id'))),
            'create_post' => $this->detail($this->content->createPost(
                $this->requireAuthor(),
                $this->string($args, 'title'),
                $this->optString($args, 'summary'),
                $this->optString($args, 'body'),
                $this->optBool($args, 'published') ?? true,
                $this->optIntArray($args, 'categoryIds'),
                $this->optBool($args, 'listed') ?? true,
            )),
            'update_post' => $this->detail($this->content->updatePost(
                $this->requirePost($this->int($args, 'id')),
                $this->optString($args, 'title'),
                $this->optString($args, 'summary'),
                $this->optString($args, 'body'),
                $this->optBool($args, 'published'),
                \array_key_exists('categoryIds', $args) ? $this->optIntArray($args, 'categoryIds') : null,
                listed: $this->optBool($args, 'listed'),
            )),
            'delete_post' => $this->deleted($this->requirePost($this->int($args, 'id'))),
            'add_step' => $this->detail($this->addStep($args)),
            'set_step_note' => $this->setStepNote($args),
            'remove_step' => $this->removeStep($args),
            'reorder_steps' => $this->reorder($args),
            'list_categories' => array_map($this->categoryInfo(...), $this->categories->findAllActive()),
            'create_category' => $this->categoryInfo($this->content->createCategory(
                $this->string($args, 'name'),
                $this->optString($args, 'description'),
                $this->optString($args, 'slug'),
            )),
            'assign_categories' => $this->assign($args),
            default => throw new ToolException(sprintf('Unknown tool "%s".', $name)),
        };
    }

    private function addStep(array $args): Post
    {
        $parent = $this->requirePost($this->int($args, 'postId'));

        $childId = $this->optInt($args, 'childPostId');
        if (null !== $childId) {
            $child = $this->requirePost($childId);
        } elseif (null !== $this->optString($args, 'title')) {
            // Inline-created step posts default to unlisted (kept out of the feed).
            $child = $this->content->createPost(
                $this->requireAuthor(),
                $this->string($args, 'title'),
                $this->optString($args, 'summary'),
                $this->optString($args, 'body'),
                true,
                $this->optIntArray($args, 'categoryIds'),
                false,
            );
        } else {
            throw new ToolException('Provide either childPostId (existing post) or title (to create a new step post).');
        }

        $this->content->addStep($parent, $child, $this->optInt($args, 'position'), $this->optString($args, 'note'));

        return $parent;
    }

    /**
     * @return array<string, mixed>
     */
    private function setStepNote(array $args): array
    {
        $parent = $this->requirePost($this->int($args, 'postId'));
        $child = $this->requirePost($this->int($args, 'childPostId'));
        $this->content->setStepNote($parent, $child, $this->optString($args, 'note'));

        return $this->detail($parent);
    }

    /**
     * @return array<string, mixed>
     */
    private function removeStep(array $args): array
    {
        $parent = $this->requirePost($this->int($args, 'postId'));
        $child = $this->requirePost($this->int($args, 'childPostId'));
        $this->content->removeStep($parent, $child);

        return $this->detail($parent);
    }

    /**
     * @return array<string, mixed>
     */
    private function reorder(array $args): array
    {
        $parent = $this->requirePost($this->int($args, 'postId'));
        $this->content->reorderSteps($parent, $this->intArrayArg($args, 'postIds'));

        return $this->detail($parent);
    }

    /**
     * @return array<string, mixed>
     */
    private function assign(array $args): array
    {
        $post = $this->requirePost($this->int($args, 'postId'));
        $this->content->assignCategories($post, $this->intArrayArg($args, 'categoryIds'));

        return $this->detail($post);
    }

    // ---- Serialization -----------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    private function summary(Post $post): array
    {
        return [
            'id' => $post->getId(),
            'slug' => $post->getSlug(),
            'title' => $post->getTitle(),
            'published' => $post->isPublished(),
            'isGuide' => $post->isGuide(),
            'stepCount' => $post->getSteps()->count(),
            'categories' => array_map(static fn (Category $c): string => (string) $c->getSlug(), $post->getCategories()->toArray()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function detail(Post $post): array
    {
        $steps = array_map(
            fn (PostStep $s): array => ['position' => $s->getPosition(), 'note' => $s->getNote()] + $this->childRef($s->getChild()),
            $this->steps->findOrderedForParent($post),
        );
        $partOf = array_map($this->childRef(...), $this->steps->findParentsOf($post));

        return [
            'id' => $post->getId(),
            'slug' => $post->getSlug(),
            'title' => $post->getTitle(),
            'summary' => $post->getSummary(),
            'body' => $post->getBody(),
            'published' => $post->isPublished(),
            'listed' => $post->isListed(),
            'categoryIds' => array_map(static fn (Category $c): int => (int) $c->getId(), $post->getCategories()->toArray()),
            'steps' => $steps,
            'partOf' => $partOf,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function childRef(?Post $post): array
    {
        if (null === $post) {
            return [];
        }

        return [
            'postId' => $post->getId(),
            'slug' => $post->getSlug(),
            'title' => $post->getTitle(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function categoryInfo(Category $category): array
    {
        return [
            'id' => $category->getId(),
            'name' => $category->getName(),
            'slug' => $category->getSlug(),
            'description' => $category->getDescription(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function deleted(Post $post): array
    {
        $id = $post->getId();
        $this->content->deletePost($post);

        return ['deleted' => true, 'postId' => $id];
    }

    // ---- Lookups & argument coercion --------------------------------------

    private function requireAuthor(): User
    {
        if (null === $this->author) {
            $this->author = $this->users->findOneBy(['email' => $this->authorEmail, 'deletedAt' => null]);
            if (null === $this->author) {
                throw new ToolException(sprintf('MCP author "%s" does not exist. Create the user and grant ROLE_ADMIN (see MCP_AUTHOR_EMAIL).', $this->authorEmail));
            }
            if (!$this->author->isAdmin()) {
                throw new ToolException(sprintf('MCP author "%s" is not an admin. Run: bin/console app:user:grant-admin %s', $this->authorEmail, $this->authorEmail));
            }
        }

        return $this->author;
    }

    private function requirePost(int $id): Post
    {
        $post = $this->posts->findOneActiveById($id);
        if (null === $post) {
            throw new ToolException(sprintf('Post %d does not exist.', $id));
        }

        return $post;
    }

    private function int(array $args, string $key): int
    {
        if (!isset($args[$key]) || !is_numeric($args[$key])) {
            throw new ToolException(sprintf('Missing or non-numeric argument "%s".', $key));
        }

        return (int) $args[$key];
    }

    private function optInt(array $args, string $key): ?int
    {
        return isset($args[$key]) && is_numeric($args[$key]) ? (int) $args[$key] : null;
    }

    private function string(array $args, string $key): string
    {
        if (!isset($args[$key]) || !\is_string($args[$key]) || '' === trim($args[$key])) {
            throw new ToolException(sprintf('Missing or empty argument "%s".', $key));
        }

        return $args[$key];
    }

    private function optString(array $args, string $key): ?string
    {
        return isset($args[$key]) && \is_string($args[$key]) && '' !== trim($args[$key]) ? $args[$key] : null;
    }

    private function optBool(array $args, string $key): ?bool
    {
        return \array_key_exists($key, $args) ? (bool) $args[$key] : null;
    }

    /**
     * @return list<int>
     */
    private function optIntArray(array $args, string $key): array
    {
        return isset($args[$key]) && \is_array($args[$key])
            ? array_values(array_map('intval', $args[$key]))
            : [];
    }

    /**
     * @return list<int>
     */
    private function intArrayArg(array $args, string $key): array
    {
        if (!isset($args[$key]) || !\is_array($args[$key])) {
            throw new ToolException(sprintf('Argument "%s" must be an array.', $key));
        }

        return array_values(array_map('intval', $args[$key]));
    }

    // ---- Schema & result helpers ------------------------------------------

    /**
     * @param array<string, mixed> $properties
     * @param list<string>         $required
     *
     * @return array<string, mixed>
     */
    private function schema(array $properties, array $required = []): array
    {
        $schema = ['type' => 'object', 'properties' => (object) $properties];
        if ([] !== $required) {
            $schema['required'] = $required;
        }

        return $schema;
    }

    /**
     * @return array<string, mixed>
     */
    private function intArray(string $description): array
    {
        return ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => $description];
    }

    /**
     * @param array<string, mixed>|list<mixed> $data
     *
     * @return array{content: list<array<string, mixed>>, isError: bool}
     */
    private function ok(array $data): array
    {
        return [
            'content' => [['type' => 'text', 'text' => json_encode($data, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE)]],
            'isError' => false,
        ];
    }

    /**
     * @return array{content: list<array<string, mixed>>, isError: bool}
     */
    private function fail(string $message): array
    {
        return [
            'content' => [['type' => 'text', 'text' => $message]],
            'isError' => true,
        ];
    }
}
