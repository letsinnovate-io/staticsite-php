<?php
namespace StaticSite\Console\Commands;

class CacheClearCommand extends Command
{
    public function getDescription() { return 'Clear all caches'; }
    
    public function run(array $args) {
        $this->writeln('Clearing all caches...');
        $this->clearTwigCache();
        $this->success('All caches cleared successfully!');
        return 0;
    }
    
    private function clearTwigCache() {
        $twigCacheDir = BASE_DIR . '/app/cache/twig';
        if (!is_dir($twigCacheDir)) {
            $this->info('  Twig cache: directory does not exist.');
            return;
        }
        $files = array_diff(scandir($twigCacheDir), ['.', '..']);
        if (empty($files)) {
            $this->info('  Twig cache: already empty.');
            return;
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
        $this->success("  Twig cache: {$deleted} item(s) deleted.");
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
