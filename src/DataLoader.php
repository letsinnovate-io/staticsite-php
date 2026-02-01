<?php
/**
 * Data Loader
 * 
 * Loads and prepares data for templates
 */

namespace StaticSite;

use StaticSite\Helpers\FilesystemHelper;

class DataLoader
{
    private array $config;
    private string $configDir;
    private string $dataDir;
    
    public function __construct(array $config = [])
    {
        $this->config = $config;
        $this->configDir = $config['config_dir'] ?? (defined('CONFIG_DIR') ? CONFIG_DIR : (defined('BASE_DIR') ? BASE_DIR . '/config' : dirname(__DIR__, 2) . '/config'));
        $this->dataDir = $config['data_dir'] ?? (defined('DATA_DIR') ? DATA_DIR : (defined('BASE_DIR') ? BASE_DIR . '/data' : dirname(__DIR__, 2) . '/data'));
    }
    
    /**
     * Load all global data for templates
     */
    public function loadGlobalData(): array
    {
        $siteData = $this->loadSiteData();
        $seoConfig = $this->loadSeoConfig();
        $navigation = $this->loadNavigation();
        $portfolio = $this->loadPortfolio();
        $testimonials = $this->loadTestimonials();
        $clients = $this->loadClients();
        
        return [
            'site' => $siteData['site'] ?? [],
            'assets' => $siteData['assets'] ?? [],
            'recaptcha' => $siteData['recaptcha'] ?? [],
            'social' => array_values($siteData['social'] ?? []),
            'navigation' => $navigation,
            'portfolio' => $portfolio,
            'testimonials' => $testimonials,
            'clients' => $clients,
            'analytics' => $seoConfig['analytics'] ?? [],
            'default_og_image' => $siteData['default_og_image'] ?? '',
            'default_twitter_image' => $siteData['default_twitter_image'] ?? '',
        ];
    }
    
    /**
     * Load page-specific data
     */
    public function loadPageData(string $requestUri): array
    {
        // Handle root route specially
        $pageDataPath = $requestUri === '/' ? '/index' : $requestUri;
        
        // Handle paginated routes - map to base data file
        if (preg_match('#^/work(/p\d+)?$#', $requestUri)) {
            $pageDataPath = '/work';
        } elseif (preg_match('#^/project-types/([a-z-]+)(/p\d+)?$#', $requestUri)) {
            $pageDataPath = '/project-type';
        }
        
        $pageDataFile = $this->dataDir . '/pages' . $pageDataPath . '.php';
        $pageData = file_exists($pageDataFile) ? require $pageDataFile : [];
        
        // Process URLs in page data
        return FilesystemHelper::processArray($pageData, ['image', 'background_image', 'src', 'srcset']);
    }
    
    /**
     * Load site configuration
     */
    private function loadSiteData(): array
    {
        $siteDataFile = $this->configDir . '/site.php';
        if (!file_exists($siteDataFile)) {
            return [];
        }
        
        $siteData = require $siteDataFile;
        // Process URLs in site data
        return FilesystemHelper::processArray($siteData, ['default_og_image', 'default_twitter_image', 'logo_url', 'logo_small_url']);
    }
    
    /**
     * Load SEO configuration
     */
    private function loadSeoConfig(): array
    {
        $seoConfigFile = $this->configDir . '/seo.php';
        if (!file_exists($seoConfigFile)) {
            return [];
        }
        
        return require $seoConfigFile;
    }
    
    /**
     * Load navigation
     */
    private function loadNavigation(): array
    {
        $navigationFile = $this->configDir . '/navigation.php';
        if (!file_exists($navigationFile)) {
            return [];
        }
        
        $navigationData = require $navigationFile;
        return $navigationData['main'] ?? [];
    }
    
    /**
     * Load portfolio data
     */
    private function loadPortfolio(): array
    {
        $portfolioFile = $this->configDir . '/portfolio.php';
        if (!file_exists($portfolioFile)) {
            return [];
        }
        
        $portfolio = require $portfolioFile;
        // Process URLs in portfolio data
        return FilesystemHelper::processArray($portfolio, ['image', 'src', 'srcset']);
    }
    
    /**
     * Load testimonials
     */
    private function loadTestimonials(): array
    {
        $testimonialsFile = $this->configDir . '/testimonials.php';
        if (!file_exists($testimonialsFile)) {
            return [];
        }
        
        return require $testimonialsFile;
    }
    
    /**
     * Load clients data
     */
    private function loadClients(): array
    {
        $clientsFile = $this->configDir . '/clients.php';
        if (!file_exists($clientsFile)) {
            return [];
        }
        
        $clients = require $clientsFile;
        // Process URLs in clients data
        return FilesystemHelper::processArray($clients, ['logo']);
    }
}
