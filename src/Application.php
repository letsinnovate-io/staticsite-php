<?php
/**
 * Application
 * 
 * Main application class that handles request routing and template rendering
 */

namespace StaticSite;

use StaticSite\Router;
use StaticSite\DataLoader;

class Application
{
    private array $config;
    private Router $router;
    private DataLoader $dataLoader;
    private $twig = null;
    
    public function __construct(array $config = [])
    {
        $this->config = $config;
        
        // Define constants for easier access
        if (!defined('BASE_DIR') && isset($config['base_dir'])) {
            define('BASE_DIR', $config['base_dir']);
        }
        if (!defined('CONFIG_DIR') && isset($config['config_dir'])) {
            define('CONFIG_DIR', $config['config_dir']);
        }
        if (!defined('DATA_DIR') && isset($config['data_dir'])) {
            define('DATA_DIR', $config['data_dir']);
        }
        if (!defined('TEMPLATES_DIR') && isset($config['templates_dir'])) {
            define('TEMPLATES_DIR', $config['templates_dir']);
        }
        
        $this->router = new Router($config);
        $this->dataLoader = new DataLoader($config);
        $this->initializeTwig();
    }
    
    /**
     * Initialize Twig if available
     */
    private function initializeTwig(): void
    {
        if (defined('TWIG_AVAILABLE') || class_exists('Twig\Environment')) {
            $configDir = $this->config['config_dir'] ?? CONFIG_DIR;
            $twigConfigFile = $configDir . '/twig.php';
            if (file_exists($twigConfigFile)) {
                $this->twig = require $twigConfigFile;
            }
        }
    }
    
    /**
     * Run the application
     */
    public function run(): void
    {
        $uri = $this->router->getRequestUri();
        $route = $this->router->match($uri);
        
        if (!$route) {
            $this->router->handle404();
            return;
        }
        
        if ($route['type'] === 'controller') {
            $this->handleController($route);
        } else {
            $this->handleTemplate($route);
        }
    }
    
    /**
     * Handle controller route
     */
    private function handleController(array $route): void
    {
        $controllerName = $route['controller'];
        $actionName = $route['action'];
        
        // Build fully qualified class name with namespace
        $fullClassName = 'StaticSite\\Controllers\\' . $controllerName;
        
        // Check if class exists
        if (!class_exists($fullClassName)) {
            error_log("Controller class not found: {$fullClassName}");
            http_response_code(500);
            die('Controller class not found.');
        }
        
        $controller = new $fullClassName();
        
        if (!method_exists($controller, $actionName)) {
            error_log("Controller action not found: {$fullClassName}::{$actionName}");
            http_response_code(500);
            die('Controller action not found.');
        }
        
        $controller->$actionName();
    }
    
    /**
     * Handle template route
     */
    private function handleTemplate(array $route): void
    {
        $templatePath = $route['template'];
        $baseDir = $this->config['base_dir'] ?? BASE_DIR;
        $fullTemplatePath = $baseDir . '/' . $templatePath;
        
        // Check if this is a Twig template
        $isTwigTemplate = (substr($templatePath, -5) === '.twig');
        
        if ($isTwigTemplate && $this->twig !== null) {
            $this->renderTwigTemplate($templatePath, $route['uri']);
        } else {
            $this->renderHtmlTemplate($fullTemplatePath);
        }
    }
    
    /**
     * Render a Twig template
     */
    private function renderTwigTemplate(string $templatePath, string $requestUri): void
    {
        // Load global and page-specific data
        $globalData = $this->dataLoader->loadGlobalData();
        $pageData = $this->dataLoader->loadPageData($requestUri);
        
        // Combine all data
        $twigData = array_merge($globalData, $pageData);
        
        // Generate CSRF token for forms
        $twigData['csrf_token'] = bin2hex(random_bytes(32));
        
        // Render template
        try {
            // Strip templates/ prefix from path
            $twigTemplatePath = str_replace('templates/', '', $templatePath);
            
            // Ensure .twig extension
            if (substr($twigTemplatePath, -5) !== '.twig') {
                $twigTemplatePath = preg_replace('/\.html$/', '', $twigTemplatePath) . '.twig';
            }
            
            header('Content-Type: text/html; charset=utf-8');
            echo $this->twig->render($twigTemplatePath, $twigData);
        } catch (\Exception $e) {
            error_log("Twig template error: " . $e->getMessage());
            error_log("Template path attempted: " . ($twigTemplatePath ?? 'unknown'));
            error_log("Stack trace: " . $e->getTraceAsString());
            $this->router->handle404();
        }
    }
    
    /**
     * Render an HTML template
     */
    private function renderHtmlTemplate(string $fullTemplatePath): void
    {
        // Verify template file exists
        if (!file_exists($fullTemplatePath)) {
            error_log("Template file not found: {$fullTemplatePath}");
            $this->router->handle404();
            return;
        }
        
        // Set content type
        header('Content-Type: text/html; charset=utf-8');
        
        // Include the template file
        require $fullTemplatePath;
    }
}
