#!/usr/bin/env php
<?php
/**
 * Please Console Command Runner
 * 
 * Usage: php please <command> [options]
 * 
 * This file bootstraps the entire application before running commands,
 * similar to how Craft CMS bootstraps its console application.
 */

// Define the base directory (project root)
// This must be done before bootstrap.php since it checks for BASE_DIR
// please.php is in app/console/, so we need to go up 2 levels to get to project root
define('BASE_DIR', dirname(__DIR__, 2));

// Bootstrap the entire application
// This loads Composer, environment variables, Twig, and all other services
require_once dirname(__DIR__) . '/bootstrap.php';

use StaticSite\Console\CommandRegistry;

// Get command name from arguments
$commandName = $argv[1] ?? null;
$args = array_slice($argv, 2);

if (!$commandName) {
    echo "Please - Harvest Media Console\n\n";
    echo "Usage: php please <command> [options]\n\n";
    echo "Available commands:\n";
    
    $registry = new CommandRegistry();
    $commands = $registry->getCommands();
    
    if (empty($commands)) {
        echo "  No commands registered.\n";
        exit(0);
    }
    
    foreach ($commands as $name => $class) {
        $command = new $class();
        $description = method_exists($command, 'getDescription') ? $command->getDescription() : '';
        printf("  %-25s %s\n", $name, $description);
    }
    
    echo "\n";
    exit(0);
}

// Execute command
try {
    $registry = new CommandRegistry();
    $command = $registry->getCommand($commandName);
    
    if (!$command) {
        echo "Unknown command: {$commandName}\n";
        echo "Run 'php please' to see available commands.\n";
        exit(1);
    }
    
    // Run the command with access to the bootstrapped application
    $exitCode = $command->run($args);
    
    exit($exitCode ?? 0);
} catch (\Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
    $appDebug = $_ENV['APP_DEBUG'] ?? getenv('APP_DEBUG') ?? 'false';
    if ($appDebug === 'true') {
        echo "\nStack trace:\n";
        echo $e->getTraceAsString() . "\n";
    }
    exit(1);
}

