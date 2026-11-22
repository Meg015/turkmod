<?php

declare(strict_types=1);

namespace App\Engine\Scraper\Support;

use DOMAttr;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMNodeList;
use DOMXPath;

require_once __DIR__ . '/ScraperEncodingNormalizer.php';
require_once __DIR__ . '/ScraperUrlGuard.php';
require_once dirname(__DIR__, 4) . '/helpers.php';
require_once dirname(__DIR__, 2) . '/Media/Support/helpers.php';

/**
 * Fetch, parse, download and translate scraped content.
 */

class ScraperEngine
{
    private string $userAgent;
    private int $timeout;
    private int $delay;
    private int $retryCount;
    private int $retryDelay;
    private bool $followRedirects;
    private bool $sslVerify;
    private string $proxyUrl;
    private string $customHeaders;
    private ?string $deeplApiKey;
    private string $imageSavePath;
    private string $imageFilenameMode;
    private array $allowedImageExtensions;
    private bool $cleanHtmlEnabled;
    private bool $stripScripts;
    private bool $stripIframes;
    private int $maxImageBytes;
    private array $imageSettings;
    private array $translationErrors = [];

    /**
     * İstek bazlı önbellek — aynı URL aynı request'te iki kez çekilmesin.
     */
    private static array $pageCache = [];

    /**
     * parseTopicPage önbelleği — aynı HTML tekrar parse edilmesin.
     */
    private static array $parseCache = [];

    /**
     * İstek önbelleğini temizler (her yeni request başında).
     */
    public static function clearCache(): void
    {
        self::$pageCache = [];
        self::$parseCache = [];
    }

    public function __construct(array $botSettings = [], ?array $imageSettings = null)
    {
        $this->userAgent = $botSettings['bot_user_agent'] ?? 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36';
        $this->timeout = (int)($botSettings['bot_request_timeout'] ?? 30);
        $this->delay = (int)($botSettings['bot_request_delay'] ?? 1000);
        $this->retryCount = max(0, (int)($botSettings['bot_retry_count'] ?? 1));
        $this->retryDelay = max(0, (int)($botSettings['bot_retry_delay'] ?? 750));
        $this->followRedirects = $this->settingEnabled($botSettings, 'bot_follow_redirects', '1');
        $this->sslVerify = $this->settingEnabled($botSettings, 'bot_ssl_verify', '1');
        $proxyUrl = trim((string)($botSettings['bot_proxy_url'] ?? ''));
        $this->proxyUrl = $this->isValidProxyUrl($proxyUrl) ? $proxyUrl : '';
        $this->customHeaders = trim((string)($botSettings['bot_custom_headers'] ?? ''));
        $this->deeplApiKey = trim((string)($botSettings['bot_deepl_api_key'] ?? ''));
        $rawImageSavePath = trim((string)($botSettings['bot_image_save_path'] ?? 'uploads/konu/'));
        if ($rawImageSavePath === '' || $rawImageSavePath === 'uploads' || $rawImageSavePath === 'uploads/') {
            $rawImageSavePath = 'uploads/konu';
        }
        $rawImageSavePath = str_replace('\\', '/', $rawImageSavePath);
        $rawImageSavePath = preg_replace('#/+#', '/', $rawImageSavePath) ?: '';
        if (
            !str_starts_with($rawImageSavePath, 'uploads/') ||
            str_contains($rawImageSavePath, '../') ||
            str_contains($rawImageSavePath, '/..')
        ) {
            $rawImageSavePath = 'uploads/konu';
        }
        $this->imageSavePath = rtrim($rawImageSavePath, '/') . '/';
        $imageFilenameMode = $botSettings['bot_image_filename_mode'] ?? 'slug';
        $this->imageFilenameMode = in_array($imageFilenameMode, ['slug', 'hash', 'original'], true)
            ? $imageFilenameMode
            : 'slug';
        $extensions = array_filter(array_map('trim', explode(',', strtolower((string)($botSettings['bot_allowed_image_extensions'] ?? 'jpg,jpeg,png,webp,gif')))));
        $this->allowedImageExtensions = $extensions ?: ['jpg', 'jpeg', 'png', 'webp', 'gif'];
        $this->cleanHtmlEnabled = $this->settingEnabled($botSettings, 'bot_clean_html', '1');
        $this->stripScripts = $this->settingEnabled($botSettings, 'bot_strip_scripts', '1');
        $this->stripIframes = $this->settingEnabled($botSettings, 'bot_strip_iframes', '1');
        $this->maxImageBytes = max(1, (int)($botSettings['bot_max_image_bytes'] ?? 8 * 1024 * 1024));
        $this->imageSettings = $imageSettings ?? \mediaImageSettings($GLOBALS['pdo'] ?? null);
    }

    private function settingEnabled(array $settings, string $key, mixed $default = false): bool
    {
        return $this->boolValue($settings[$key] ?? $default, $default);
    }

    private function boolValue(mixed $value, mixed $default = false): bool
    {
        if (function_exists('scraperBoolValue')) {
            return \scraperBoolValue($value, $default);
        }

        if ($value === null || (is_string($value) && trim($value) === '')) {
            $value = $default;
        }

        if (is_bool($value)) {
            return $value;
        }

        $normalized = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($normalized !== null) {
            return $normalized;
        }

        return (bool) filter_var($default, FILTER_VALIDATE_BOOLEAN);
    }

    private function isSafeFetchUrl(string $url): bool
    {
        return ScraperUrlGuard::isSafe($url);
    }

    private function isSteamCommunityUrl(string $url): bool
    {
        $host = strtolower((string)(parse_url($url, PHP_URL_HOST) ?: ''));
        return $host === 'steamcommunity.com' || $host === 'www.steamcommunity.com';
    }

    private function isModsClubSource(string $url, string $baseUrl): bool
    {
        foreach ([$url, $baseUrl] as $candidate) {
            $host = strtolower((string)(parse_url($candidate, PHP_URL_HOST) ?: ''));
            $host = preg_replace('/^www\./i', '', $host) ?? $host;
            if ($host === 'mods.club' || str_ends_with($host, '.mods.club')) {
                return true;
            }
        }

        return false;
    }

    private function isModsGamingUrl(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        return in_array($host, ['modsgaming.us', 'www.modsgaming.us'], true);
    }

    private function isModsGamingDownloadUrl(string $url): bool
    {
        return $this->isModsGamingUrl($url)
            && preg_match('~^/load/0-0-1-\d+-\d+$~D', (string) parse_url($url, PHP_URL_PATH)) === 1;
    }

    private function stripModTitleVersionSuffixes(string $title): string
    {
        $number = '\d+(?:[.,](?:\d+|[x*]))+';
        $wildcard = '\d+(?:[.,]\d+)*[.,][x*]';
        $version = '(?:v\.?\s*)?' . $number;
        $range = $version . '(?:\s*[-–—/]\s*' . $version . ')?';
        $plainSuffix = '\s+(?:v\.?\s*' . $number . '|' . $wildcard . ')';
        $bracketedSuffix = '\s*[\(\[\{]\s*' . $range . '\s*[\)\]\}]';
        $suffixes = '~(?:(?:\s+[-–—])?(?:' . $plainSuffix . '|' . $bracketedSuffix . '))+\s*\z~iu';

        $cleaned = trim(preg_replace($suffixes, '', $title) ?? $title);
        return $cleaned !== '' ? $cleaned : $title;
    }

    private function normalizeModTitleVersion(string $title, string $detectedVersion, bool $normalizeVersionBrackets): string
    {
        $title = trim($title);
        if ($title === '') {
            return $title;
        }

        if ($normalizeVersionBrackets) {
            $title = strtr($title, ['[' => '(', ']' => ')', '{' => '(', '}' => ')']);
        }

        // 1. Replace commas in version-like numbers with dots (e.g. (1,60) -> (1.60), v1,60 -> v1.60)
        $title = preg_replace('/(?<=\d),(?=\d)/u', '.', $title) ?? $title;

        // Game version pattern matches ETS2/ATS game versions: 1.30 to 1.99, 1.100+, or ranges like 1.50 - 1.53
        $gameVerPattern = '1\.(?:[3-9]\d|[1-9]\d{2,})(?:\s*[-–—\/]\s*1\.(?:[3-9]\d|[1-9]\d{2,}))?';

        // 2. Remove parenthesized or bracketed mod versions like (1.1.1), (3.0), (3.4.1), [1.1.1]
        // But do NOT remove if it's a valid game version like (1.60) or (1.50 - 1.53)
        $title = preg_replace_callback('/\s*[\(\[\{]\s*(v?\s*[^\)\]\}]+)\s*[\)\]\}]/iu', static function (array $match) use ($gameVerPattern): string {
            $inner = trim($match[1] ?? '');
            if (preg_match('/^v?\s*' . $gameVerPattern . '$/iu', $inner)) {
                return $match[0]; // Keep game version inside parens
            }
            return ''; // Strip parenthesized mod version
        }, $title) ?? $title;

        // 3. Remove mod versions prefixed by 'v' or 'v.' like v1.7, v4.0, v1.1.1, v3.4.1 (unless it's game version v1.60)
        $title = preg_replace_callback('/\s+v\.?\s*(\d+(?:\.\d+)+)\b/iu', static function (array $match) use ($gameVerPattern): string {
            $num = trim($match[1] ?? '');
            if (preg_match('/^' . $gameVerPattern . '$/iu', $num)) {
                return $match[0]; // Keep game version like v1.60
            }
            return ''; // Strip mod version like v1.7 or v4.0
        }, $title) ?? $title;

        // Clean up double spaces or trailing punctuation
        $title = preg_replace('/\s{2,}/u', ' ', $title) ?? $title;
        $title = trim($title, " \t\n\r\0\x0B-");

        // 4. Normalize game version (like v1.60, 1.60, (1.60), (1.50 - 1.53)) at the end of title to (1.60)
        $hasGameVersion = false;
        if (preg_match('/\s+v?\s*(' . $gameVerPattern . ')\s*$/iu', $title, $m)) {
            $ver = preg_replace('/\s*[-–—\/]\s*/u', ' - ', $m[1]) ?? $m[1];
            $title = preg_replace('/\s+v?\s*' . $gameVerPattern . '\s*$/iu', '', $title) ?? $title;
            $title = trim($title, " \t\n\r\0\x0B-") . ' (' . $ver . ')';
            $hasGameVersion = true;
        } elseif (preg_match('/\s*\((' . $gameVerPattern . ')\)\s*$/iu', $title, $m)) {
            $ver = preg_replace('/\s*[-–—\/]\s*/u', ' - ', $m[1]) ?? $m[1];
            $title = preg_replace('/\s*\((' . $gameVerPattern . ')\)\s*$/iu', '', $title) ?? $title;
            $title = trim($title, " \t\n\r\0\x0B-") . ' (' . $ver . ')';
            $hasGameVersion = true;
        }

        // 5. If title didn't contain a valid game version, but a detected game version was found from content, append it as (X.YY)
        $detectedVersion = trim($detectedVersion);
        if (!$hasGameVersion && $detectedVersion !== '') {
            $detectedVersion = str_replace(',', '.', $detectedVersion);
            if (!str_starts_with($detectedVersion, '(')) {
                $detectedVersion = '(' . $detectedVersion . ')';
            }
            $title .= ' ' . $detectedVersion;
        }

        return trim($title);
    }

    private function steamCommunityHeaders(string $url): array
    {
        if (!$this->isSteamCommunityUrl($url)) {
            return [];
        }

        return [
            'Cookie: birthtime=568022401; lastagecheckage=1-January-1988; mature_content=1',
            'Referer: https://steamcommunity.com/',
        ];
    }

    /**
     * Fetch a page via cURL and return HTML content.
     */
    public function fetchPage(string $url, array $customHeaders = []): ?string
    {
        $html = $this->fetchUrl($url, $customHeaders, false);
        return is_string($html) ? $this->normalizeHtmlEncoding($html) : null;
    }

    protected function fetchBinary(string $url, array $customHeaders = []): ?string
    {
        return $this->fetchUrl($url, $customHeaders, true);
    }

    public function fetchPreviewImage(string $url): ?array
    {
        $data = $this->fetchBinary($url);
        if (!is_string($data) || $data === '' || strlen($data) > $this->maxImageBytes) {
            return null;
        }

        $info = @getimagesizefromstring($data);
        if (!is_array($info) || empty($info['mime']) || $info[0] < 1 || $info[1] < 1 || (float)$info[0] * $info[1] > 24000000 || !str_starts_with((string)$info['mime'], 'image/')) {
            return null;
        }

        $mime = strtolower((string)$info['mime']);
        $mimeExtensions = [
            'image/jpeg' => ['jpg', 'jpeg'],
            'image/png' => ['png'],
            'image/gif' => ['gif'],
            'image/webp' => ['webp'],
        ];

        $allowed = false;
        foreach ($mimeExtensions[$mime] ?? [] as $extension) {
            if (in_array($extension, $this->allowedImageExtensions, true)) {
                $allowed = true;
                break;
            }
        }

        return $allowed ? ['data' => $data, 'mime' => $mime] : null;
    }

    private function fetchUrl(string $url, array $customHeaders = [], bool $binary = false, bool $resolveDownloadRedirect = false): ?string
    {
        if (!$this->isSafeFetchUrl($url)) {
            return null;
        }

        if (!function_exists('curl_init')) {
            return null;
        }

        // HTTP sayfaları için önbellek (binary değilse)
        if (!$binary && !$resolveDownloadRedirect) {
            $cacheKey = 'page:' . $url;
            if (array_key_exists($cacheKey, self::$pageCache)) {
                return self::$pageCache[$cacheKey];
            }
        }

        $headers = $binary
            ? ['Accept: image/webp,image/jpeg,image/png,image/gif', 'Accept-Language: tr,en;q=0.5']
            : ['Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8', 'Accept-Language: tr,en;q=0.5'];
        array_push($headers, ...$this->steamCommunityHeaders($url));
        if ($this->customHeaders !== '') {
            $customHeaders[] = $this->customHeaders;
        }
        if (!empty($customHeaders)) {
            array_push($headers, ...$this->sanitizeCustomHeaders(implode("\n", (array)$customHeaders)));
        }

        $currentUrl = $url;
        $redirects = 0;
        $maxRedirects = 5;
        $redirectTimeout = 10; // seconds
        $redirectStartTime = time();

        while (true) {
            $inspection = ScraperUrlGuard::inspect($currentUrl);
            if ($inspection === null) {
                return null;
            }

            // Redirect timeout protection
            if (time() - $redirectStartTime > $redirectTimeout) {
                return null;
            }

            // Redirect limit protection
            if ($redirects >= $maxRedirects) {
                return null;
            }

            for ($attempt = 0; $attempt <= $this->retryCount; $attempt++) {
            $requestHeaders = $headers;
            array_push($requestHeaders, ...$this->steamCommunityHeaders($currentUrl));
            $connectTimeout = max(1, min(10, $this->timeout));
            $ch = curl_init();
            $curlOptions = [
                CURLOPT_URL            => $currentUrl,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_HEADER         => !$resolveDownloadRedirect,
                CURLOPT_MAXREDIRS      => 0,
                CURLOPT_TIMEOUT        => $this->timeout,
                CURLOPT_CONNECTTIMEOUT => $connectTimeout,
                CURLOPT_USERAGENT      => $this->userAgent,
                CURLOPT_SSL_VERIFYPEER => $this->sslVerify,
                CURLOPT_SSL_VERIFYHOST => $this->sslVerify ? 2 : 0,
                CURLOPT_ENCODING       => '',
                CURLOPT_HTTPHEADER     => array_values(array_unique($requestHeaders)),
            ];
            if (defined('CURLOPT_PROTOCOLS')) {
                $curlOptions[CURLOPT_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
            }
            if (defined('CURLOPT_REDIR_PROTOCOLS')) {
                $curlOptions[CURLOPT_REDIR_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
            }
            if (defined('CURLOPT_RESOLVE')) {
                $curlOptions[CURLOPT_RESOLVE] = [$inspection['curl_resolve']];
            }
            if ($resolveDownloadRedirect) {
                // The source only sends Location for GET. Abort if a response body arrives.
                $curlOptions[CURLOPT_WRITEFUNCTION] = static fn ($handle, string $chunk): int => 0;
            }
            curl_setopt_array($ch, $curlOptions);
            if ($this->proxyUrl !== '') {
                curl_setopt($ch, CURLOPT_PROXY, $this->proxyUrl);
            }

            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $headerSize = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
            $downloadTarget = $resolveDownloadRedirect ? curl_getinfo($ch, CURLINFO_REDIRECT_URL) : '';
            unset($ch);

            if ($resolveDownloadRedirect) {
                if ($httpCode < 300 || $httpCode >= 400 || !$downloadTarget || !$this->isSafeFetchUrl($downloadTarget)) {
                    return null;
                }
                if (!$this->isModsGamingDownloadUrl($downloadTarget)) {
                    return $downloadTarget;
                }
                if (!$this->followRedirects) {
                    return null;
                }
                $currentUrl = $downloadTarget;
                $redirects++;
                continue 2;
            }

            if (is_string($response) && $httpCode >= 300 && $httpCode < 400 && $this->followRedirects) {
                $headerBlock = substr($response, 0, $headerSize);
                if (preg_match('/^Location:\s*(.+)$/mi', $headerBlock, $matches) === 1) {
                    $nextUrl = $this->resolveRedirectUrl($currentUrl, trim($matches[1]));
                    if ($nextUrl === null || !$this->isSafeFetchUrl($nextUrl) || ++$redirects > 5) {
                        return null;
                    }
                    $currentUrl = $nextUrl;
                    continue 2;
                }
            }

            $body = is_string($response) ? substr($response, $headerSize) : null;
            if ($httpCode >= 200 && $httpCode < 300 && is_string($body) && $body !== '') {
                // Önbelleğe kaydet
                if (!$binary) {
                    self::$pageCache['page:' . $url] = $body;
                }
                return $body;
            }
            if ($attempt < $this->retryCount && $this->retryDelay > 0) {
                usleep($this->retryDelay * 1000);
            }
        }

        return null;
        }
    }

    private function resolveRedirectUrl(string $baseUrl, string $location): ?string
    {
        if ($location === '') {
            return null;
        }
        return $this->resolveUrl($location, $baseUrl) ?: null;
    }

    private function normalizeHtmlEncoding(string $html): string
    {
        return ScraperEncodingNormalizer::normalizeHtml($html);
    }

    private function prepareHtmlForDom(string $html, bool $prependMeta = true): string
    {
        $html = $this->normalizeHtmlEncoding($html);
        $html = preg_replace('/<meta[^>]+charset=["\']?[^"\'>\s]+["\']?[^>]*>/i', '', $html) ?? $html;

        return $prependMeta
            ? '<meta charset="UTF-8">' . $html
            : $html;
    }

    /**
     * Parse HTML and extract content using CSS selectors.
     */
    public function parseTopicPage(string $html, array $selectors, string $baseUrl = ''): array
    {
        // Aynı HTML'i tekrar parse etme (önbellek)
        $cacheKey = hash('sha256', serialize([
            $html, $selectors, $baseUrl, $this->cleanHtmlEnabled, $this->stripScripts, $this->stripIframes,
        ]));
        if (array_key_exists($cacheKey, self::$parseCache)) {
            return self::$parseCache[$cacheKey];
        }

        $result = [
            'title'          => '',
            'source_published_at' => null,
            'content'        => '',
            'images'         => [],
            'download_links' => [],
        ];

        libxml_use_internal_errors(true);
        $doc = new DOMDocument('1.0', 'UTF-8');
        $html = $this->prepareHtmlForDom($html);
        $doc->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($doc);
        libxml_clear_errors();
        $result['source_published_at'] = $this->findSourcePublishedAt($xpath, $baseUrl);

        // Title
        if (!empty($selectors['title'])) {
            $xp = $this->cssToXPath($selectors['title']);
            $nodes = $xpath->query($xp);
            if ($nodes && $nodes->length > 0) {
                $result['title'] = trim($nodes->item(0)->textContent);
            }
        }

        // Content
        if (!empty($selectors['content'])) {
            $xp = $this->cssToXPath($selectors['content']);
            $nodes = $xpath->query($xp);
            if ($nodes && $nodes->length > 0) {
                // Remove .post-meta elements
                $metaNodes = $xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " post-meta ")]');
                if ($metaNodes) {
                    foreach ($metaNodes as $metaNode) {
                        if ($metaNode->parentNode) {
                            $metaNode->parentNode->removeChild($metaNode);
                        }
                    }
                }

                $innerHtml = '';
                foreach ($nodes as $node) {
                    $innerHtml .= $this->getInnerHtml($doc, $node);
                }
                $result['content'] = $this->cleanHtmlWithSettings($innerHtml);
            }
        }

        // Images
        if (!empty($selectors['images'])) {
            $xp = $this->cssToXPath($selectors['images']);
            $nodes = $xpath->query($xp);
            if ($nodes) {
                foreach ($nodes as $node) {
                    $src = $node instanceof DOMElement ? $this->extractImageSource($node) : '';
                    if (empty($src) && strtolower($node->nodeName) === 'a') {
                        $src = $node->getAttribute('href');
                    }
                    if ($src && !str_starts_with($src, 'data:image')) {
                        $resolved = $this->resolveUrl($src, $baseUrl);
                        if (!in_array($resolved, $result['images'])) {
                            $result['images'][] = $resolved;
                        }
                    }
                }
            }
        }

        // Download Links
        if (!empty($selectors['download_links'])) {
            $xp = $this->cssToXPath($selectors['download_links']);
            $nodes = $xpath->query($xp);
            if ($nodes) {
                $seenDlUrls = [];
                foreach ($nodes as $node) {
                    $href = $node->getAttribute('href');
                    $text = trim($node->textContent) ?: 'Link';
                    if ($this->isUsableHref($href)) {
                        $resolvedUrl = $this->resolveUrl($href, $baseUrl);
                        if (!in_array($resolvedUrl, $seenDlUrls, true)) {
                            $seenDlUrls[] = $resolvedUrl;
                            $result['download_links'][] = [
                                'name' => $text,
                                'url'  => $resolvedUrl,
                            ];
                        }
                    }
                }
            }
        }

        // Parse sonucunu önbelleğe kaydet
        self::$parseCache[$cacheKey] = $result;

        return $result;
    }

    private function findSourcePublishedAt(DOMXPath $xpath, string $url): ?string
    {
        $query = '//meta[@property="article:published_time"]/@content'
            . ' | //*[@itemprop="datePublished"]/@content'
            . ' | //*[@itemprop="datePublished"]/@datetime';
        if ($this->isModsClubSource($url, '')) {
            $query .= ' | //span[contains(concat(" ", normalize-space(@class), " "), " post-meta-item ")]'
                . '[i[contains(concat(" ", normalize-space(@class), " "), " ya-calendar ")]]';
        }
        foreach ($xpath->query($query) as $node) {
            $publishedAt = self::normalizeSourcePublishedAt($node->textContent);
            if ($publishedAt !== null) {
                return $publishedAt;
            }
        }

        return null;
    }

    public static function normalizeSourcePublishedAt(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $value = trim($value);
        if (preg_match('/^\d{4}-\d{2}-\d{2}(?:[T ]\d{2}:\d{2}(?::\d{2}(?:\.\d+)?)?(?:Z|[+-]\d{2}:?\d{2})?)?$/D', $value) !== 1) {
            return null;
        }
        try {
            $date = new \DateTimeImmutable($value);
        } catch (\Exception) {
            return null;
        }
        if (\DateTimeImmutable::getLastErrors() !== false || $date->getTimestamp() <= 0 || $date->getTimestamp() > 2147483647) {
            return null;
        }

        return $date->setTimezone(new \DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s');
    }

    /**
     * Discover topic URLs from a category listing page with pagination in a single HTML parse.
     * Combines discoverTopicUrls + discoverPaginationUrl to avoid parsing the same HTML twice.
     */
    public function discoverTopicUrlsWithPagination(string $html, array $selectors, string $baseUrl = ''): array
    {
        $items = [];
        $urls = [];
        $nextUrl = '';
        libxml_use_internal_errors(true);
        $doc = new DOMDocument('1.0', 'UTF-8');
        $html = $this->prepareHtmlForDom($html);
        $doc->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($doc);
        libxml_clear_errors();

        // Discover topic URLs
        $selector = $selectors['topic_list'] ?? $selectors['topic_link'] ?? '';
        if ($selector !== '') {
            $xp = $this->cssToXPath($selector);
            $nodes = $xpath->query($xp);
            if ($nodes) {
                foreach ($nodes as $node) {
                    $href = '';
                    $title = '';
                    $image = '';
                    
                    if (!empty($selectors['topic_list']) && !empty($selectors['topic_link']) && strtolower($node->nodeName) !== 'a') {
                        $linkXpath = $this->cssToXPath($selectors['topic_link']);
                        $linkXpath = preg_replace('#^//#', './/', $linkXpath);
                        $links = $xpath->query($linkXpath, $node);
                        if ($links && $links->length > 0) {
                            $a = $links->item(0);
                            $href = $a->getAttribute('href');
                            $title = trim($a->textContent);
                        }
                        $image = $this->extractThumbnailNearNode($node, $xpath);
                    } elseif (strtolower($node->nodeName) === 'a') {
                        $href = $node->getAttribute('href');
                        $title = trim($node->textContent);
                        
                        $image = $this->extractThumbnailNearNode($node, $xpath);
                    } else {
                        $links = $node->getElementsByTagName('a');
                        if ($links->length > 0) {
                            $a = $links->item(0);
                            $href = $a->getAttribute('href');
                            $title = trim($a->textContent);
                            if ($title === '') {
                                foreach ($links as $l) {
                                    if (trim($l->textContent) !== '') {
                                        $title = trim($l->textContent);
                                        break;
                                    }
                                }
                            }
                        }
                        
                        $image = $this->extractThumbnailNearNode($node, $xpath);
                    }
                    
                    if ($this->isUsableHref($href)) {
                        $resolved = $this->resolveUrl($href, $baseUrl);
                        if (!in_array($resolved, $urls)) {
                            $urls[] = $resolved;
                            $resolvedImg = $image ? $this->resolveUrl($image, $baseUrl) : '';
                            $items[] = [
                                'url' => $resolved,
                                'title' => $title,
                                'image' => $resolvedImg
                            ];
                        }
                    }
                }
            }
        }

        // Discover pagination URL using same DOM
        $selector = trim((string)($selectors['pagination'] ?? ''));
        $queries = [];
        if ($selector !== '') {
            $queries[] = $this->cssToXPath($selector);
        }
        $queries[] = '//a[contains(concat(" ", normalize-space(translate(@rel, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz")), " "), " next ")]';
        $queries[] = '//a[contains(translate(@title, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz"), "next") or contains(translate(@aria-label, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz"), "next") or contains(translate(@title, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz"), "sonraki") or contains(translate(@aria-label, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz"), "sonraki")]';
        $queries[] = '//a[contains(concat(" ", normalize-space(@class), " "), " next ")]';
        $queries[] = '//*[contains(concat(" ", normalize-space(@class), " "), " next ")]//a';
        $queries[] = '//nav//a';
        $queries[] = '//*[contains(translate(@class, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz"), "pagination") or contains(translate(@class, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz"), "pager") or contains(translate(@class, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz"), "page-numbers") or contains(translate(@class, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz"), "nav-links") or contains(translate(@class, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz"), "pagenavi")]//a';
        $queries[] = '//a[contains(normalize-space(.), "Next") or contains(normalize-space(.), "Older") or contains(normalize-space(.), "Sonraki") or contains(normalize-space(.), "»") or contains(normalize-space(.), "›") or contains(normalize-space(.), "→")]';

        $nextUrl = $this->findPaginationUrl($xpath, $queries, $baseUrl, true);
        if ($nextUrl === '' && $selector !== '') {
            $nextUrl = $this->findPaginationUrl($xpath, [$this->cssToXPath($selector)], $baseUrl, false);
        }

        return ['items' => $items, 'nextUrl' => $nextUrl];
    }

    /**
     * Discover topic URLs from a category listing page.
     */
    public function discoverTopicUrls(string $html, array $selectors, string $baseUrl = ''): array
    {
        $items = [];
        $urls = [];
        libxml_use_internal_errors(true);
        $doc = new DOMDocument('1.0', 'UTF-8');
        $html = $this->prepareHtmlForDom($html);
        $doc->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($doc);
        libxml_clear_errors();

        $selector = $selectors['topic_list'] ?? $selectors['topic_link'] ?? '';
        if ($selector !== '') {
            $xp = $this->cssToXPath($selector);
            $nodes = $xpath->query($xp);
            if ($nodes) {
                foreach ($nodes as $node) {
                    $href = '';
                    $title = '';
                    $image = '';
                    
                    if (!empty($selectors['topic_list']) && !empty($selectors['topic_link']) && strtolower($node->nodeName) !== 'a') {
                        $linkXpath = $this->cssToXPath($selectors['topic_link']);
                        $linkXpath = preg_replace('#^//#', './/', $linkXpath);
                        $links = $xpath->query($linkXpath, $node);
                        if ($links && $links->length > 0) {
                            $a = $links->item(0);
                            $href = $a->getAttribute('href');
                            $title = trim($a->textContent);
                        }
                        $image = $this->extractThumbnailNearNode($node, $xpath);
                    } elseif (strtolower($node->nodeName) === 'a') {
                        $href = $node->getAttribute('href');
                        $title = trim($node->textContent);
                        
                        $image = $this->extractThumbnailNearNode($node, $xpath);
                    } else {
                        $links = $node->getElementsByTagName('a');
                        if ($links->length > 0) {
                            $a = $links->item(0);
                            $href = $a->getAttribute('href');
                            $title = trim($a->textContent);
                            if ($title === '') {
                                foreach ($links as $l) {
                                    if (trim($l->textContent) !== '') {
                                        $title = trim($l->textContent);
                                        break;
                                    }
                                }
                            }
                        }
                        
                        $image = $this->extractThumbnailNearNode($node, $xpath);
                    }
                    
                    if ($this->isUsableHref($href)) {
                        $resolved = $this->resolveUrl($href, $baseUrl);
                        if (!in_array($resolved, $urls)) {
                            $urls[] = $resolved;
                            $resolvedImg = $image ? $this->resolveUrl($image, $baseUrl) : '';
                            $items[] = [
                                'url' => $resolved,
                                'title' => $title,
                                'image' => $resolvedImg
                            ];
                        }
                    }
                }
            }
        }

        return $items;
    }

    /**
     * Discover the next pagination URL from a category listing page.
     */
    public function discoverPaginationUrl(string $html, array $selectors, string $baseUrl = ''): string
    {
        $selector = trim((string)($selectors['pagination'] ?? ''));

        libxml_use_internal_errors(true);
        $doc = new DOMDocument('1.0', 'UTF-8');
        $html = $this->prepareHtmlForDom($html);
        $doc->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($doc);
        libxml_clear_errors();

        $queries = [];
        if ($selector !== '') {
            $queries[] = $this->cssToXPath($selector);
        }
        $queries[] = '//a[contains(concat(" ", normalize-space(translate(@rel, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz")), " "), " next ")]';
        $queries[] = '//a[contains(translate(@title, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz"), "next") or contains(translate(@aria-label, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz"), "next") or contains(translate(@title, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz"), "sonraki") or contains(translate(@aria-label, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz"), "sonraki")]';
        $queries[] = '//a[contains(concat(" ", normalize-space(@class), " "), " next ")]';
        $queries[] = '//*[contains(concat(" ", normalize-space(@class), " "), " next ")]//a';
        $queries[] = '//nav//a';
        $queries[] = '//*[contains(translate(@class, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz"), "pagination") or contains(translate(@class, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz"), "pager") or contains(translate(@class, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz"), "page-numbers") or contains(translate(@class, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz"), "nav-links") or contains(translate(@class, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz"), "pagenavi")]//a';
        $queries[] = '//a[contains(normalize-space(.), "Next") or contains(normalize-space(.), "Older") or contains(normalize-space(.), "Sonraki") or contains(normalize-space(.), "»") or contains(normalize-space(.), "›") or contains(normalize-space(.), "→")]';

        $nextUrl = $this->findPaginationUrl($xpath, $queries, $baseUrl, true);
        if ($nextUrl !== '') {
            return $nextUrl;
        }

        if ($selector !== '') {
            return $this->findPaginationUrl($xpath, [$this->cssToXPath($selector)], $baseUrl, false);
        }

        return '';
    }

    /**
     * Download an image and save it locally.
     */
    public function downloadImage(string $imageUrl, string $siteSlug, string $topicSlug, ?int $sequence = null): ?string
    {
        $imageData = $this->fetchBinary($imageUrl);
        if ($imageData === null || !$this->isValidImagePayload($imageData, '')) {
            return null;
        }
        if (md5($imageData) === '006a3226b7a233d4a830078f7237868b') {
            return null;
        }
        // The URL may end in .jpg while the server actually returns PNG or WebP.
        $info = getimagesizefromstring($imageData);
        $extension = match ($info[2]) {
            IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png',
            IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp',
            default => '',
        };
        if ($extension === '') { return null; }

        $appBasePath = dirname(__DIR__, 5);
        $datePath = date('Y/m');
        $saveDir = $appBasePath . '/' . rtrim($this->imageSavePath, '/') . '/' . $datePath;
        $uploadsRoot = realpath($appBasePath . '/uploads');
        if ($uploadsRoot === false) { return null; }
        // Check every existing ancestor before mkdir or writing through a symlink.
        $ancestor = $saveDir;
        while (!file_exists($ancestor) && !is_link($ancestor)) { $ancestor = dirname($ancestor); }
        $normalize = static fn (string $path): string => rtrim(str_replace('\\', '/', $path), '/');
        $root = $normalize($uploadsRoot);
        $realAncestor = realpath($ancestor);
        if ($realAncestor === false || ($normalize($realAncestor) !== $root && !str_starts_with($normalize($realAncestor), $root . '/'))) {
            return null;
        }
        if (!is_dir($saveDir) && !@mkdir($saveDir, 0755, true) && !is_dir($saveDir)) {
            return null;
        }
        $realSaveDir = realpath($saveDir);
        if ($realSaveDir === false || !str_starts_with($normalize($realSaveDir), $root . '/')) { return null; }
        $filename = match ($this->imageFilenameMode) {
            'hash' => hash('sha256', $imageData) . '.' . $extension,
            'original' => \uploadTitleFilename(
                pathinfo(rawurldecode(basename((string) parse_url($imageUrl, PHP_URL_PATH))), PATHINFO_FILENAME),
                $extension,
                null,
                $topicSlug
            ),
            default => \uploadTitleFilename($topicSlug, $extension, $sequence),
        };
        if (strpbrk($filename, '/\\') !== false || str_contains($filename, '..')) { return null; }

        $fullPath = '';
        $created = [];
        try {
            $reserved = \mediaReserveUploadFile($saveDir, $filename);
            $fullPath = $reserved['path'];
            $stream = $reserved['stream'];
            $created[] = $fullPath;
            try {
                $offset = 0;
                $length = strlen($imageData);
                while ($offset < $length) {
                    $written = fwrite($stream, substr($imageData, $offset));
                    if ($written === false || $written === 0) { throw new \RuntimeException('Bot görseli tam kaydedilemedi.'); }
                    $offset += $written;
                }
            } finally {
                fclose($stream);
            }
            $result = \mediaProcessImage($fullPath, $this->imageSettings);
            $created = $result['created_files'];
            return rtrim($this->imageSavePath, '/') . '/' . $datePath . '/' . $result['name'];
        } catch (\Throwable $e) {
            \mediaDeleteProcessedFiles($created);
            error_log('[scraper-image] ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Translate text via DeepL API.
     */
    public function translateText(string $text, string $sourceLang = 'EN', string $targetLang = 'TR', array $options = []): ?string
    {
        $apiKey = trim((string)$this->deeplApiKey);
        if ($apiKey === '' || trim($text) === '') {
            return null;
        }

        if (!function_exists('curl_init')) {
            $this->translationErrors[] = 'DeepL çeviri hatası: Sunucuda cURL eklentisi aktif değil.';
            return null;
        }

        $maxRetries = 3;
        $lastError = null;

        for ($attempt = 0; $attempt < $maxRetries; $attempt++) {
            $deeplOptions = array_intersect_key($options, array_flip([
                'tag_handling',
                'preserve_formatting',
                'split_sentences',
                'outline_detection',
                'formality',
            ]));
            $isFree = str_ends_with($apiKey, ':fx');
            $apiUrl = $isFree
                ? 'https://api-free.deepl.com/v2/translate'
                : 'https://api.deepl.com/v2/translate';

            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL            => $apiUrl,
                CURLOPT_POST           => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 30,
                CURLOPT_HTTPHEADER     => [
                    'Authorization: DeepL-Auth-Key ' . $apiKey,
                    'Content-Type: application/json',
                ],
                CURLOPT_POSTFIELDS     => json_encode(array_merge([
                    'text'        => [$text],
                    'source_lang' => strtoupper($sourceLang),
                    'target_lang' => strtoupper($targetLang),
                ], $deeplOptions)),
                CURLOPT_SSL_VERIFYPEER => $this->isSslVerifyEnabled(),
                CURLOPT_SSL_VERIFYHOST => $this->isSslVerifyEnabled() ? 2 : 0,
            ]);

            $response = curl_exec($ch);
            $curlError = curl_error($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            unset($ch);

            if ($httpCode === 200 && $response) {
                $data = json_decode($response, true);
                return $data['translations'][0]['text'] ?? null;
            }

            $lastError = $curlError !== '' ? $curlError : ('HTTP ' . (int)$httpCode);

            // Retry on 429 (rate limit) or 5xx errors, but not on 4xx client errors
            if ($httpCode >= 400 && $httpCode < 500 && $httpCode !== 429) {
                break;
            }

            if ($attempt < $maxRetries - 1) {
                $backoffSeconds = 2 ** $attempt;
                usleep($backoffSeconds * 1000000);
            }
        }

        $this->translationErrors[] = 'DeepL çeviri hatası: ' . $lastError;
        return null;
    }

    public function getTranslationErrors(): array
    {
        return $this->translationErrors;
    }

    /**
     * Full scrape pipeline for a single URL.
     */
    public function scrapeUrl(string $url, array $siteConfig, array $botSettings = []): array
    {
        $selectors = $siteConfig['selectors'] ?? [];
        $settings = $siteConfig['settings'] ?? [];
        $baseUrl = $siteConfig['base_url'] ?? '';
        $siteSlug = $siteConfig['slug'] ?? 'unknown';
        $maxImages = (int)($settings['max_images'] ?? $botSettings['bot_default_max_images'] ?? 5);
        $doTranslate = $this->boolValue($settings['translate'] ?? false, false)
            || $this->settingEnabled($botSettings, 'bot_translate_enabled', '0');
        $srcLang = $settings['source_lang'] ?? $botSettings['bot_source_lang'] ?? 'EN';
        $tgtLang = $settings['target_lang'] ?? $botSettings['bot_target_lang'] ?? 'TR';
        $contentAlign = (string)($settings['content_align'] ?? $botSettings['bot_content_align'] ?? 'center');
        $downloadImages = $this->settingEnabled($botSettings, 'bot_download_images', '1');
        $useHotlinkImages = $this->settingEnabled($botSettings, 'bot_use_hotlink_images', '0');
        $extractDownloadLinks = $this->settingEnabled($botSettings, 'bot_extract_download_links', '1');
        $appendSourceLink = $this->settingEnabled($botSettings, 'bot_append_source_link', '0');
        $minTitleLength = max(0, (int)($botSettings['bot_min_title_length'] ?? 0));
        $minContentLength = max(0, (int)($botSettings['bot_min_content_length'] ?? 0));
        $requireCoverImage = $this->settingEnabled($botSettings, 'bot_require_cover_image', '0');
        $translateTitle = $this->settingEnabled($botSettings, 'bot_translate_title', '1');
        $translateContent = $this->settingEnabled($botSettings, 'bot_translate_content', '1');
        $translateDownloadNames = $this->settingEnabled($botSettings, 'bot_translate_download_names', '0');
        $replacementRules = is_array($settings['replacements'] ?? null) ? $settings['replacements'] : [];
        $this->translationErrors = [];

        $result = [
            'success'        => false,
            'title'          => '',
            'translated_title' => '',
            'author_topic'   => '',
            'topic_version'  => '',
            'content'        => '',
            'translated_content' => '',
            'images'         => [],
            'downloaded_images' => [],
            'download_links' => '',
            'images_count'   => 0,
            'detection_meta'  => ['author_topic' => false, 'topic_version' => false],
            'translation_errors' => [],
            'error'          => '',
        ];

        if (!$this->isAllowedSourceUrl($url, $baseUrl)) {
            $urlHost = strtolower((string)(parse_url($url, PHP_URL_HOST) ?: ''));
            $baseHost = strtolower((string)(parse_url($baseUrl, PHP_URL_HOST) ?: ''));
            $result['error'] = 'URL (' . $urlHost . ') bu kaynak site domaini (' . $baseHost . ') ile eşleşmiyor.';
            return $result;
        }

        // Delay between requests
        if ($this->delay > 0) {
            usleep($this->delay * 1000);
        }

        // Fetch page
        $customHeaders = $settings['custom_headers'] ?? '';
        $html = $this->fetchPage($url, $customHeaders ? [$customHeaders] : []);
        if (!$html) {
            $result['error'] = 'Sayfa indirilemedi. URL geçersiz, site erişilemez durumda veya güvenlik duvarı tarafından engelleniyor olabilir: ' . $url;
            return $result;
        }

        // Parse content
        $parsed = $this->parseTopicPage($html, $selectors, $url);
        $isModsGaming = $this->isModsGamingUrl($baseUrl);
        $sourcePath = (string) parse_url($url, PHP_URL_PATH);
        $isModsGamingTruck = $isModsGaming && preg_match('~^/load/(?:ets2|ats)/~i', $sourcePath) === 1;
        $isModsGamingFs25 = $isModsGaming && preg_match('~^/load/farming_simulator_25/~i', $sourcePath) === 1;
        $normalizeTitle = $isModsGamingTruck || $this->isModsClubSource($url, $baseUrl);
        $authorDetection = $this->detectAuthorFromContent($parsed['content'] ?? '', $settings, $botSettings);
        $versionDetection = $this->detectVersionFromContent($parsed['content'] ?? '', $settings, $botSettings);

        $rawContent = $parsed['content'] ?? '';
        // Always strip author/credits lines from content so Mod Yapımcısı never stays in Description field
        $rawContent = $this->stripDetectedAuthorLinesFromContent($rawContent, $settings, $botSettings);
        if ($authorDetection !== '') {
            $rawContent = $this->removeExactAuthorStringFromContent($rawContent, $authorDetection);
        }

        $result['title'] = $this->applySiteTextReplacements($parsed['title'], $replacementRules, 'title');
        $result['source_published_at'] = $parsed['source_published_at'];
        if ($isModsGamingFs25) {
            $result['title'] = $this->stripModTitleVersionSuffixes($result['title']);
        } elseif ($normalizeTitle) {
            $result['title'] = $this->normalizeModTitleVersion($result['title'], $versionDetection, $isModsGamingTruck);
        }
        $content = $this->applySiteTextReplacements($rawContent, $replacementRules, 'content');
        $result['content'] = $this->applyContentAlignment($content, $contentAlign);
        $result['images'] = array_slice($parsed['images'], 0, $maxImages);

        if ($minTitleLength > 0 && mb_strlen(trim($result['title'])) < $minTitleLength) {
            $result['error'] = "Başlık en az {$minTitleLength} karakter olmalı.";
            return $result;
        }
        if ($minContentLength > 0 && mb_strlen(trim(strip_tags($result['content']))) < $minContentLength) {
            $result['error'] = "İçerik en az {$minContentLength} karakter olmalı.";
            return $result;
        }
        
        if (trim($result['title']) === '' && trim(strip_tags($result['content'])) === '' && empty($result['images']) && empty($parsed['download_links'])) {
            $result['error'] = 'İçerik bulunamadı (Seçiciler eşleşmedi veya sayfa yapısı uyumsuz).';
            return $result;
        }
        if ($appendSourceLink) {
            $result['content'] .= '<p><a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" rel="nofollow noopener" target="_blank">Kaynak</a></p>';
        }

        // Download links
        $dlLines = [];
        if ($extractDownloadLinks) {
            $seenDownloadUrls = [];
            foreach ($parsed['download_links'] as $dl) {
                $downloadUrl = $dl['url'];
                $name = $dl['name'];
                if ($isModsGaming && $this->isModsGamingDownloadUrl($downloadUrl)) {
                    $target = $this->fetchUrl($downloadUrl, resolveDownloadRedirect: true);
                    if ($target !== null) {
                        $downloadUrl = $target;
                        $name = 'Download from ' . (parse_url($target, PHP_URL_HOST) ?: $target);
                    }
                }
                if (isset($seenDownloadUrls[$downloadUrl])) {
                    continue;
                }
                $seenDownloadUrls[$downloadUrl] = true;
                $name = $this->applySiteTextReplacements($name, $replacementRules, 'download_links');
                $dlLines[] = $name . '|' . $downloadUrl;
            }
        }
        $result['download_links'] = implode("\n", $dlLines);
        $result['author_topic'] = $authorDetection;
        $result['topic_version'] = $versionDetection;
        $result['detection_meta'] = [
            'author_topic' => $authorDetection !== '',
            'topic_version' => $versionDetection !== '',
        ];
        $result = $this->applySiteCustomization($result, $settings, $botSettings);

        // Download images
        $topicSlug = slugify($result['title']) ?: 'topic-' . time();
        if ($downloadImages) {
            foreach ($result['images'] as $index => $imgUrl) {
                $localPath = $this->downloadImage($imgUrl, $siteSlug, $topicSlug, $index + 1);
                if ($localPath) {
                    $result['downloaded_images'][] = $localPath;
                }
            }
        } elseif ($useHotlinkImages) {
            $result['downloaded_images'] = $result['images'];
        }
        if ($requireCoverImage && empty($result['downloaded_images'])) {
            $result['error'] = 'Kapak görseli bulunamadı veya kaydedilemedi.';
            return $result;
        }
        $result['images_count'] = count($result['downloaded_images']);

        // Translate
        if ($doTranslate && trim((string)$this->deeplApiKey) === '') {
            $this->translationErrors[] = 'DeepL çeviri hatası: API anahtarı tanımlı değil.';
        }

        if ($doTranslate && trim((string)$this->deeplApiKey) !== '') {
            if ($translateTitle && $result['title']) {
                $result['translated_title'] = $this->translateText($result['title'], $srcLang, $tgtLang) ?? '';
                if ($result['translated_title'] !== '') {
                    if ($isModsGamingFs25) {
                        $result['translated_title'] = $this->stripModTitleVersionSuffixes($result['translated_title']);
                    } elseif ($normalizeTitle) {
                        $result['translated_title'] = $this->normalizeModTitleVersion($result['translated_title'], $versionDetection, $isModsGamingTruck);
                    }
                    $result['translated_title'] = preg_replace('/(?<=\d),(?=\d)/u', '.', $result['translated_title']) ?? $result['translated_title'];
                }
            }
            if ($translateContent && $result['content']) {
                $translatedContent = $this->translateContentPreservingSpacing($result['content'], $srcLang, $tgtLang);
                if ($authorDetection !== '') {
                    $translatedContent = $this->removeExactAuthorStringFromContent($translatedContent ?? '', $authorDetection);
                }
                $result['translated_content'] = $this->applyContentAlignment($translatedContent ?? '', $contentAlign);
            }
            if ($translateDownloadNames && $result['download_links']) {
                $result['download_links'] = $this->translateDownloadLinkNames($result['download_links'], $srcLang, $tgtLang);
            }
        }

        if ($result['title'] !== '') {
            $result['title'] = preg_replace('/(?<=\d),(?=\d)/u', '.', (string)$result['title']) ?? $result['title'];
        }
        if (!empty($result['translated_title'])) {
            $result['translated_title'] = preg_replace('/(?<=\d),(?=\d)/u', '.', (string)$result['translated_title']) ?? $result['translated_title'];
        }

        $result['translation_errors'] = $this->getTranslationErrors();
        $result['success'] = true;
        return $result;
    }

    // Utility methods

    /**
     * Simple CSS selector to XPath converter.
     */
    private function cssToXPath(string $css): string
    {
        $css = trim($css);
        if (str_starts_with($css, '//') || str_starts_with($css, '(//')) {
            return $css; // Already XPath
        }

        // Handle comma-separated selectors
        if (str_contains($css, ',')) {
            $parts = array_map('trim', explode(',', $css));
            $xpaths = [];
            foreach ($parts as $part) {
                if (!empty($part)) {
                    $xpaths[] = $this->cssToXPath($part);
                }
            }
            return implode(' | ', $xpaths);
        }

        preg_match_all('/(?:\[[^\]]*\]|[^\s>\[])+|>/', $css, $matches);
        $xpath = '';
        $axis = '//';

        foreach ($matches[0] as $part) {
            if ($part === '>') {
                $axis = '/';
                continue;
            }

            $xp = '';
            // Handle tag#id.class patterns
            if (preg_match('/^([a-zA-Z0-9_-]*)(?:#([a-zA-Z0-9_-]+))?(?:\.([a-zA-Z0-9_.-]+))?(?:\[([^\]]+)\])?$/', $part, $m)) {
                $tag = $m[1] ?: '*';
                $id = $m[2] ?? '';
                $classes = $m[3] ?? '';
                $attr = $m[4] ?? '';

                $xp = $tag;
                $conditions = [];

                if ($id) $conditions[] = "@id=" . $this->xpathLiteral($id);
                if ($classes) {
                    foreach (explode('.', $classes) as $cls) {
                        if ($cls) $conditions[] = "contains(concat(' ',normalize-space(@class),' ')," . $this->xpathLiteral(' ' . $cls . ' ') . ")";
                    }
                }
                if ($attr) {
                    $conditions[] = $this->cssAttributeToXPathCondition($attr);
                }

                if (!empty($conditions)) {
                    $xp .= '[' . implode(' and ', $conditions) . ']';
                }
            } else {
                $xp = $part;
            }
            $xpath .= $axis . $xp;
            $axis = '//';
        }

        return $xpath;
    }

    private function cssAttributeToXPathCondition(string $attr): string
    {
        $attr = trim($attr);
        if (!preg_match('/^([a-zA-Z_][a-zA-Z0-9_:-]*)\s*([*^$~|]?=)?\s*(?:"([^"]*)"|\'([^\']*)\'|([^\]]*))?$/', $attr, $matches, PREG_UNMATCHED_AS_NULL)) {
            return '@' . preg_replace('/[^a-zA-Z0-9_:-]/', '', $attr);
        }

        $name = $matches[1];
        $operator = $matches[2] ?? '';
        $value = $matches[3] ?? $matches[4] ?? $matches[5] ?? '';
        $value = trim((string)$value);
        $literal = $this->xpathLiteral($value);

        return match ($operator) {
            '=' => "@{$name}={$literal}",
            '*=' => "contains(@{$name}, {$literal})",
            '^=' => "starts-with(@{$name}, {$literal})",
            '$=' => "substring(@{$name}, string-length(@{$name}) - string-length({$literal}) + 1) = {$literal}",
            '~=' => "contains(concat(' ', normalize-space(@{$name}), ' '), " . $this->xpathLiteral(' ' . $value . ' ') . ")",
            '|=' => "(@{$name}={$literal} or starts-with(@{$name}, " . $this->xpathLiteral($value . '-') . "))",
            default => "@{$name}",
        };
    }

    private function xpathLiteral(string $value): string
    {
        if (!str_contains($value, "'")) {
            return "'" . $value . "'";
        }
        if (!str_contains($value, '"')) {
            return '"' . $value . '"';
        }

        $parts = explode("'", $value);
        return "concat('" . implode("', \"'\", '", $parts) . "')";
    }

    private function findPaginationUrl(DOMXPath $xpath, array $queries, string $baseUrl, bool $requireNextSignal): string
    {
        foreach ($queries as $query) {
            $nodes = $xpath->query($query);
            if (!$nodes || $nodes->length === 0) {
                continue;
            }

            foreach ($nodes as $node) {
                if (!$node instanceof DOMElement) {
                    continue;
                }

                $link = $this->findLinkElement($node);
                if (!$link) {
                    continue;
                }

                $href = trim($link->getAttribute('href'));
                if (!$this->isUsableHref($href)) {
                    continue;
                }

                if ($requireNextSignal && !$this->isNextPaginationLink($link, $href)) {
                    continue;
                }

                return $this->resolveUrl($href, $baseUrl);
            }
        }

        return '';
    }

    private function findLinkElement(DOMElement $node): ?DOMElement
    {
        if (strtolower($node->nodeName) === 'a') {
            return $node;
        }

        $links = $node->getElementsByTagName('a');
        if ($links->length === 0) {
            return null;
        }

        $link = $links->item(0);
        return $link instanceof DOMElement ? $link : null;
    }

    private function isUsableHref(string $href): bool
    {
        $href = trim($href);
        $scheme = parse_url($href, PHP_URL_SCHEME);

        return $href !== ''
            && !str_starts_with($href, '#')
            && ($scheme === null || in_array(strtolower((string) $scheme), ['http', 'https'], true));
    }

    private function isNextPaginationLink(DOMElement $link, string $href): bool
    {
        $rel = strtolower($link->getAttribute('rel'));
        if (preg_match('/(^|\s)next(\s|$)/', $rel)) {
            return true;
        }

        if (!$this->isPaginationContext($link, $href)) {
            return false;
        }

        $class = strtolower($link->getAttribute('class'));
        $title = strtolower($link->getAttribute('title'));
        $aria = strtolower($link->getAttribute('aria-label'));
        $text = strtolower((string)preg_replace('/\s+/', ' ', trim($link->textContent)));

        return str_contains($class, 'next')
            || str_contains($title, 'next')
            || str_contains($aria, 'next')
            || str_contains($title, 'sonraki')
            || str_contains($aria, 'sonraki')
            || preg_match('/(^|[^a-z])(next|older|sonraki)([^a-z]|$)/', $text) === 1
            || str_contains($text, "\xC2\xBB")
            || str_contains($text, "\xE2\x80\xBA")
            || str_contains($text, "\xE2\x86\x92");
    }

    private function isPaginationContext(DOMElement $link, string $href): bool
    {
        $tokens = ['pagination', 'pager', 'page-numbers', 'page-link', 'page-item', 'nav-links', 'pagenavi'];
        $linkClass = strtolower($link->getAttribute('class'));
        foreach ($tokens as $token) {
            if (str_contains($linkClass, $token)) {
                return true;
            }
        }

        $title = strtolower($link->getAttribute('title'));
        $aria = strtolower($link->getAttribute('aria-label'));
        if (str_contains($title, 'page') || str_contains($aria, 'page')) {
            return true;
        }

        if (preg_match('#(^|/)(page|paged)/\d+/?#i', $href) || preg_match('#[?&](page|paged|pagenum)=\d+#i', $href)) {
            return true;
        }

        $node = $link;
        $depth = 0;
        while ($node instanceof DOMElement && $depth < 8) {
            $tag = strtolower($node->nodeName);
            $class = strtolower($node->getAttribute('class'));
            $nodeAria = strtolower($node->getAttribute('aria-label'));

            if (str_contains($nodeAria, 'page') || str_contains($nodeAria, 'pagination')) {
                return true;
            }

            foreach ($tokens as $token) {
                if (str_contains($class, $token)) {
                    return true;
                }
            }

            $node = $node->parentNode;
            $depth++;
        }

        return false;
    }

    private function resolveUrl(string $url, string $baseUrl): string
    {
        $url = trim($url);
        if (parse_url($url, PHP_URL_SCHEME)) {
            return $url;
        }
        $base = parse_url($baseUrl);
        $scheme = $base['scheme'] ?? 'https';
        if (str_starts_with($url, '//')) {
            return $scheme . ':' . $url;
        }
        if (empty($base['host'])) {
            return $url;
        }

        $origin = $scheme . '://' . $base['host'] . (isset($base['port']) ? ':' . $base['port'] : '');
        $basePath = $base['path'] ?? '/';
        if (str_starts_with($url, '?')) {
            return $origin . $basePath . $url;
        }
        if (str_starts_with($url, '#')) {
            return $origin . $basePath . (isset($base['query']) ? '?' . $base['query'] : '') . $url;
        }

        $relative = preg_split('/(?=[?#])/', $url, 2);
        $path = $relative[0];
        if (!str_starts_with($path, '/')) {
            $path = substr($basePath, 0, strrpos($basePath, '/') + 1) . $path;
        }
        $segments = [];
        foreach (explode('/', $path) as $segment) {
            if ($segment === '..') {
                if (count($segments) > 1) {
                    array_pop($segments);
                }
            } elseif ($segment !== '.') {
                $segments[] = $segment;
            }
        }
        $resolvedPath = implode('/', $segments);
        if (str_ends_with($path, '/.') || str_ends_with($path, '/..')) {
            $resolvedPath .= '/';
        }
        return $origin . ($resolvedPath ?: '/') . ($relative[1] ?? '');
    }

    private function extractImageSource(DOMElement $img): string
    {
        if (strtolower($img->nodeName) === 'source') {
            $sourceSrcset = $img->getAttribute('srcset')
                ?: $img->getAttribute('data-srcset')
                ?: $img->getAttribute('data-lazy-srcset');
            if ($sourceSrcset !== '') {
                $candidate = $this->firstSrcsetCandidate($sourceSrcset);
                if ($candidate !== '') {
                    return $candidate;
                }
            }
        }

        $direct = $img->getAttribute('data-src')
            ?: $img->getAttribute('data-lazy-src')
            ?: $img->getAttribute('data-url')
            ?: $img->getAttribute('data-original')
            ?: $img->getAttribute('data-flickity-lazyload')
            ?: $img->getAttribute('data-lazy')
            ?: $img->getAttribute('data-image')
            ?: $img->getAttribute('data-bg')
            ?: $img->getAttribute('data-background')
            ?: $img->getAttribute('data-bg-src')
            ?: $img->getAttribute('src');

        if ($direct !== '') {
            return $direct;
        }

        $srcset = $img->getAttribute('data-srcset')
            ?: $img->getAttribute('data-lazy-srcset')
            ?: $img->getAttribute('srcset');

        if ($srcset !== '') {
            return $this->firstSrcsetCandidate($srcset);
        }

        $styleImage = $this->extractBackgroundImage($img);
        if ($styleImage !== '') {
            return $styleImage;
        }

        return '';
    }

    private function firstSrcsetCandidate(string $srcset): string
    {
        $bestUrl = '';
        $bestWidth = -1;
        foreach (explode(',', $srcset) as $candidate) {
            $candidate = trim($candidate);
            if ($candidate === '') {
                continue;
            }
            $parts = preg_split('/\s+/', $candidate);
            $url = trim((string)($parts[0] ?? ''));
            if ($url === '') {
                continue;
            }
            $width = 0;
            foreach (array_slice($parts, 1) as $part) {
                if (preg_match('/^(\d+)w$/', (string)$part, $m)) {
                    $width = (int)$m[1];
                    break;
                }
            }
            if ($bestUrl === '' || $width > $bestWidth) {
                $bestUrl = $url;
                $bestWidth = $width;
            }
        }

        return $bestUrl;
    }

    private function extractBackgroundImage(DOMElement $element): string
    {
        $style = $element->getAttribute('style');
        if ($style !== '' && preg_match('/background(?:-image)?\s*:\s*[^;]*url\((["\']?)(.*?)\1\)/i', $style, $matches)) {
            return trim((string)$matches[2]);
        }

        return '';
    }

    private function extractThumbnailNearNode(DOMNode $node, DOMXPath $xpath): string
    {
        $depth = 0;
        while ($node instanceof DOMElement && $depth < 5) {
            $image = $this->extractThumbnailFromNode($node, $xpath);
            if ($image !== '') {
                return $image;
            }
            $node = $node->parentNode;
            $depth++;
        }

        return '';
    }

    private function findFirstHref(DOMElement $node): string
    {
        $links = $node->getElementsByTagName('a');
        if ($links->length === 0) {
            return '';
        }

        return $links->item(0)->getAttribute('href');
    }

    private function getInnerHtml(DOMDocument $doc, DOMNode $node): string
    {
        $html = '';
        foreach ($node->childNodes as $child) {
            $html .= $doc->saveHTML($child);
        }
        return $html;
    }

    private function cleanHtml(string $html): string
    {
        return $this->cleanHtmlWithSettings($html);
    }

    private function cleanHtmlWithSettings(string $html): string
    {
        if (!$this->cleanHtmlEnabled) {
            if ($this->stripScripts) {
                $html = preg_replace('/<script[^>]*>.*?<\/script>/si', '', $html) ?? $html;
            }
            if ($this->stripIframes) {
                $html = preg_replace('/<iframe[^>]*>.*?<\/iframe>/si', '', $html) ?? $html;
            }
            return trim($html);
        }

        $html = $this->sanitizeHtmlAttributes($html);
        if ($this->stripScripts) {
            $html = preg_replace('/<script[^>]*>.*?<\/script>/si', '', $html);
        }
        $html = preg_replace('/<style[^>]*>.*?<\/style>/si', '', $html);
        if ($this->stripIframes) {
            $html = preg_replace('/<iframe[^>]*>.*?<\/iframe>/si', '', $html);
        }
        $html = preg_replace('/\s+/', ' ', $html);
        return trim(strip_tags($html, '<p><br><strong><em><b><i><a><ul><ol><li><h2><h3><h4><h5><h6><blockquote><pre><code><div><span><table><thead><tbody><tfoot><tr><td><th>'));
    }

    /**
     * Public wrapper for external HTML cleanup callers.
     */
    public function cleanHtmlWithSettingsOverride(string $html): string
    {
        return $this->cleanHtmlWithSettings($html);
    }

    private function sanitizeHtmlAttributes(string $html): string
    {
        $html = preg_replace('/\s+on[a-z0-9_-]+\s*=\s*(".*?"|\'.*?\'|[^\s>]+)/is', '', $html) ?? $html;
        $html = preg_replace('/\s+style\s*=\s*(".*?"|\'.*?\'|[^\s>]+)/is', '', $html) ?? $html;
        $html = preg_replace('/\s+href\s*=\s*(["\'])\s*javascript:[^"\']*\1/is', '', $html) ?? $html;
        $html = preg_replace('/\s+src\s*=\s*(["\'])\s*javascript:[^"\']*\1/is', '', $html) ?? $html;
        return $html;
    }

    /**
     * Extract thumbnail image from a node, prioritizing .post-thumbnail class
     *
     * @param DOMNode $node The DOM node to search in
     * @param DOMXPath $xpath XPath object for querying
     * @return string Image URL or empty string
     */
    private function extractThumbnailFromNode($node, DOMXPath $xpath): string
    {
        if (!$node instanceof DOMElement) {
            return '';
        }

        if (in_array(strtolower($node->nodeName), ['img', 'source'], true)) {
            $imgSrc = $this->extractImageSource($node);
            if ($imgSrc !== '') {
                return $imgSrc;
            }
        }

        $nodeBackground = $this->extractBackgroundImage($node);
        if ($nodeBackground !== '') {
            return $nodeBackground;
        }

        // 1. Önce .post-thumbnail class'ını ara (mods.club için)
        $thumbnailQuery = './/*[contains(@class, "post-thumbnail")]//img | .//*[contains(@class, "post-thumbnail")]//source | .//*[contains(@class, "post-thumbnail")]';
        $thumbnailImgs = $xpath->query($thumbnailQuery, $node);
        if ($thumbnailImgs && $thumbnailImgs->length > 0) {
            foreach ($thumbnailImgs as $img) {
                if (!$img instanceof DOMElement) {
                    continue;
                }
                $imgSrc = $this->extractImageSource($img) ?: $this->extractBackgroundImage($img);
                if ($imgSrc) {
                    return $imgSrc;
                }
            }
        }

        // 2. Thumbnail, featured-image gibi yaygın class'ları ara
        $commonThumbnailClasses = ['thumbnail', 'featured-image', 'featured-img', 'post-image', 'entry-image', 'article-image', 'wp-post-image', 'lazyload'];
        foreach ($commonThumbnailClasses as $className) {
            $classQuery = './/*[contains(@class, "' . $className . '")]//img | .//*[contains(@class, "' . $className . '")]//source | .//*[contains(@class, "' . $className . '")]';
            $classImgs = $xpath->query($classQuery, $node);
            if ($classImgs && $classImgs->length > 0) {
                foreach ($classImgs as $img) {
                    if (!$img instanceof DOMElement) {
                        continue;
                    }
                    $imgClass = $img->getAttribute('class');
                    // Avatar class'ı olan resimleri atla
                    if (str_contains($imgClass, 'rounded-circle') ||
                        str_contains($imgClass, 'border-circle') ||
                        str_contains($imgClass, 'avatar')) {
                        continue;
                    }
                    $imgSrc = $this->extractImageSource($img) ?: $this->extractBackgroundImage($img);
                    if ($imgSrc) {
                        return $imgSrc;
                    }
                }
            }
        }

        // 3. Normal img/source tag'lerini ara
        foreach (['img', 'source'] as $tagName) {
            $imgs = $node->getElementsByTagName($tagName);
            if ($imgs->length === 0) {
                continue;
            }
            foreach ($imgs as $img) {
                $imgClass = $img->getAttribute('class');
                // Avatar class'ı olan resimleri atla
                if (str_contains($imgClass, 'rounded-circle') ||
                    str_contains($imgClass, 'border-circle') ||
                    str_contains($imgClass, 'avatar')) {
                    continue;
                }
                $imgSrc = $this->extractImageSource($img);
                if ($imgSrc) {
                    return $imgSrc;
                }
            }
        }

        $backgroundNodes = $xpath->query('.//*[@style]', $node);
        if ($backgroundNodes) {
            foreach ($backgroundNodes as $backgroundNode) {
                if (!$backgroundNode instanceof DOMElement) {
                    continue;
                }
                $imgSrc = $this->extractBackgroundImage($backgroundNode);
                if ($imgSrc !== '') {
                    return $imgSrc;
                }
            }
        }

        return '';
    }

    private function sanitizeCustomHeaders(string $headers): array
    {
        $blocked = ['cookie', 'authorization', 'host', 'content-length', 'user-agent'];
        $clean = [];
        foreach (explode("\n", $headers) as $line) {
            $line = trim(str_replace(["\r", "\0"], '', (string)$line));
            if ($line === '' || !str_contains($line, ':')) continue;
            [$name, $value] = array_map('trim', explode(':', $line, 2));
            $lower = strtolower($name);
            if (!preg_match('/^[A-Za-z0-9-]+$/', $name)) continue;
            if ($value === '' || in_array($lower, $blocked, true)) continue;
            $clean[] = $name . ': ' . $value;
        }
        return $clean;
    }

    private function isValidProxyUrl(string $proxyUrl): bool
    {
        return ScraperUrlGuard::isSafeProxyUrl($proxyUrl);
    }

    private function isAllowedSourceUrl(string $url, string $baseUrl): bool
    {
        $urlHost = strtolower((string)(parse_url($url, PHP_URL_HOST) ?: ''));
        $baseHost = strtolower((string)(parse_url($baseUrl, PHP_URL_HOST) ?: ''));
        
        // Eğer baseUrl boş ise, tüm URL'lere izin ver
        if ($baseHost === '') return true;
        
        // Eğer urlHost boş ise, izin verme
        if ($urlHost === '') return false;
        
        // Tam eşleşme
        if ($urlHost === $baseHost) return true;
        
        // Alt domain eşleşmesi (örn: www.mods.club -> mods.club)
        if (str_ends_with($urlHost, '.' . $baseHost)) return true;
        
        // Ters alt domain eşleşmesi (örn: mods.club -> www.mods.club)
        if (str_ends_with($baseHost, '.' . $urlHost)) return true;
        
        // www ön eki farkını tolere et
        $urlWithoutWww = preg_replace('/^www\./i', '', $urlHost);
        $baseWithoutWww = preg_replace('/^www\./i', '', $baseHost);
        if ($urlWithoutWww === $baseWithoutWww) return true;
        
        return false;
    }

    private function translateContentPreservingSpacing(string $html, string $sourceLang, string $targetLang): ?string
    {
        $preparedHtml = $this->prepareContentHtmlForTranslation($html);
        if ($preparedHtml === '') {
            return null;
        }

        $plainText = $this->htmlFragmentToText($preparedHtml);
        if (mb_strlen($plainText, 'UTF-8') <= 4500) {
            $translated = $this->translateText($preparedHtml, $sourceLang, $targetLang, [
                'tag_handling' => 'html',
                'preserve_formatting' => true,
            ]);

            return $translated !== null ? $this->cleanTranslatedContentHtml($translated) : null;
        }

        return $this->translateLongContentPreservingParagraphs($preparedHtml, $sourceLang, $targetLang);
    }

    private function prepareContentHtmlForTranslation(string $html): string
    {
        $html = trim($html);
        if ($html === '') {
            return '';
        }

        $html = $this->unwrapContentAlignmentWrapper($html);
        $hasBlockMarkup = preg_match('~</?(?:p|div|h[1-6]|ul|ol|li|blockquote|table|tr|td|figure|section|article)\b~i', $html) === 1;
        if ($hasBlockMarkup) {
            return $html;
        }

        return $this->plainTextToParagraphHtml($html);
    }

    private function unwrapContentAlignmentWrapper(string $html): string
    {
        $trimmed = trim($html);
        if (preg_match('~^<div\b([^>]*)>(.*)</div>\s*$~is', $trimmed, $matches) !== 1) {
            return $html;
        }

        $attributes = (string)($matches[1] ?? '');
        $isAlignmentWrapper = preg_match('/\b(?:scraper-content-centered|content-align|ql-align)-[a-z]+\b/i', $attributes) === 1
            || preg_match('/text-align\s*:\s*(?:left|center|right|justify)\b/i', $attributes) === 1;

        return $isAlignmentWrapper ? trim((string)$matches[2]) : $html;
    }

    private function plainTextToParagraphHtml(string $content): string
    {
        $text = preg_replace('~<br\s*/?>~i', "\n", $content) ?? $content;
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace("/\r\n|\r/u", "\n", $text) ?? $text;
        $text = preg_replace('/\x{00a0}/u', ' ', $text) ?? $text;
        $text = trim($text);
        if ($text === '') {
            return '';
        }

        $paragraphs = preg_split("/\n[ \t]*\n+/u", $text) ?: [$text];
        $html = [];
        foreach ($paragraphs as $paragraph) {
            $lines = preg_split("/\n/u", trim($paragraph)) ?: [];
            $lines = array_values(array_filter(array_map(
                static fn(string $line): string => trim($line),
                $lines
            ), static fn(string $line): bool => $line !== ''));
            if ($lines === []) {
                continue;
            }

            $escapedLines = array_map(
                static fn(string $line): string => htmlspecialchars($line, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                $lines
            );
            $html[] = '<p>' . implode('<br>', $escapedLines) . '</p>';
        }

        return implode('', $html);
    }

    private function htmlFragmentToText(string $html): string
    {
        $text = preg_replace('~<br\s*/?>~i', "\n", $html) ?? $html;
        $text = preg_replace('~</\s*(?:p|div|h[1-6]|li|blockquote|tr|table|ul|ol|figure|section|article)\s*>~i', "\n\n", $text) ?? $text;
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace("/\r\n|\r/u", "\n", $text) ?? $text;
        $text = preg_replace('/\x{00a0}/u', ' ', $text) ?? $text;
        $text = preg_replace("/[ \t]+\n/u", "\n", $text) ?? $text;
        $text = preg_replace("/\n[ \t]+/u", "\n", $text) ?? $text;
        $text = preg_replace("/\n{3,}/u", "\n\n", $text) ?? $text;

        return trim($text);
    }

    private function translateLongContentPreservingParagraphs(string $html, string $sourceLang, string $targetLang): ?string
    {
        $paragraphs = preg_split("/\n[ \t]*\n+/u", $this->htmlFragmentToText($html)) ?: [];
        $paragraphs = array_values(array_filter(array_map(
            static fn(string $paragraph): string => trim($paragraph),
            $paragraphs
        ), static fn(string $paragraph): bool => $paragraph !== ''));
        if ($paragraphs === []) {
            return null;
        }

        $translatedHtml = [];
        foreach ($paragraphs as $paragraph) {
            $translatedChunks = [];
            foreach ($this->splitTextForTranslation($paragraph, 4500) as $chunk) {
                $translatedChunk = $this->translateText($chunk, $sourceLang, $targetLang);
                if ($translatedChunk === null || $translatedChunk === '') {
                    return null;
                }
                $translatedChunks[] = trim($translatedChunk);
            }

            $translatedParagraph = trim(implode(' ', $translatedChunks));
            if ($translatedParagraph !== '') {
                $translatedHtml[] = '<p>' . nl2br(
                    htmlspecialchars($translatedParagraph, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                    false
                ) . '</p>';
            }
        }

        return $translatedHtml !== [] ? implode('', $translatedHtml) : null;
    }

    private function cleanTranslatedContentHtml(string $html): string
    {
        $html = trim($html);
        $html = preg_replace('/^<\?xml[^>]*>\s*/i', '', $html) ?? $html;

        return trim($html);
    }

    private function splitTextForTranslation(string $text, int $maxLength): array
    {
        $maxLength = max(1, $maxLength);
        $chunks = [];
        $length = mb_strlen($text, 'UTF-8');
        for ($offset = 0; $offset < $length; $offset += $maxLength) {
            $chunks[] = mb_substr($text, $offset, $maxLength, 'UTF-8');
        }
        return $chunks ?: [''];
    }

    private function isValidImagePayload(string $data, string $extension): bool
    {
        if ($data === '' || strlen($data) > $this->maxImageBytes) {
            return false;
        }

        $info = @getimagesizefromstring($data);
        if (!is_array($info) || empty($info['mime']) || $info[0] < 1 || $info[1] < 1 || (float)$info[0] * $info[1] > 24000000 || !str_starts_with((string)$info['mime'], 'image/')) {
            return false;
        }

        $mime = strtolower((string)$info['mime']);
        $mimeExtensions = [
            'image/jpeg' => ['jpg', 'jpeg'],
            'image/png' => ['png'],
            'image/gif' => ['gif'],
            'image/webp' => ['webp'],
        ];

        foreach ($mimeExtensions[$mime] ?? [] as $mimeExtension) {
            if (in_array($mimeExtension, $this->allowedImageExtensions, true)) {
                return true;
            }
        }

        return false;
    }

    private function isSslVerifyEnabled(): bool
    {
        return $this->sslVerify;
    }

    private function applySiteTextReplacements(string $value, array $rules, string $scope): string
    {
        if ($value === '' || empty($rules)) {
            return $value;
        }

        foreach ($rules as $rule) {
            if (!is_array($rule)) continue;
            $find = (string)($rule['find'] ?? '');
            if ($find === '') continue;
            $ruleScope = (string)($rule['scope'] ?? 'all');
            if ($ruleScope !== 'all' && $ruleScope !== $scope) continue;
            $value = str_replace($find, (string)($rule['replace'] ?? ''), $value);
        }

        return $value;
    }

    private function applySiteCustomization(array $result, array $settings, array $botSettings = []): array
    {
        $removeRules = [];
        foreach (($settings['remove_texts'] ?? []) as $rule) {
            if (!is_array($rule) || trim((string)($rule['text'] ?? '')) === '') continue;
            $removeRules[] = [
                'find' => (string)$rule['text'],
                'replace' => '',
                'scope' => (string)($rule['scope'] ?? 'all'),
            ];
        }

        $result['title'] = $this->applySiteTextReplacements((string)$result['title'], $removeRules, 'title');
        $result['content'] = $this->applySiteTextReplacements((string)$result['content'], $removeRules, 'content');
        $result['download_links'] = $this->applySiteTextReplacements((string)$result['download_links'], $removeRules, 'download_links');

        $result['content'] = $this->removeHtmlByCssSelectors((string)$result['content'], (string)($settings['remove_selectors'] ?? ''));
        $result['content'] = $this->trimContentBetweenMarkers((string)$result['content'], (string)($settings['trim_before_text'] ?? ''), (string)($settings['trim_after_text'] ?? ''));

        $template = trim((string)($settings['title_template'] ?? ''));
        if ($template !== '') {
            $result['title'] = trim(str_replace('{title}', (string)$result['title'], $template));
        }

        $prepend = trim((string)($settings['content_prepend'] ?? ''));
        $append = trim((string)($settings['content_append'] ?? ''));
        if ($prepend !== '') $result['content'] = '<p>' . htmlspecialchars($prepend, ENT_QUOTES, 'UTF-8') . '</p>' . $result['content'];
        if ($append !== '') $result['content'] .= '<p>' . htmlspecialchars($append, ENT_QUOTES, 'UTF-8') . '</p>';

        $result['images'] = $this->filterImages((array)($result['images'] ?? []), $settings);
        $result['download_links'] = $this->customizeDownloadLinks((string)($result['download_links'] ?? ''), $settings);
        $result['auto_tags'] = $this->detectAutoTags((string)$result['title'] . ' ' . strip_tags((string)$result['content']), (array)($settings['auto_tags'] ?? []));
        $result['site_defaults'] = [
            'category_id' => (int)($settings['site_default_category_id'] ?? 0),
            'status' => (string)($settings['site_default_status'] ?? ''),
            'author_id' => (int)($settings['site_default_author_id'] ?? 0),
        ];

        if (trim((string)($result['author_topic'] ?? '')) === '') {
            $result['author_topic'] = $this->detectAuthorFromContent((string)$result['content'], $settings, $botSettings);
            if ((string)$result['author_topic'] !== '') {
                $result['detection_meta']['author_topic'] = true;
            }
        }
        if (trim((string)($result['topic_version'] ?? '')) === '') {
            $result['topic_version'] = $this->detectVersionFromContent((string)$result['content'], $settings, []);
            if ((string)$result['topic_version'] !== '') {
                $result['detection_meta']['topic_version'] = true;
            }
        }

        $result['content'] = $this->stripDetectedAuthorLinesFromContent((string)($result['content'] ?? ''), $settings, $botSettings);
 
        return $result;
    }

    private function getAuthorDetectionLabels(array $settings, array $botSettings): array
    {
        $defaultLabels = 'author,authors,yazar,yazarlar,credit,credits,emeği geçenler,by,created by,mod by,modder,modders,developer,developers,geliştirici,geliştiriciler,yapımcı,yapımcılar,proje,proje sahibi,yayınlayan,yayımcı,model,re-model,convert,skin,sound,sounds';
        $labelsRaw = (string)($settings['detect_author_labels'] ?? ($botSettings['bot_detect_author_labels'] ?? ''));
        $combinedRaw = $defaultLabels . ',' . $labelsRaw;

        $labels = array_values(array_filter(array_map(static function ($label): string {
            $normalized = trim((string)$label);
            if ($normalized === '') {
                return '';
            }

            if (function_exists('mb_strtolower')) {
                return mb_strtolower($normalized, 'UTF-8');
            }

            return strtolower($normalized);
        }, preg_split('/[,\n]+/', $combinedRaw) ?: []), static fn(string $label): bool => $label !== ''));

        return array_values(array_unique($labels));
    }

    private function stripDetectedAuthorLinesFromContent(string $content, array $settings, array $botSettings): string
    {
        $content = trim((string)$content);
        if ($content === '') {
            return '';
        }

        $enabled = $this->resolveBooleanSetting($settings['detect_author_enabled'] ?? null, $botSettings['bot_detect_author_enabled'] ?? '1');
        if (!$enabled) {
            return $content;
        }

        $labels = $this->getAuthorDetectionLabels($settings, $botSettings);
        if (empty($labels)) {
            return $content;
        }

        $escapedLabels = array_map(static fn(string $label): string => preg_quote($label, '/'), $labels);
        $linePattern = '/^(?:[^\w\s]+\s*)?(?:' . implode('|', $escapedLabels) . ')\s*[:\-–—=]?\s*(.{0,180})\s*$/imu';
        $cleaned = preg_replace('/\x{00a0}/u', ' ', $content) ?? $content;

        if (class_exists('DOMDocument')) {
            $doc = new DOMDocument('1.0', 'UTF-8');
            libxml_use_internal_errors(true);
            $wrapped = '<div id="scraper-author-strip-root">' . $cleaned . '</div>';
            $loaded = $doc->loadHTML('<?xml encoding="UTF-8">' . $wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
            libxml_clear_errors();
            if ($loaded) {
                $root = $doc->getElementById('scraper-author-strip-root');
                if ($root instanceof DOMElement) {
                    $xpath = new DOMXPath($doc);
                    $nodes = $xpath->query('.//*[self::p or self::div or self::li or self::span or self::strong or self::b]', $root);
                    if ($nodes instanceof DOMNodeList) {
                        for ($index = $nodes->length - 1; $index >= 0; $index--) {
                            $node = $nodes->item($index);
                            if (!$node instanceof DOMElement || !$node->parentNode) {
                                continue;
                            }

                            foreach (['img', 'iframe', 'video', 'audio', 'table', 'ul', 'ol', 'pre', 'blockquote', 'code'] as $tag) {
                                if ($node->getElementsByTagName($tag)->length > 0) {
                                    continue 2;
                                }
                            }

                            $text = html_entity_decode((string)($node->textContent ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                            $text = preg_replace('/\x{00a0}/u', ' ', $text) ?? $text;
                            $text = preg_replace('/[\t ]+/u', ' ', $text) ?? $text;
                            $text = trim($text);
                            if ($text !== '' && preg_match($linePattern, $text) === 1) {
                                $node->parentNode->removeChild($node);
                            }
                        }
                    }

                    $rebuilt = '';
                    foreach ($root->childNodes as $child) {
                        $rebuilt .= $doc->saveHTML($child);
                    }
                    $cleaned = $rebuilt;
                }
            }
        }

        $tagPattern = '(?:p|div|li|span|strong|b)';
        $labelPattern = '(?:' . implode('|', $escapedLabels) . ')';
        $cleaned = preg_replace(
            '~<(' . $tagPattern . ')(?:\s[^>]*)?>\s*(?:[^\w\s]+\s*)?' . $labelPattern . '\s*[:\-–—=]?\s*[^<]{0,180}\s*</\1>~iu',
            '',
            $cleaned
        ) ?? $cleaned;
        $cleaned = preg_replace('~(?:<br\s*/?>\s*){2,}~i', '<br>', $cleaned) ?? $cleaned;

        return trim($cleaned);
    }

    private function removeExactAuthorStringFromContent(string $content, string $author): string
    {
        $author = trim($author);
        if ($author === '' || mb_strlen($author) < 2) {
            return $content;
        }

        $authorParts = array_filter(array_map('trim', explode(',', $author)), static fn(string $p): bool => mb_strlen($p) >= 2);
        if (empty($authorParts)) {
            $authorParts = [$author];
        }

        foreach ($authorParts as $part) {
            $escapedAuthor = preg_quote($part, '~');

            // 1. Remove HTML tags containing author with optional labels
            $pattern = '~<(p|div|li|span|strong|b)(?:\s[^>]*)?>\s*(?:[^\w\s]+\s*)?(?:credits?|authors?|yapımcılar?|yapımcı|modders?|by|geliştiriciler?|emeği geçenler|krediler)?\s*[:\-–—=]?\s*(?:[^\n<]{0,60})' . $escapedAuthor . '(?:[^\n<]{0,60})\s*</\1>~iu';
            $content = preg_replace($pattern, '', $content) ?? $content;

            // 2. Remove line-level plain matches
            $linePattern = '~^(?:[^\w\s]+\s*)?(?:credits?|authors?|yapımcılar?|yapımcı|modders?|by|geliştiriciler?|emeği geçenler|krediler)?\s*[:\-–—=]?\s*(?:[^\n<]{0,60})' . $escapedAuthor . '(?:[^\n<]{0,60})$~imu';
            $content = preg_replace($linePattern, '', $content) ?? $content;

            // 3. Strip standalone paragraph with author
            $content = preg_replace('~<p>\s*' . $escapedAuthor . '\s*</p>~iu', '', $content) ?? $content;
        }

        // Clean up empty tags and excessive breaks
        $content = preg_replace('~<p>\s*(?:<br\s*/?>|\s)*\s*</p>~i', '', $content) ?? $content;
        $content = preg_replace('~(?:<br\s*/?>\s*){2,}~i', '<br>', $content) ?? $content;

        return trim($content);
    }

    private function detectAuthorFromContent(string $content, array $settings, array $botSettings): string
    {
        $enabled = $this->resolveBooleanSetting($settings['detect_author_enabled'] ?? null, $botSettings['bot_detect_author_enabled'] ?? '1');
        if (!$enabled) {
            return '';
        }

        $labels = $this->getAuthorDetectionLabels($settings, $botSettings);
        if (empty($labels)) {
            return '';
        }

        $text = $this->normalizeDetectionText($content);
        if ($text === '') {
            return '';
        }

        $lines = array_values(array_filter(array_map('trim', explode("\n", $text)), static fn(string $l): bool => $l !== ''));
        $totalLines = count($lines);

        $headerRegex = '/^(?:[^\w\s]+\s*)?(?:authors?|credits?|yapımcılar?|emeği geçenler|geliştiriciler?|modders?)\s*[:\-–—=]?\s*$/iu';
        $subCreditRoleRegex = '/^(?:[^\w\s]+\s*)?(?:project owner|proje sahibi|proje|model|3d models?|other 3d models?|edit|convert|edit,?\s*convert|textures?|skins?|logos?|skin,?\s*logo|sounds?|fmod|ao|yapımcı|yazar|geliştirici|yayınlayan)\s*[:\-–—=]\s*(.+)$/iu';
        $sectionHeaderRegex = '/^(?:download|downloads|download links|indir|download link|installation|install|kurulum|features|özellikler|compatibility|uyumluluk|version|sürüm|changelog|screenshots|görseller|description|açıklama)$/iu';

        // 1. Multi-line credit block under "Authors:" / "Credits:" / "Yapımcılar:"
        for ($i = 0; $i < $totalLines; $i++) {
            $line = $lines[$i];

            if (preg_match($headerRegex, $line)) {
                $collectedLines = [];
                for ($j = $i + 1; $j < $totalLines; $j++) {
                    $subLine = $lines[$j];
                    if (preg_match($sectionHeaderRegex, $subLine) || preg_match($headerRegex, $subLine)) {
                        break;
                    }

                    if (preg_match('/[:\-–—=]/u', $subLine) || mb_strlen($subLine) < 120) {
                        $cleanedSub = preg_replace('/^(?:[^\w\s]+\s*)?/u', '', $subLine);
                        if ($cleanedSub !== '') {
                            $collectedLines[] = $cleanedSub;
                        }
                    } else {
                        break;
                    }

                    if (count($collectedLines) >= 8) {
                        break;
                    }
                }

                if (!empty($collectedLines)) {
                    $joined = implode(', ', $collectedLines);
                    $sanitized = $this->sanitizeDetectedAuthor($joined);
                    if ($sanitized !== '') {
                        return $sanitized;
                    }
                }
            }
        }

        // 2. Individual sub-credit role lines or single line "Credits: ..."
        $escapedLabels = array_map(static fn(string $label): string => preg_quote($label, '/'), $labels);
        $labelRegexPart = implode('|', $escapedLabels);
        $linePatternSame = '/^(?:[^\w\s]+\s*)?(?:' . $labelRegexPart . ')\s*[:\-–—=]\s*(.{2,1000})\s*$/imu';
        $linePatternHeaderOnly = '/^(?:[^\w\s]+\s*)?(?:' . $labelRegexPart . ')\s*[:\-–—=]?\s*$/imu';

        $primaryLabels = ['credits', 'credit', 'yapımcı', 'yapımcılar', 'proje sahibi', 'proje', 'emeği geçenler', 'authors', 'author', 'created by', 'by', 'modder', 'modders', 'developer', 'developers', 'geliştirici'];
        $foundPrimary = '';
        $foundSecondary = '';
        $collectedSubRoles = [];

        for ($i = 0; $i < $totalLines; $i++) {
            $line = $lines[$i];

            if (preg_match('/^(?:[^\w\s]+\s*)?(' . $labelRegexPart . ')\s*[:\-–—=]?/iu', $line, $labelMatch)) {
                $matchedLabel = strtolower(trim($labelMatch[1] ?? ''));
                $isPrimary = in_array($matchedLabel, $primaryLabels, true);

                if (preg_match($linePatternSame, $line, $match)) {
                    $candidate = $this->sanitizeDetectedAuthor($match[1] ?? '');
                    if ($candidate !== '') {
                        if ($isPrimary) {
                            return $candidate;
                        }
                        if ($foundSecondary === '') {
                            $foundSecondary = $candidate;
                        }
                    }
                }

                if (preg_match($linePatternHeaderOnly, $line) && ($i + 1) < $totalLines) {
                    $nextLine = $lines[$i + 1];
                    if (!preg_match($sectionHeaderRegex, $nextLine) && !preg_match($linePatternHeaderOnly, $nextLine)) {
                        $candidate = $this->sanitizeDetectedAuthor($nextLine);
                        if ($candidate !== '') {
                            if ($isPrimary) {
                                return $candidate;
                            }
                            if ($foundSecondary === '') {
                                $foundSecondary = $candidate;
                            }
                        }
                    }
                }
            }

            if (preg_match($subCreditRoleRegex, $line)) {
                $cleanedSub = preg_replace('/^(?:[^\w\s]+\s*)?/u', '', $line);
                if ($cleanedSub !== '') {
                    $collectedSubRoles[] = $cleanedSub;
                }
            }
        }

        if (!empty($collectedSubRoles)) {
            $joined = implode(', ', array_unique($collectedSubRoles));
            $sanitized = $this->sanitizeDetectedAuthor($joined);
            if ($sanitized !== '') {
                return $sanitized;
            }
        }

        if ($foundSecondary !== '') {
            return $foundSecondary;
        }

        return '';
    }

    private function detectVersionFromContent(string $content, array $settings, array $botSettings): string
    {
        $enabled = $this->resolveBooleanSetting($settings['detect_version_enabled'] ?? null, $botSettings['bot_detect_version_enabled'] ?? '1');
        if (!$enabled) {
            return '';
        }

        $pattern = trim((string)($settings['detect_version_pattern'] ?? ($botSettings['bot_detect_version_pattern'] ?? '1\\.(?:[3-9]\\d|[1-9]\\d{2,})')));
        if ($pattern === '') {
            $pattern = '1\\.(?:[3-9]\\d|[1-9]\\d{2,})';
        }

        $text = $this->normalizeDetectionText($content);
        if ($text === '') {
            return '';
        }

        // Normalize commas in version numbers to dots in text before matching (e.g. 1,53 -> 1.53)
        $text = preg_replace('/(?<=\d),(?=\d)/u', '.', $text) ?? $text;

        // Check if explicit range like 1.50 - 1.53 or 1.50-1.53 is present in text
        if (preg_match_all('/1\.\d{1,3}\s*[-–—\/]\s*1\.\d{1,3}/u', $text, $rangeMatches) && !empty($rangeMatches[0])) {
            $rangeCandidate = trim($rangeMatches[0][0]);
            return preg_replace('/\s*[-–—\/]\s*/u', ' - ', $rangeCandidate) ?? $rangeCandidate;
        }

        $regex = '/' . str_replace('/', '\\/', $pattern) . '/u';
        if (preg_match_all($regex, $text, $matches) === false || empty($matches[0])) {
            return '';
        }

        $versions = [];
        foreach ($matches[0] as $match) {
            $candidate = trim((string)$match, " \t\n\r\0\x0B.,;:!?)(']\"");
            if ($candidate !== '') {
                $candidate = str_replace(',', '.', $candidate);
                $versions[] = $candidate;
            }
        }

        $versions = array_values(array_unique($versions));
        if (empty($versions)) {
            return '';
        }

        if (count($versions) === 2) {
            return $versions[0] . ' - ' . $versions[1];
        }

        return implode(', ', $versions);
    }

    private function normalizeDetectionText(string $content): string
    {
        $content = preg_replace('~<\s*br\s*/?\s*>~iu', "\n", $content) ?? $content;
        $content = preg_replace('~<\s*/\s*(?:p|div|li|tr|td|th|h[1-6]|section|article|blockquote)\s*>~iu', "\n", $content) ?? $content;
        $content = preg_replace('~<\s*(?:p|div|li|tr|td|th|h[1-6]|section|article|blockquote)(?:\s[^>]*)?>~iu', "\n", $content) ?? $content;
        $text = html_entity_decode(strip_tags($content), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/\x{00a0}/u', ' ', $text) ?? $text;
        $text = preg_replace("/\r\n?|\n/u", "\n", $text) ?? $text;
        $text = preg_replace('/[\t ]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/ *\n */u', "\n", $text) ?? $text;
        $text = preg_replace('/\n{2,}/u', "\n", $text) ?? $text;
        return trim($text);
    }

    private function sanitizeDetectedAuthor(string $value): string
    {
        $value = trim(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;
        $value = preg_replace('/\s*(?:\||\/|\\\\|,)?\s*(?:version|required version|game version)\b.*$/iu', '', $value) ?? $value;
        $value = preg_replace('/\s*(?:\.|;|,|\||\/)+\s*$/u', '', $value) ?? $value;
        if ($value === '' || mb_strlen($value) < 2) {
            return '';
        }
        if (preg_match('/^(?:n\/a|none|unknown)$/iu', $value)) {
            return '';
        }
        return mb_substr($value, 0, 1000);
    }

    private function resolveBooleanSetting(mixed $value, string $default): bool
    {
        if ($value === null || $value === '') {
            $value = $default;
        }

        if (is_bool($value)) {
            return $value;
        }

        return in_array(strtolower(trim((string)$value)), ['1', 'true', 'yes', 'on'], true);
    }
 
    private function removeHtmlByCssSelectors(string $html, string $selectors): string
    {
        $selectors = trim($selectors);
        if ($html === '' || $selectors === '') return $html;

        libxml_use_internal_errors(true);
        $doc = new DOMDocument('1.0', 'UTF-8');
        $html = '<meta charset="UTF-8"><div id="scraper-root">' . $this->prepareHtmlForDom($html, false) . '</div>';
        $doc->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($doc);
        foreach (array_filter(array_map('trim', explode(',', $selectors))) as $selector) {
            $nodes = $xpath->query($this->cssToXPath($selector));
            if (!$nodes) continue;
            foreach (iterator_to_array($nodes) as $node) {
                if ($node->parentNode) $node->parentNode->removeChild($node);
            }
        }
        $root = $doc->getElementById('scraper-root');
        $clean = $root ? $this->getInnerHtml($doc, $root) : $html;
        libxml_clear_errors();
        return trim($clean);
    }

    private function trimContentBetweenMarkers(string $html, string $before, string $after): string
    {
        if ($before !== '') {
            $pos = mb_strpos($html, $before);
            if ($pos !== false) $html = mb_substr($html, $pos + mb_strlen($before));
        }
        if ($after !== '') {
            $pos = mb_strpos($html, $after);
            if ($pos !== false) $html = mb_substr($html, 0, $pos);
        }
        return trim($html);
    }

    private function filterImages(array $images, array $settings): array
    {
        $skipParts = array_filter(array_map('trim', explode(',', (string)($settings['skip_image_contains'] ?? ''))));
        $allowedDomains = array_filter(array_map('trim', explode(',', (string)($settings['allowed_image_domains'] ?? ''))));
        $minWidth = max(0, (int)($settings['min_image_width'] ?? 0));
        return array_values(array_filter($images, static function ($url) use ($skipParts, $allowedDomains, $minWidth) {
            $url = (string)$url;
            foreach ($skipParts as $part) {
                if ($part !== '' && stripos($url, $part) !== false) return false;
            }
            if ($allowedDomains) {
                $host = parse_url($url, PHP_URL_HOST) ?: '';
                $allowed = false;
                foreach ($allowedDomains as $domain) {
                    if ($domain !== '' && (strcasecmp($host, $domain) === 0 || str_ends_with($host, '.' . $domain))) $allowed = true;
                }
                if (!$allowed) return false;
            }
            if ($minWidth > 0 && preg_match('/(?:^|[^\d])(\d{2,5})x(\d{2,5})(?:[^\d]|$)/', $url, $m) && (int)$m[1] < $minWidth) {
                return false;
            }
            return true;
        }));
    }

    private function customizeDownloadLinks(string $links, array $settings): string
    {
        $skipDomains = array_filter(array_map('trim', explode(',', (string)($settings['skip_download_domains'] ?? ''))));
        $rules = is_array($settings['download_link_replacements'] ?? null) ? $settings['download_link_replacements'] : [];
        $lines = [];
        foreach (array_filter(explode("\n", $links)) as $line) {
            [$name, $url] = array_pad(explode('|', $line, 2), 2, '');
            $host = parse_url($url, PHP_URL_HOST) ?: '';
            foreach ($skipDomains as $domain) {
                if ($domain !== '' && (strcasecmp($host, $domain) === 0 || str_ends_with($host, '.' . $domain))) continue 2;
            }
            foreach ($rules as $rule) {
                if (is_array($rule) && ($rule['find'] ?? '') !== '') $name = str_replace((string)$rule['find'], (string)($rule['replace'] ?? ''), $name);
            }
            $name = $this->normalizeDownloadLinkName((string)$name, (string)$url);
            $lines[] = trim($name ?: 'Link') . '|' . trim($url);
        }
        return implode("\n", $lines);
    }

    private function normalizeDownloadLinkName(string $name, string $url): string
    {
        $name = trim($name);
        if (!preg_match('/^(?:İndir|indir|Indir|Download|download)\s+from\s+(.+)$/u', $name, $matches)) {
            return $name ?: 'Link';
        }

        $domain = $this->extractDomainName((string)$matches[1]);
        if ($domain === '') {
            $domain = $this->extractDomainName($url);
        }
        if ($domain === '') {
            return $name ?: 'Link';
        }

        return $domain . ' üzerinden indir';
    }

    private function extractDomainName(string $value): string
    {
        $value = trim(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($value === '') return '';

        $firstToken = preg_split('/\s+/', $value, 2)[0] ?? '';
        $firstToken = trim($firstToken, " \t\n\r\0\x0B()[]{}<>.,;:!\"'");
        if ($firstToken === '') return '';

        $candidate = preg_match('~^[a-z][a-z0-9+.-]*://~i', $firstToken) ? $firstToken : 'https://' . $firstToken;
        $host = parse_url($candidate, PHP_URL_HOST) ?: $firstToken;
        $host = preg_replace('/^www\./i', '', trim((string)$host));
        $host = strtolower($host);

        return preg_match('/^[a-z0-9.-]+\.[a-z0-9-]{2,}$/i', $host) ? $host : '';
    }

    private function translateDownloadLinkNames(string $links, string $sourceLang, string $targetLang): string
    {
        $translatedLines = [];
        foreach (array_filter(explode("\n", $links)) as $line) {
            [$name, $url] = array_pad(explode('|', $line, 2), 2, '');
            $translatedName = $this->translateText($name, $sourceLang, $targetLang);
            $translatedLines[] = (($translatedName !== null && $translatedName !== '') ? $translatedName : '') . '|' . $url;
        }
        return implode("\n", $translatedLines);
    }

    private function detectAutoTags(string $text, array $rules): array
    {
        $tags = [];
        foreach ($rules as $rule) {
            if (!is_array($rule)) continue;
            $keyword = trim((string)($rule['keyword'] ?? ''));
            $tag = trim((string)($rule['tag'] ?? ''));
            if ($keyword !== '' && $tag !== '' && stripos($text, $keyword) !== false) $tags[] = $tag;
        }
        return array_values(array_unique($tags));
    }

    private function applyContentAlignment(string $html, string $align): string
    {
        $html = trim($html);
        $align = strtolower(trim($align));
        if ($html === '' || !in_array($align, ['left', 'center', 'right', 'justify'], true)) {
            return $html;
        }

        if ($align === 'left') {
            return $html;
        }

        if (
            preg_match('/text-align\s*:\s*' . preg_quote($align, '/') . '\b/i', $html)
            || preg_match('/\b(?:content-align|ql-align)-' . preg_quote($align, '/') . '\b/i', $html)
        ) {
            return $html;
        }

        return '<div class="content-align-' . $align . '">' . $html . '</div>';
    }
}

