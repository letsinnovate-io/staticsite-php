<?php
/**
 * Sitemap & Robots Controller
 *
 * Serves sitemap.xml and robots.txt from configuration and routes.
 */

namespace StaticSite\Controllers;

class SitemapController
{
    public function index(): void
    {
        $seoConfig = $this->loadConfig('seo.php');
        $sitemapConfig = $seoConfig['sitemap'] ?? [];

        if (isset($sitemapConfig['enabled']) && !$sitemapConfig['enabled']) {
            http_response_code(404);
            return;
        }

        $routes = $this->loadConfig('routes.php');
        $siteConfig = $this->loadConfig('site.php');
        $baseUrl = rtrim($siteConfig['site']['url'] ?? '', '/');

        if ($baseUrl === '') {
            http_response_code(500);
            echo 'Sitemap configuration error.';
            return;
        }

        $excludeRoutes = $sitemapConfig['exclude_routes'] ?? [];
        $urls = [];

        foreach ($routes as $path => $route) {
            if (!is_string($path)) {
                continue;
            }

            if ($path === '/sitemap.xml' || $path === '/robots.txt') {
                continue;
            }

            if (is_array($route)) {
                // Skip controller routes by default (actions, test endpoints, etc.)
                continue;
            }

            if ($this->isExcludedRoute($path, $excludeRoutes)) {
                continue;
            }

            $urls[] = $this->buildUrl($baseUrl, $path);
        }

        header('Content-Type: application/xml; charset=utf-8');
        header('Cache-Control: public, max-age=3600');

        echo $this->buildSitemapXml($urls);
    }

    public function robots(): void
    {
        $seoConfig = $this->loadConfig('seo.php');
        $robotsConfig = $seoConfig['robots'] ?? [];
        $sitemapConfig = $seoConfig['sitemap'] ?? [];
        $siteConfig = $this->loadConfig('site.php');
        $baseUrl = rtrim($siteConfig['site']['url'] ?? '', '/');

        $allow = $robotsConfig['allow'] ?? true;
        $disallow = $robotsConfig['disallow'] ?? [];
        $sitemapEnabled = $sitemapConfig['enabled'] ?? true;

        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: public, max-age=3600');

        $lines = ['User-agent: *'];

        if (!$allow) {
            $lines[] = 'Disallow: /';
        } else {
            if (!empty($disallow)) {
                foreach ($disallow as $path) {
                    $lines[] = 'Disallow: ' . $path;
                }
            } else {
                $lines[] = 'Allow: /';
            }
        }

        if ($sitemapEnabled && $baseUrl !== '') {
            $lines[] = 'Sitemap: ' . $baseUrl . '/sitemap.xml';
        }

        echo implode("\n", $lines) . "\n";
    }

    private function loadConfig(string $file): array
    {
        $configDir = defined('CONFIG_DIR') ? CONFIG_DIR : (defined('BASE_DIR') ? BASE_DIR . '/config' : dirname(__DIR__, 3) . '/config');
        $configFile = $configDir . '/' . $file;
        if (file_exists($configFile)) {
            return require $configFile;
        }

        return [];
    }

    private function isExcludedRoute(string $path, array $excludeRoutes): bool
    {
        foreach ($excludeRoutes as $exclude) {
            if ($path === $exclude) {
                return true;
            }

            $normalizedExclude = rtrim($exclude, '/');
            if ($normalizedExclude !== '' && strpos($path, $normalizedExclude . '/') === 0) {
                return true;
            }
        }

        return false;
    }

    private function buildUrl(string $baseUrl, string $path): string
    {
        if ($path === '/') {
            return $baseUrl . '/';
        }

        return $baseUrl . $path;
    }

    private function buildSitemapXml(array $urls): string
    {
        $lines = [
            '<?xml version="1.0" encoding="UTF-8"?>',
            '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">',
        ];

        foreach ($urls as $url) {
            $lines[] = '  <url>';
            $lines[] = '    <loc>' . htmlspecialchars($url, ENT_QUOTES | ENT_XML1, 'UTF-8') . '</loc>';
            $lines[] = '  </url>';
        }

        $lines[] = '</urlset>';

        return implode("\n", $lines);
    }
}
