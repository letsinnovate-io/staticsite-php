<?php
namespace StaticSite\Console;

class CommandRegistry
{
    private $commands = [];
    
    public function __construct()
    {
        $this->registerCommands();
    }
    
    private function registerCommands()
    {
        $this->commands = [
            'cache:clear' => \StaticSite\Console\Commands\CacheClearCommand::class,
            'cache:clear:twig' => \StaticSite\Console\Commands\CacheClearTwigCommand::class,
        ];
    }
    
    public function getCommand($name)
    {
        if (!isset($this->commands[$name])) {
            return null;
        }
        $class = $this->commands[$name];
        return new $class();
    }
    
    public function getCommands()
    {
        return $this->commands;
    }
}
