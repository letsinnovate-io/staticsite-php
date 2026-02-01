<?php
/**
 * Router
 * 
 * Handles URL routing and request matching
 */

namespace StaticSite;

class Router
{
    private array $config;
    private array $routes = [];
    
    public function __construct(array $config = [])
    {
        $this->config = $config;
        $this->loadRoutes();
    }
    
    /**
     * Load routes from configuration
     */
    private function loadRoutes(): void
    {
        $configDir = $this->config['config_dir'] ?? (defined('CONFIG_DIR') ? CONFIG_DIR : (defined('BASE_DIR') ? BASE_DIR . '/config' : dirname(__DIR__, 2) . '/config'));
        $routesFile = $configDir . '/routes.php';
        
        if (!file_exists($routesFile)) {
            throw new \Exception('Routes configuration file not found.');
        }
        
        $routes = require $routesFile;
        
        if (!is_array($routes)) {
            throw new \Exception('Invalid routes configuration.');
        }
        
        $this->routes = $routes;
    }
    
    /**
     * Normalize the request URI
     */
    public function normalizeUri(string $uri): string
    {
        // Remove query string
        $uri = strtok($uri, '?');
        
        // Remove leading and trailing slashes, then add leading slash
        $uri = trim($uri, '/');
        
        // Return root for empty URI, otherwise return with leading slash
        return $uri === '' ? '/' : '/' . $uri;
    }
    
    /**
     * Get the current request URI
     */
    public function getRequestUri(): string
    {
        // Get the request URI from server
        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        
        // Remove the script name from URI if present (for subdirectory installations)
        $scriptName = $_SERVER['SCRIPT_NAME'] ?? '';
        if ($scriptName !== '' && strpos($uri, $scriptName) === 0) {
            $uri = substr($uri, strlen(dirname($scriptName)));
            if ($uri === '') {
                $uri = '/';
            }
        }
        
        return $this->normalizeUri($uri);
    }
    
    /**
     * Match a URI to a route
     * 
     * @return array|null Route configuration or null if not found
     */
    public function match(string $uri): ?array
    {
        if (!isset($this->routes[$uri])) {
            return null;
        }
        
        $route = $this->routes[$uri];
        
        // Check if this is a controller route
        if (is_array($route) && isset($route['controller']) && isset($route['action'])) {
            return [
                'type' => 'controller',
                'controller' => $route['controller'],
                'action' => $route['action'],
            ];
        }
        
        // Otherwise, it's a template route
        return [
            'type' => 'template',
            'template' => $route,
            'uri' => $uri,
        ];
    }
    
    /**
     * Handle 404 Not Found
     */
    public function handle404(): void
    {
        http_response_code(404);
        header('Content-Type: text/html; charset=utf-8');
        
        echo '<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>404 - Page Not Found</title>
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            margin: 0;
            background-color: #f5f5f5;
        }
        .container {
            text-align: center;
            padding: 2rem;
        }
        h1 {
            font-size: 4rem;
            margin: 0;
            color: #333;
        }
        p {
            font-size: 1.25rem;
            color: #666;
            margin: 1rem 0;
        }
        a {
            color: #f58025;
            text-decoration: none;
        }
        a:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>404</h1>
        <p>Page Not Found</p>
        <p><a href="/">Return to Home</a></p>
    </div>
</body>
</html>';
        exit;
    }
}
