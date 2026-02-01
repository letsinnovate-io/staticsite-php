<?php
namespace StaticSite\Console\Commands;

abstract class Command
{
    abstract public function run(array $args);
    abstract public function getDescription();
    
    protected function getTwig() {
        if (defined('TWIG_AVAILABLE')) {
            $configDir = defined('CONFIG_DIR') ? CONFIG_DIR : (defined('BASE_DIR') ? BASE_DIR . '/config' : dirname(__DIR__, 3) . '/config');
            $twigConfigFile = $configDir . '/twig.php';
            if (file_exists($twigConfigFile)) {
                return require $twigConfigFile;
            }
        }
        return null;
    }
    
    protected function env($key, $default = null) {
        return $_ENV[$key] ?? getenv($key) ?? $default;
    }
    
    protected function writeln($message = '') { echo $message . "\n"; }
    protected function error($message) { echo "\033[31m" . $message . "\033[0m\n"; }
    protected function success($message) { echo "\033[32m" . $message . "\033[0m\n"; }
    protected function info($message) { echo "\033[36m" . $message . "\033[0m\n"; }
    protected function warning($message) { echo "\033[33m" . $message . "\033[0m\n"; }
}
