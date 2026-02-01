<?php

namespace StaticSite\Helpers;

/**
 * Portfolio Helper
 * 
 * Provides methods for querying, filtering, and paginating portfolio/work items.
 * This is the single point of access for work item data in templates.
 */
class PortfolioHelper
{
    private array $items;
    private int $perPage;
    
    /**
     * Constructor
     * 
     * @param array|null $items Optional items array, loads from config if not provided
     * @param int $perPage Items per page for pagination (default 17)
     */
    public function __construct(?array $items = null, int $perPage = 17)
    {
        if ($items === null) {
            $configDir = defined('CONFIG_DIR') ? CONFIG_DIR : (defined('BASE_DIR') ? BASE_DIR . '/config' : dirname(__DIR__, 3) . '/config');
            $configPath = $configDir . '/work-items.php';
            $this->items = file_exists($configPath) ? require $configPath : [];
        } else {
            $this->items = $items;
        }
        $this->perPage = $perPage;
    }
    
    /**
     * Get all items
     * 
     * @return array All portfolio items
     */
    public function all(): array
    {
        return $this->items;
    }
    
    /**
     * Get total count of items
     * 
     * @param string|null $tag Optional tag to filter by
     * @return int Total count
     */
    public function count(?string $tag = null): int
    {
        if ($tag === null) {
            return count($this->items);
        }
        
        return count($this->filterByTag($tag));
    }
    
    /**
     * Filter items by tag
     * 
     * @param string $tag Tag to filter by (branding, print, direct-mail)
     * @return array Filtered items
     */
    public function filterByTag(string $tag): array
    {
        return array_values(array_filter($this->items, function ($item) use ($tag) {
            return isset($item['tags']) && in_array($tag, $item['tags'], true);
        }));
    }
    
    /**
     * Get paginated items
     * 
     * @param int $page Page number (1-indexed)
     * @param string|null $tag Optional tag to filter by
     * @return array Paginated items
     */
    public function paginate(int $page = 1, ?string $tag = null): array
    {
        $items = $tag ? $this->filterByTag($tag) : $this->items;
        
        $offset = ($page - 1) * $this->perPage;
        return array_slice($items, $offset, $this->perPage);
    }
    
    /**
     * Get pagination info
     * 
     * @param int $page Current page (1-indexed)
     * @param string|null $tag Optional tag filter
     * @return array Pagination data with keys: current, total, per_page, total_items, has_prev, has_next
     */
    public function getPaginationInfo(int $page = 1, ?string $tag = null): array
    {
        $totalItems = $this->count($tag);
        $totalPages = max(1, (int) ceil($totalItems / $this->perPage));
        $page = max(1, min($page, $totalPages));
        
        return [
            'current' => $page,
            'total' => $totalPages,
            'per_page' => $this->perPage,
            'total_items' => $totalItems,
            'has_prev' => $page > 1,
            'has_next' => $page < $totalPages,
            'prev_page' => $page > 1 ? $page - 1 : null,
            'next_page' => $page < $totalPages ? $page + 1 : null,
        ];
    }
    
    /**
     * Generate pagination URLs
     * 
     * @param int $page Current page
     * @param string $baseUrl Base URL for pagination
     * @param string|null $tag Optional tag filter
     * @return array Pagination URLs
     */
    public function getPaginationUrls(int $page = 1, string $baseUrl = '/work', ?string $tag = null): array
    {
        $info = $this->getPaginationInfo($page, $tag);
        $urls = [];
        
        // First page URL
        $urls['first'] = $baseUrl;
        
        // Previous page URL
        if ($info['has_prev']) {
            $urls['prev'] = $info['prev_page'] === 1 ? $baseUrl : "{$baseUrl}/p{$info['prev_page']}";
        } else {
            $urls['prev'] = null;
        }
        
        // Build page URLs
        $urls['pages'] = [];
        for ($i = 1; $i <= $info['total']; $i++) {
            $urls['pages'][$i] = $i === 1 ? $baseUrl : "{$baseUrl}/p{$i}";
        }
        
        // Next page URL
        if ($info['has_next']) {
            $urls['next'] = "{$baseUrl}/p{$info['next_page']}";
        } else {
            $urls['next'] = null;
        }
        
        // Last page URL
        $urls['last'] = $info['total'] === 1 ? $baseUrl : "{$baseUrl}/p{$info['total']}";
        
        return $urls;
    }
    
    /**
     * Find item by slug
     * 
     * @param string $slug Item slug
     * @return array|null Item or null if not found
     */
    public function findBySlug(string $slug): ?array
    {
        foreach ($this->items as $item) {
            if (isset($item['slug']) && $item['slug'] === $slug) {
                return $item;
            }
        }
        return null;
    }
    
    /**
     * Get featured items (items with testimonials)
     * 
     * @param int $limit Max items to return
     * @return array Featured items
     */
    public function getFeatured(int $limit = 6): array
    {
        $featured = array_filter($this->items, function ($item) {
            return !empty($item['featured']) || !empty($item['testimonial']);
        });
        
        return array_slice(array_values($featured), 0, $limit);
    }
    
    /**
     * Get items with testimonials
     * 
     * @return array Items with testimonials
     */
    public function getWithTestimonials(): array
    {
        return array_values(array_filter($this->items, function ($item) {
            return !empty($item['testimonial']);
        }));
    }
    
    /**
     * Get related items (same tags, excluding current item)
     * 
     * @param array $item Current item
     * @param int $limit Max items to return
     * @return array Related items
     */
    public function getRelated(array $item, int $limit = 4): array
    {
        $currentSlug = $item['slug'] ?? '';
        $currentTags = $item['tags'] ?? [];
        
        if (empty($currentTags)) {
            // If no tags, return random items
            $filtered = array_filter($this->items, fn($i) => ($i['slug'] ?? '') !== $currentSlug);
            shuffle($filtered);
            return array_slice($filtered, 0, $limit);
        }
        
        // Score items by matching tags
        $scored = [];
        foreach ($this->items as $candidate) {
            if (($candidate['slug'] ?? '') === $currentSlug) {
                continue;
            }
            
            $candidateTags = $candidate['tags'] ?? [];
            $matchCount = count(array_intersect($currentTags, $candidateTags));
            
            if ($matchCount > 0) {
                $scored[] = ['item' => $candidate, 'score' => $matchCount];
            }
        }
        
        // Sort by score descending
        usort($scored, fn($a, $b) => $b['score'] <=> $a['score']);
        
        // Extract items
        $related = array_map(fn($s) => $s['item'], $scored);
        
        return array_slice($related, 0, $limit);
    }
    
    /**
     * Get tag display name
     * 
     * @param string $tag Tag slug
     * @return string Display name
     */
    public static function getTagDisplayName(string $tag): string
    {
        return match ($tag) {
            'branding' => 'Branding',
            'print' => 'Print',
            'direct-mail' => 'Direct Mail',
            default => ucfirst($tag),
        };
    }
    
    /**
     * Get all available tags
     * 
     * @return array Tags with slug and display name
     */
    public static function getAllTags(): array
    {
        return [
            [
                'slug' => 'branding', 
                'name' => 'Branding', 
                'url' => '/project-types/branding',
                'description' => 'As your brand partner, we take the time to understand your business, your needs, and your audience so that you can gain a competitive edge.',
            ],
            [
                'slug' => 'print', 
                'name' => 'Print', 
                'url' => '/project-types/print',
                'description' => 'We specialize in print marketing material, technical literature, and branded sell sheets so that your brand can look sharp and make a lasting impression.',
            ],
            [
                'slug' => 'direct-mail', 
                'name' => 'Direct Mail', 
                'url' => '/project-types/direct-mail',
                'description' => 'We design and execute targeted direct mail and integrated marketing campaigns for maximum impact and maximum results.',
            ],
        ];
    }
    
    /**
     * Get tag info by slug
     * 
     * @param string $slug Tag slug
     * @return array|null Tag info or null
     */
    public static function getTagBySlug(string $slug): ?array
    {
        foreach (self::getAllTags() as $tag) {
            if ($tag['slug'] === $slug) {
                return $tag;
            }
        }
        return null;
    }
    
    /**
     * Set items per page
     * 
     * @param int $perPage Items per page
     * @return self
     */
    public function setPerPage(int $perPage): self
    {
        $this->perPage = $perPage;
        return $this;
    }
    
    /**
     * Get items per page setting
     * 
     * @return int
     */
    public function getPerPage(): int
    {
        return $this->perPage;
    }
}
