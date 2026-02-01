<?php
/**
 * Filesystem Helper
 * 
 * Helper functions for building file URLs from the filesystem configuration
 */

namespace StaticSite\Helpers;

class FilesystemHelper
{
    /**
     * Get the filesystem configuration
     * 
     * @return array
     */
    public static function getConfig()
    {
        static $config = null;
        
        if ($config === null) {
            $configDir = defined('CONFIG_DIR') ? CONFIG_DIR : (defined('BASE_DIR') ? BASE_DIR . '/config' : dirname(__DIR__, 3) . '/config');
            $configFile = $configDir . '/filesystem.php';
            if (file_exists($configFile)) {
                $config = require $configFile;
            } else {
                // Fallback to default Linode config
                $config = [
                    'base_url' => 'https://harvestmedia.us-east-1.linodeobjects.com',
                    'is_absolute_url' => true,
                    'local_paths' => [
                        '/images/',
                        '/css/',
                        '/js/',
                    ],
                ];
            }
        }
        
        return $config;
    }
    
    /**
     * Build a full URL from a relative path
     * 
     * @param string $path Relative path (e.g., '/caseStudies/image.jpg' or 'caseStudies/image.jpg')
     * @return string Full URL
     */
    public static function url($path)
    {
        $config = self::getConfig();
        $baseUrl = rtrim($config['base_url'], '/');
        
        // Ensure path starts with /
        $path = '/' . ltrim($path, '/');
        
        return $baseUrl . $path;
    }
    
    /**
     * Process an array recursively, replacing relative paths with full URLs
     * Looks for common keys that contain file paths
     * 
     * @param array $data The data array to process
     * @param array $keysToProcess Keys that should be processed (e.g., 'image', 'logo', 'src', 'srcset')
     * @return array Processed array
     */
    public static function processArray($data, $keysToProcess = ['image', 'logo', 'src', 'srcset', 'background_image'])
    {
        if (!is_array($data)) {
            return $data;
        }
        
        $processed = [];
        
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                // Always process nested arrays recursively
                $processed[$key] = self::processArray($value, $keysToProcess);
            } elseif (is_string($value)) {
                // Check if this key should be processed
                $shouldProcess = false;
                $isSrcset = false;
                
                // Sort keys by length (longest first) to avoid 'src' matching 'srcset'
                $sortedKeys = $keysToProcess;
                usort($sortedKeys, function($a, $b) {
                    return strlen($b) - strlen($a);
                });
                
                foreach ($sortedKeys as $processKey) {
                    // Check for exact match first
                    if ($key === $processKey) {
                        $shouldProcess = true;
                        if ($processKey === 'srcset') {
                            $isSrcset = true;
                        }
                        break;
                    }
                    // Check for substring match (key contains processKey)
                    if (strpos($key, $processKey) !== false) {
                        $shouldProcess = true;
                        if ($processKey === 'srcset') {
                            $isSrcset = true;
                        }
                        break;
                    }
                }
                
                if ($shouldProcess) {
                    // Special handling for srcset (contains multiple URLs)
                    if ($isSrcset) {
                        $processed[$key] = self::processSrcset($value);
                    } elseif (self::isRelativePath($value)) {
                        // Check if this is a local path that should not be converted
                        if (self::isLocalPath($value)) {
                            // Keep local paths as-is
                            $processed[$key] = $value;
                        } else {
                            // Replace relative paths with full URLs
                            $processed[$key] = self::url($value);
                        }
                    } else {
                        $processed[$key] = $value;
                    }
                } else {
                    $processed[$key] = $value;
                }
            } else {
                $processed[$key] = $value;
            }
        }
        
        return $processed;
    }
    
    /**
     * Check if a string is a relative path (not a full URL)
     * 
     * @param string $path
     * @return bool
     */
    private static function isRelativePath($path)
    {
        // If it starts with http:// or https://, it's already a full URL
        if (preg_match('/^https?:\/\//', $path)) {
            return false;
        }
        
        // If it starts with /, it's a relative path
        return strpos($path, '/') === 0 || !preg_match('/^[a-zA-Z0-9]+:\/\//', $path);
    }
    
    /**
     * Check if a path should remain local (not converted to object storage URL)
     * 
     * @param string $path
     * @return bool
     */
    private static function isLocalPath($path)
    {
        $config = self::getConfig();
        $localPaths = $config['local_paths'] ?? [];
        
        if (empty($localPaths)) {
            return false;
        }
        
        foreach ($localPaths as $localPath) {
            // Check if the path starts with this local path prefix
            if (strpos($path, $localPath) === 0) {
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Process srcset string (e.g., "image.jpg 640w, image2.jpg 1024w")
     * 
     * @param string $srcset
     * @return string Processed srcset with full URLs
     */
    public static function processSrcset($srcset)
    {
        if (empty($srcset)) {
            return $srcset;
        }
        
        // Split by comma and process each part
        $parts = explode(',', $srcset);
        $processedParts = [];
        
        foreach ($parts as $part) {
            $part = trim($part);
            // Split by space to separate URL from width descriptor
            $urlParts = preg_split('/\s+/', $part, 2);
            
            if (count($urlParts) === 2) {
                $url = trim($urlParts[0]);
                $descriptor = trim($urlParts[1]);
                
                // Process URL if it's relative and not a local path
                if (self::isRelativePath($url) && !self::isLocalPath($url)) {
                    $url = self::url($url);
                }
                
                $processedParts[] = $url . ' ' . $descriptor;
            } else {
                // No descriptor, just process the URL
                $url = trim($part);
                if (self::isRelativePath($url) && !self::isLocalPath($url)) {
                    $url = self::url($url);
                }
                $processedParts[] = $url;
            }
        }
        
        return implode(', ', $processedParts);
    }
}

