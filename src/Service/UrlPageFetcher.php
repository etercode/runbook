<?php

namespace App\Service;

/**
 * Fetches public http(s) pages, extracts readable text + media, and stores
 * downloadable images/videos under public/uploads for Markdown embeds.
 */
class UrlPageFetcher
{
    private const MAX_URLS = 2;
    private const MAX_BYTES = 1_200_000;
    private const MAX_TEXT_CHARS = 50000;
    private const TIMEOUT_SEC = 20;
    private const MEDIA_TIMEOUT_SEC = 45;
    private const MAX_IMAGES = 12;
    private const MAX_FILE_VIDEOS = 3;

    private int $imageCount = 0;
    private int $fileVideoCount = 0;

    public function __construct(
        private readonly ImageStorage $storage,
    ) {
    }

    /**
     * @return list<string>
     */
    public function extractUrls(string ...$texts): array
    {
        $found = [];
        foreach ($texts as $text) {
            if ('' === $text) {
                continue;
            }
            if (!preg_match_all('#https?://[^\s<>"\')\]]+#iu', $text, $matches)) {
                continue;
            }
            foreach ($matches[0] as $raw) {
                $url = rtrim($raw, '.,;:!?');
                if (!$this->isAllowedUrl($url)) {
                    continue;
                }
                $found[$url] = $url;
                if (\count($found) >= self::MAX_URLS) {
                    return array_values($found);
                }
            }
        }

        return array_values($found);
    }

    /**
     * @param list<string> $urls
     *
     * @return list<array{url: string, title: string|null, text: string, error: string|null, media: list<string>}>
     */
    public function fetchMany(array $urls): array
    {
        $out = [];
        foreach (array_slice($urls, 0, self::MAX_URLS) as $url) {
            $out[] = $this->fetchOne($url);
        }

        return $out;
    }

    /**
     * @return array{url: string, title: string|null, text: string, error: string|null, media: list<string>}
     */
    public function fetchOne(string $url): array
    {
        $this->imageCount = 0;
        $this->fileVideoCount = 0;

        if (!$this->isAllowedUrl($url)) {
            return ['url' => $url, 'title' => null, 'text' => '', 'error' => 'URL not allowed.', 'media' => []];
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_TIMEOUT => self::TIMEOUT_SEC,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_USERAGENT => 'RunbookBot/1.0 (+ask-help; media-aware)',
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_ENCODING => '',
            CURLOPT_HTTPHEADER => [
                'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,text/plain;q=0.8,*/*;q=0.5',
            ],
        ]);

        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $finalUrl = (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        $contentType = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        $error = curl_error($ch);
        unset($ch);

        if (false === $body) {
            return ['url' => $url, 'title' => null, 'text' => '', 'error' => 'Fetch failed: '.$error, 'media' => []];
        }
        if (!$this->isAllowedUrl($finalUrl)) {
            return ['url' => $url, 'title' => null, 'text' => '', 'error' => 'Redirect target not allowed.', 'media' => []];
        }
        if ($status < 200 || $status >= 300) {
            return ['url' => $url, 'title' => null, 'text' => '', 'error' => 'HTTP '.$status, 'media' => []];
        }

        $raw = (string) $body;
        if (\strlen($raw) > self::MAX_BYTES) {
            $raw = substr($raw, 0, self::MAX_BYTES);
        }

        $ctype = strtolower(explode(';', $contentType)[0] ?? '');
        if (str_contains($ctype, 'application/json') || str_starts_with(ltrim($raw), '{') || str_starts_with(ltrim($raw), '[')) {
            $text = $this->truncate($this->normalizeWhitespace($raw));

            return ['url' => $finalUrl, 'title' => null, 'text' => $text, 'error' => null, 'media' => []];
        }

        [$title, $text, $media] = $this->htmlToMarkdown($raw, $finalUrl);
        $text = $this->truncate($text);
        if ('' === $text) {
            return ['url' => $finalUrl, 'title' => $title, 'text' => '', 'error' => 'No readable text extracted.', 'media' => $media];
        }

        return ['url' => $finalUrl, 'title' => $title, 'text' => $text, 'error' => null, 'media' => $media];
    }

    /**
     * Download any remaining remote images/videos in Markdown and rewrite to /uploads/.
     * YouTube blocks are left as-is.
     */
    public function localizeMarkdownMedia(string $markdown): string
    {
        $this->imageCount = 0;
        $this->fileVideoCount = 0;

        $markdown = preg_replace_callback(
            '/!\[([^\]]*)\]\((https?:\/\/[^)\s]+)\)/',
            function (array $m): string {
                $alt = $m[1];
                $url = $m[2];
                if (str_starts_with($url, '/uploads/')) {
                    return $m[0];
                }
                if ($this->imageCount >= self::MAX_IMAGES || !$this->isAllowedUrl($url)) {
                    return $m[0];
                }
                ++$this->imageCount;
                $local = $this->downloadAndStore($url);

                return null === $local ? $m[0] : '!['.$alt.']('.$local.')';
            },
            $markdown,
        ) ?? $markdown;

        $markdown = preg_replace_callback(
            '/(^|\n):::video\n(https?:\/\/[^\n]+)\n:::/',
            function (array $m): string {
                $url = trim($m[2]);
                if (str_starts_with($url, '/uploads/') || !$this->isAllowedUrl($url)) {
                    return $m[0];
                }
                if ($this->fileVideoCount >= self::MAX_FILE_VIDEOS) {
                    return $m[0];
                }
                ++$this->fileVideoCount;
                $local = $this->downloadAndStore($url);

                return null === $local ? $m[0] : $m[1].":::video\n{$local}\n:::";
            },
            $markdown,
        ) ?? $markdown;

        return $markdown;
    }

    public function isAllowedUrl(string $url): bool
    {
        $parts = parse_url($url);
        if (!\is_array($parts)) {
            return false;
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (!\in_array($scheme, ['http', 'https'], true)) {
            return false;
        }
        $host = strtolower((string) ($parts['host'] ?? ''));
        if ('' === $host) {
            return false;
        }
        if ('localhost' === $host || str_ends_with($host, '.localhost') || str_ends_with($host, '.local')) {
            return false;
        }

        if (filter_var($host, \FILTER_VALIDATE_IP)) {
            return $this->isPublicIp($host);
        }

        $ips = @gethostbynamel($host) ?: [];
        if ([] === $ips) {
            return !str_starts_with($host, 'internal.');
        }
        foreach ($ips as $ip) {
            if (!$this->isPublicIp($ip)) {
                return false;
            }
        }

        return true;
    }

    private function isPublicIp(string $ip): bool
    {
        return false !== filter_var(
            $ip,
            \FILTER_VALIDATE_IP,
            \FILTER_FLAG_NO_PRIV_RANGE | \FILTER_FLAG_NO_RES_RANGE,
        );
    }

    /**
     * @return array{0: ?string, 1: string, 2: list<string>}
     */
    private function htmlToMarkdown(string $html, string $baseUrl): array
    {
        $title = null;
        if (preg_match('#<title[^>]*>(.*?)</title>#is', $html, $m)) {
            $title = $this->normalizeWhitespace(html_entity_decode($m[1], \ENT_QUOTES | \ENT_HTML5, 'UTF-8'));
            if ('' === $title) {
                $title = null;
            }
        }

        $media = [];
        $html = preg_replace('#<(script|style|noscript)[^>]*>.*?</\1>#is', ' ', $html) ?? $html;
        $html = preg_replace('#<!--.*?-->#s', ' ', $html) ?? $html;

        // YouTube (and similar) iframes → :::youtube blocks
        $html = preg_replace_callback(
            '#<iframe\b[^>]*>.*?</iframe>#is',
            function (array $m) use (&$media): string {
                if (!preg_match('#\bsrc=["\']([^"\']+)["\']#i', $m[0], $src)) {
                    return "\n";
                }
                $id = $this->parseYouTubeId($src[1]);
                if (null === $id) {
                    return "\n";
                }
                $media[] = 'youtube:'.$id;

                return "\n\n:::youtube\n{$id}\n:::\n\n";
            },
            $html,
        ) ?? $html;

        // <video> / <source>
        $html = preg_replace_callback(
            '#<video\b[^>]*>.*?</video>#is',
            function (array $m) use ($baseUrl, &$media): string {
                $block = $m[0];
                $src = null;
                if (preg_match('#\bsrc=["\']([^"\']+)["\']#i', $block, $s)) {
                    $src = $s[1];
                } elseif (preg_match('#<source\b[^>]*\bsrc=["\']([^"\']+)["\']#i', $block, $s)) {
                    $src = $s[1];
                }
                if (null === $src) {
                    return "\n";
                }
                $md = $this->embedFileVideo($src, $baseUrl, $media);

                return null === $md ? "\n" : "\n\n{$md}\n\n";
            },
            $html,
        ) ?? $html;

        // <img>
        $html = preg_replace_callback(
            '#<img\b[^>]*>#is',
            function (array $m) use ($baseUrl, &$media): string {
                $tag = $m[0];
                $src = $this->pickImageSrc($tag);
                if (null === $src) {
                    return '';
                }
                $alt = '';
                if (preg_match('#\balt=["\']([^"\']*)["\']#i', $tag, $a)) {
                    $alt = $this->normalizeWhitespace(html_entity_decode($a[1], \ENT_QUOTES | \ENT_HTML5, 'UTF-8'));
                }
                $md = $this->embedImage($src, $alt, $baseUrl, $media);

                return null === $md ? '' : "\n\n{$md}\n\n";
            },
            $html,
        ) ?? $html;

        // Drop remaining iframes/svg after media extraction.
        $html = preg_replace('#<(iframe|svg)[^>]*>.*?</\1>#is', ' ', $html) ?? $html;

        // Lightweight HTML → Markdown structure.
        $html = preg_replace_callback(
            '#<h([1-6])\b[^>]*>(.*?)</h\1>#is',
            static function (array $m): string {
                $level = max(2, min(6, (int) $m[1] + 1)); // keep page title as h1 elsewhere
                $inner = trim(strip_tags($m[2]));

                return "\n\n".str_repeat('#', $level).' '.$inner."\n\n";
            },
            $html,
        ) ?? $html;
        $html = preg_replace('#<li\b[^>]*>#i', "\n- ", $html) ?? $html;
        $html = preg_replace('#</(p|div|tr|section|article|header|footer|ul|ol|table|blockquote)>#i', "\n\n", $html) ?? $html;
        $html = preg_replace('#<(br|hr)\s*/?>#i', "\n", $html) ?? $html;
        $html = preg_replace_callback(
            '#<pre\b[^>]*>(.*?)</pre>#is',
            static function (array $m): string {
                $code = html_entity_decode(strip_tags($m[1]), \ENT_QUOTES | \ENT_HTML5, 'UTF-8');

                return "\n\n```\n".trim($code)."\n```\n\n";
            },
            $html,
        ) ?? $html;

        $text = html_entity_decode(strip_tags($html), \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
        // Keep our media fences intact (strip_tags already left them as text).
        $text = $this->normalizeWhitespace($text);

        return [$title, $text, array_values(array_unique($media))];
    }

    /**
     * @param list<string> $media
     */
    private function embedImage(string $src, string $alt, string $baseUrl, array &$media): ?string
    {
        if ($this->imageCount >= self::MAX_IMAGES) {
            return null;
        }
        if (str_starts_with(strtolower($src), 'data:')) {
            return null;
        }

        $absolute = $this->resolveUrl($src, $baseUrl);
        if (null === $absolute || !$this->isAllowedUrl($absolute)) {
            return null;
        }

        // Skip obvious trackers / tiny icons by URL heuristics.
        if (preg_match('#(pixel|tracker|spacer|1x1|favicon)\b#i', $absolute)) {
            return null;
        }

        ++$this->imageCount;
        $local = $this->downloadAndStore($absolute);
        $url = $local ?? $absolute;
        $media[] = $url;
        $safeAlt = str_replace(['[', ']'], '', $alt);

        return '!['.$safeAlt.']('.$url.')';
    }

    /**
     * @param list<string> $media
     */
    private function embedFileVideo(string $src, string $baseUrl, array &$media): ?string
    {
        $absolute = $this->resolveUrl($src, $baseUrl);
        if (null === $absolute) {
            return null;
        }

        $yt = $this->parseYouTubeId($absolute);
        if (null !== $yt) {
            $media[] = 'youtube:'.$yt;

            return ":::youtube\n{$yt}\n:::";
        }

        if (!$this->isAllowedUrl($absolute)) {
            return null;
        }
        if ($this->fileVideoCount >= self::MAX_FILE_VIDEOS) {
            $media[] = $absolute;

            return ":::video\n{$absolute}\n:::";
        }

        ++$this->fileVideoCount;
        $local = $this->downloadAndStore($absolute);
        $url = $local ?? $absolute;
        $media[] = $url;

        return ":::video\n{$url}\n:::";
    }

    private function pickImageSrc(string $tag): ?string
    {
        if (preg_match('#\bsrc=["\']([^"\']+)["\']#i', $tag, $m)) {
            $src = trim($m[1]);
            if ('' !== $src && !str_starts_with(strtolower($src), 'data:')) {
                return $src;
            }
        }
        // Prefer the last (usually largest) candidate in srcset.
        if (preg_match('#\bsrcset=["\']([^"\']+)["\']#i', $tag, $m)) {
            $parts = preg_split('/\s*,\s*/', $m[1]) ?: [];
            $last = trim((string) end($parts));
            if (preg_match('#^(\S+)#', $last, $u)) {
                return $u[1];
            }
        }
        if (preg_match('#\bdata-src=["\']([^"\']+)["\']#i', $tag, $m)) {
            return trim($m[1]);
        }

        return null;
    }

    private function downloadAndStore(string $url): ?string
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_TIMEOUT => self::MEDIA_TIMEOUT_SEC,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_USERAGENT => 'RunbookBot/1.0 (+ask-help; media)',
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_ENCODING => '',
        ]);

        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $finalUrl = (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        $contentType = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        unset($ch);

        if (false === $body || $status < 200 || $status >= 300) {
            return null;
        }
        if (!$this->isAllowedUrl($finalUrl)) {
            return null;
        }

        try {
            return $this->storage->storeBinary((string) $body, $contentType);
        } catch (ImageStorageException) {
            return null;
        }
    }

    private function resolveUrl(string $src, string $baseUrl): ?string
    {
        $src = html_entity_decode(trim($src), \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
        if ('' === $src || str_starts_with($src, '#')) {
            return null;
        }
        if (preg_match('#^https?://#i', $src)) {
            return $src;
        }
        if (str_starts_with($src, '//')) {
            $scheme = parse_url($baseUrl, \PHP_URL_SCHEME) ?: 'https';

            return $scheme.':'.$src;
        }

        $base = parse_url($baseUrl);
        if (!\is_array($base) || empty($base['scheme']) || empty($base['host'])) {
            return null;
        }
        $origin = $base['scheme'].'://'.$base['host'].(isset($base['port']) ? ':'.$base['port'] : '');
        if (str_starts_with($src, '/')) {
            return $origin.$src;
        }

        $path = (string) ($base['path'] ?? '/');
        $dir = str_contains($path, '/') ? substr($path, 0, (int) strrpos($path, '/') + 1) : '/';

        return $origin.$dir.$src;
    }

    private function parseYouTubeId(string $input): ?string
    {
        $raw = trim($input);
        if ('' === $raw) {
            return null;
        }
        if (preg_match('/^[\w-]{11}$/', $raw)) {
            return $raw;
        }

        $parts = parse_url($raw);
        if (!\is_array($parts)) {
            return null;
        }
        $host = strtolower(preg_replace('/^www\./', '', (string) ($parts['host'] ?? '')) ?? '');
        $path = (string) ($parts['path'] ?? '');
        $query = [];
        if (!empty($parts['query'])) {
            parse_str((string) $parts['query'], $query);
        }

        if ('youtu.be' === $host) {
            $id = trim($path, '/');
            $id = explode('/', $id)[0] ?? '';

            return preg_match('/^[\w-]{11}$/', $id) ? $id : null;
        }

        if (\in_array($host, ['youtube.com', 'm.youtube.com', 'music.youtube.com', 'youtube-nocookie.com'], true)) {
            if (!empty($query['v']) && preg_match('/^[\w-]{11}$/', (string) $query['v'])) {
                return (string) $query['v'];
            }
            if (preg_match('#/(embed|shorts|live)/([\w-]{11})#', $path, $m)) {
                return $m[2];
            }
        }

        return null;
    }

    private function normalizeWhitespace(string $text): string
    {
        $text = str_replace("\0", '', $text);
        $text = preg_replace("/[ \t]+/u", ' ', $text) ?? $text;
        $text = preg_replace("/\n{3,}/u", "\n\n", $text) ?? $text;

        return trim($text);
    }

    private function truncate(string $text): string
    {
        if (mb_strlen($text, 'UTF-8') <= self::MAX_TEXT_CHARS) {
            return $text;
        }

        return rtrim(mb_substr($text, 0, self::MAX_TEXT_CHARS, 'UTF-8'))."\n…[truncated]";
    }
}
