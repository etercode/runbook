<?php

namespace App\Service;

use App\Entity\Category;
use App\Entity\Post;
use App\Entity\Todo;
use App\Entity\User;
use App\Repository\CategoryRepository;
use App\Repository\UserRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Runs an admin "Ask help" prompt against a todo and creates a published post
 * authored as the MCP author user.
 */
class TodoHelpService
{
    private const MAX_TOPICS = 3;
    private const MAX_NEW_TOPICS = 2;

    public function __construct(
        private readonly AiGateway $ai,
        private readonly ContentManager $content,
        private readonly UserRepository $users,
        private readonly CategoryRepository $categories,
        private readonly SlugGenerator $slugger,
        private readonly UrlPageFetcher $pages,
        private readonly AskHelpPrompt $askHelpPrompt,
        #[Autowire('%env(MCP_AUTHOR_EMAIL)%')]
        private readonly string $authorEmail,
    ) {
    }

    /**
     * @return array{post: Post, provider: string}
     */
    public function askHelp(Todo $todo, string $prompt): array
    {
        $prompt = trim($prompt);
        if ('' === $prompt) {
            throw new \InvalidArgumentException('Prompt is required.');
        }

        $author = $this->requireAuthor();
        $active = $this->ai->activeProvider();
        $providerName = $active?->getName() ?? 'unknown';

        $topics = $this->categories->findAllActive();
        $catalog = [];
        $byId = [];
        $bySlug = [];
        $byName = [];
        foreach ($topics as $category) {
            $id = $category->getId();
            $slug = (string) $category->getSlug();
            $name = (string) $category->getName();
            if (null === $id || '' === $slug) {
                continue;
            }
            $byId[$id] = $category;
            $bySlug[strtolower($slug)] = $id;
            $byName[mb_strtolower($name, 'UTF-8')] = $id;
            $byName[strtolower($this->slugger->slugify($name))] = $id;
            $catalog[] = [
                'id' => $id,
                'slug' => $slug,
                'name' => $name,
            ];
        }

        $topicsJson = json_encode($catalog, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES) ?: '[]';

        $todoName = $todo->getName();
        $todoDesc = $todo->getDescription() ?? '';
        $urls = $this->pages->extractUrls($todoName, $todoDesc, $prompt);
        $fetchedBlock = $this->formatFetchedPages($this->pages->fetchMany($urls));

        $userContent = "Todo name:\n{$todoName}\n\n"
            ."Todo description:\n".('' !== $todoDesc ? $todoDesc : '(none)')."\n\n"
            ."Instruction:\n{$prompt}\n\n"
            ."Available topics (prefer these ids in categoryIds; otherwise use newTopics):\n{$topicsJson}\n\n"
            .$fetchedBlock;

        $data = $this->ai->generateJson($this->askHelpPrompt->systemPrompt(), $userContent);

        $title = trim((string) ($data['title'] ?? ''));
        $summary = trim((string) ($data['summary'] ?? ''));
        $body = trim((string) ($data['body'] ?? ''));
        if ('' === $title || '' === $body) {
            throw new \RuntimeException('AI response was missing title or body.');
        }
        $body = $this->pages->localizeMarkdownMedia($body);

        $categoryIds = $this->resolveCategoryIds($data, $byId, $bySlug, $byName);
        if ([] === $categoryIds && [] !== $byId) {
            $haystack = $todo->getName()."\n".$title."\n".$summary."\n".$body;
            $categoryIds = $this->inferCategoryIds($haystack, $topics);
        }

        $newNames = $this->extractNewTopicNames($data);
        if ([] !== $newNames && \count($categoryIds) < self::MAX_TOPICS) {
            $room = self::MAX_TOPICS - \count($categoryIds);
            $merged = [];
            foreach ($categoryIds as $id) {
                $merged[$id] = $id;
            }
            foreach ($this->ensureTopics(array_slice($newNames, 0, min(self::MAX_NEW_TOPICS, $room))) as $id) {
                $merged[$id] = $id;
                if (\count($merged) >= self::MAX_TOPICS) {
                    break;
                }
            }
            $categoryIds = array_values($merged);
        }

        $post = $this->content->createPost(
            $author,
            $title,
            '' !== $summary ? $summary : null,
            $body,
            true,
            $categoryIds,
            true,
        );

        return ['post' => $post, 'provider' => $providerName];
    }

    /**
     * @param list<array{url: string, title: string|null, text: string, error: string|null, media?: list<string>}> $pages
     */
    private function formatFetchedPages(array $pages): string
    {
        if ([] === $pages) {
            return "Fetched source pages:\n(none — no URL found in the todo or instruction)\n";
        }

        $chunks = ["Fetched source pages:"];
        foreach ($pages as $i => $page) {
            $n = $i + 1;
            $chunks[] = "--- source {$n} ---";
            $chunks[] = 'URL: '.$page['url'];
            if (null !== $page['title'] && '' !== $page['title']) {
                $chunks[] = 'Title: '.$page['title'];
            }
            if (null !== $page['error']) {
                $chunks[] = 'Fetch error: '.$page['error'];
                continue;
            }
            $media = $page['media'] ?? [];
            if ([] !== $media) {
                $chunks[] = 'Media kept in Content (preserve these Markdown blocks): '.implode(', ', $media);
            }
            $chunks[] = "Content:\n".$page['text'];
        }

        return implode("\n", $chunks)."\n";
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return list<string>
     */
    private function extractNewTopicNames(array $data): array
    {
        $raw = $data['newTopics']
            ?? $data['new_topics']
            ?? $data['createTopics']
            ?? $data['create_topics']
            ?? [];

        if (\is_string($raw)) {
            $raw = preg_split('/[,;]+/', $raw) ?: [];
        }
        if (!\is_array($raw)) {
            return [];
        }

        $names = [];
        $blocked = ['general', 'notes', 'misc', 'other', 'todo', 'todos', 'untitled'];
        foreach ($raw as $item) {
            if (\is_array($item)) {
                $item = $item['name'] ?? $item['title'] ?? null;
            }
            if (!\is_string($item)) {
                continue;
            }
            $name = trim(preg_replace('/\s+/u', ' ', $item) ?? '');
            if ('' === $name || mb_strlen($name, 'UTF-8') > 60) {
                continue;
            }
            $key = mb_strtolower($name, 'UTF-8');
            if (\in_array($key, $blocked, true)) {
                continue;
            }
            $names[$key] = $name;
            if (\count($names) >= self::MAX_NEW_TOPICS) {
                break;
            }
        }

        return array_values($names);
    }

    /**
     * Create missing topics (or reuse by slug/name) and return their ids.
     *
     * @param list<string> $names
     *
     * @return list<int>
     */
    private function ensureTopics(array $names): array
    {
        $ids = [];
        foreach ($names as $name) {
            $slug = $this->slugger->slugify($name);
            if ('' === $slug) {
                continue;
            }

            $existing = $this->categories->findOneActiveBySlug($slug);
            if (null === $existing) {
                foreach ($this->categories->findAllActive() as $category) {
                    if (mb_strtolower((string) $category->getName(), 'UTF-8') === mb_strtolower($name, 'UTF-8')) {
                        $existing = $category;
                        break;
                    }
                }
            }

            if (null !== $existing) {
                $id = $existing->getId();
                if (null !== $id) {
                    $ids[] = $id;
                }
                continue;
            }

            try {
                $created = $this->content->createCategory($name);
            } catch (ContentException) {
                $created = $this->categories->findOneActiveBySlug($slug);
                if (null === $created) {
                    continue;
                }
            }

            $id = $created->getId();
            if (null !== $id) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * @param array<string, mixed>   $data
     * @param array<int, Category>   $byId
     * @param array<string, int>     $bySlug
     * @param array<string, int>     $byName
     *
     * @return list<int>
     */
    private function resolveCategoryIds(array $data, array $byId, array $bySlug, array $byName): array
    {
        $raw = $data['categoryIds']
            ?? $data['category_ids']
            ?? $data['topicSlugs']
            ?? $data['topic_slugs']
            ?? $data['topics']
            ?? $data['categories']
            ?? [];

        if (\is_string($raw)) {
            $parts = preg_split('/[\s,;]+/', $raw) ?: [];
            $raw = array_values(array_filter($parts, static fn (string $p): bool => '' !== $p));
        }

        if (!\is_array($raw)) {
            return [];
        }

        $ids = [];
        foreach ($raw as $item) {
            $id = $this->matchTopicItem($item, $byId, $bySlug, $byName);
            if (null === $id) {
                continue;
            }
            $ids[$id] = $id;
            if (\count($ids) >= self::MAX_TOPICS) {
                break;
            }
        }

        return array_values($ids);
    }

    /**
     * @param array<int, Category> $byId
     * @param array<string, int>   $bySlug
     * @param array<string, int>   $byName
     */
    private function matchTopicItem(mixed $item, array $byId, array $bySlug, array $byName): ?int
    {
        if (\is_int($item) || (\is_string($item) && ctype_digit(trim($item)))) {
            $id = (int) $item;

            return isset($byId[$id]) ? $id : null;
        }

        if (\is_array($item)) {
            if (isset($item['id']) && (\is_int($item['id']) || ctype_digit((string) $item['id']))) {
                $id = (int) $item['id'];

                return isset($byId[$id]) ? $id : null;
            }
            if (isset($item['slug']) && \is_string($item['slug'])) {
                $slug = strtolower(trim($item['slug']));

                return $bySlug[$slug] ?? null;
            }
            if (isset($item['name']) && \is_string($item['name'])) {
                $name = mb_strtolower(trim($item['name']), 'UTF-8');

                return $byName[$name] ?? $bySlug[strtolower($this->slugger->slugify($item['name']))] ?? null;
            }

            return null;
        }

        if (!\is_string($item)) {
            return null;
        }

        $token = trim($item);
        if ('' === $token) {
            return null;
        }

        $lower = mb_strtolower($token, 'UTF-8');
        $slug = strtolower($this->slugger->slugify($token));

        return $bySlug[$lower] ?? $bySlug[$slug] ?? $byName[$lower] ?? null;
    }

    /**
     * Best-effort topic pick when the model omits categoryIds.
     *
     * @param list<Category> $topics
     *
     * @return list<int>
     */
    private function inferCategoryIds(string $haystack, array $topics): array
    {
        $hay = mb_strtolower($haystack, 'UTF-8');
        $scored = [];

        foreach ($topics as $category) {
            $id = $category->getId();
            $name = mb_strtolower((string) $category->getName(), 'UTF-8');
            $slug = strtolower((string) $category->getSlug());
            if (null === $id || '' === $name) {
                continue;
            }

            $score = 0;
            if (mb_strlen($name, 'UTF-8') >= 2 && preg_match('/\b'.preg_quote($name, '/').'\b/u', $hay)) {
                $score += 10 + mb_strlen($name, 'UTF-8');
            }
            $slugPhrase = str_replace('-', ' ', $slug);
            if ('' !== $slugPhrase && str_contains($hay, $slugPhrase)) {
                $score += 8 + \strlen($slugPhrase);
            } elseif ('' !== $slug && str_contains($hay, $slug)) {
                $score += 6 + \strlen($slug);
            }

            if ($score > 0) {
                $scored[$id] = $score;
            }
        }

        if ([] === $scored) {
            return [];
        }

        arsort($scored);

        return array_map('intval', array_slice(array_keys($scored), 0, self::MAX_TOPICS));
    }

    private function requireAuthor(): User
    {
        $author = $this->users->findOneBy(['email' => $this->authorEmail, 'deletedAt' => null]);
        if (null === $author) {
            throw new \RuntimeException(sprintf('MCP author "%s" does not exist (MCP_AUTHOR_EMAIL).', $this->authorEmail));
        }
        if (!$author->isAdmin()) {
            throw new \RuntimeException(sprintf('MCP author "%s" is not an admin.', $this->authorEmail));
        }

        return $author;
    }
}
