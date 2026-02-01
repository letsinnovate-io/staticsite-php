<?php
/**
 * Twig Helper
 * 
 * Helper functions for working with Twig templates
 */

namespace StaticSite\Helpers;

use Twig\Environment;

class TwigHelper
{
    /**
     * Get the Twig instance
     * 
     * @return Environment|null
     */
    public static function getTwig()
    {
        static $twig = null;
        
        if ($twig === null && class_exists('Twig\Environment')) {
            $configDir = defined('CONFIG_DIR') ? CONFIG_DIR : (defined('BASE_DIR') ? BASE_DIR . '/config' : dirname(__DIR__, 3) . '/config');
            $twigConfigFile = $configDir . '/twig.php';
            if (file_exists($twigConfigFile)) {
                $twig = require $twigConfigFile;
            }
        }
        
        return $twig;
    }
    
    /**
     * Render a Twig template
     * 
     * @param string $template Template path relative to templates directory
     * @param array $context Variables to pass to the template
     * @return string Rendered HTML
     * @throws \Exception If Twig is not available or template not found
     */
    public static function render($template, array $context = [])
    {
        $twig = self::getTwig();
        
        if ($twig === null) {
            throw new \Exception('Twig is not available. Make sure Twig is installed via Composer.');
        }
        
        // Ensure template has .twig extension
        if (substr($template, -5) !== '.twig') {
            $template .= '.twig';
        }
        
        return $twig->render($template, $context);
    }
    
    /**
     * Check if Twig is available
     * 
     * @return bool
     */
    public static function isAvailable()
    {
        return self::getTwig() !== null;
    }
}

