<?php
/**
 * StaticSite Framework Bootstrap
 * 
 * Initializes the framework dependencies
 */

// Framework version
define('STATICSITE_VERSION', '1.0.0');

// Define the base directory if not already defined
if (!defined('BASE_DIR')) {
    define('BASE_DIR', dirname(__DIR__));
}

// Load Composer autoloader
$autoloader = BASE_DIR . '/vendor/autoload.php';
if (!file_exists($autoloader)) {
    die('Composer autoloader not found. Please run: composer install');
}
require_once $autoloader;

// Load environment variables from .env file
if (class_exists('Dotenv\Dotenv')) {
    $dotenvFile = BASE_DIR . '/.env';
    if (file_exists($dotenvFile)) {
        $dotenv = Dotenv\Dotenv::createImmutable(BASE_DIR);
        $dotenv->load();
    }
}

// Mark Twig as available if the class exists
if (class_exists('Twig\Environment')) {
    if (!defined('TWIG_AVAILABLE')) {
        define('TWIG_AVAILABLE', true);
    }
}
