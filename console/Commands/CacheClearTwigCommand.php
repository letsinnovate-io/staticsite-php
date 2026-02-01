<?php
namespace StaticSite\Console\Commands;

class CacheClearTwigCommand extends Command
{
    public function getDescription() { return 'Clear Twig template cache'; }
    
    public function run(array $args) {
        $this->writeln('Clearing Twig cache...');
        $twigCacheDir = BASE_DIR . '/app/cache/twig';
        if (!is_dir($twigCacheDir)) {
            $this->info('Twig cache directory does not exist.');
            return 0;
        }
        $files = array_diff(scandir($twigCacheDir), ['.', '..']);
        if (empty($files)) {
            $this->info('Twig cache is already empty.');
            return 0;
        }
        $deleted = 0;
        foreach ($files as $file) {
            $path = $twigCacheDir . '/' . $file;
            if (is_dir($path)) {
                if ($this->deleteDirectory($path)) $deleted++;
            } else {
                if (unlink($path)) $deleted++;
            }
        }
        $this->success("Cleared Twig cache: {$deleted} item(s) deleted.");
        return 0;
    }
    
    private function deleteDirectory($dir) {
        if (!is_dir($dir)) return false;
        $files = array_diff(scandir($dir), ['.', '..']);
        foreach ($files as $file) {
            $path = $dir . '/' . $file;
            is_dir($path) ? $this->deleteDirectory($path) : unlink($path);
        }
        return rmdir($dir);
    }
}
