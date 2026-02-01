<?php
/**
 * Twig Environment Variable Extension
 * 
 * Provides a Twig function to access environment variables
 */

namespace StaticSite\Helpers;

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

class TwigEnvExtension extends AbstractExtension
{
    /**
     * Returns a list of functions to add to the existing list.
     *
     * @return array An array of functions
     */
    public function getFunctions()
    {
        return [
            new TwigFunction('env', [$this, 'getEnv']),
        ];
    }
    
    /**
     * Get an environment variable
     * 
     * @param string $key The environment variable key
     * @param mixed $default Default value if the key doesn't exist
     * @return mixed The environment variable value or default
     */
    public function getEnv($key, $default = null)
    {
        return $_ENV[$key] ?? getenv($key) ?? $default;
    }
}

