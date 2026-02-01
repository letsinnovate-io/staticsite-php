# StaticSite Framework

A lightweight PHP framework for building static-like marketing websites with dynamic capabilities.

## Directory Structure

```
app/
├── src/                    # Framework source code
│   ├── Application.php     # Main application class
│   ├── Router.php          # URL routing
│   ├── DataLoader.php      # Data loading and processing
│   ├── Controllers/        # Request controllers
│   └── Helpers/            # Helper classes
├── console/                # CLI commands
│   ├── please.php          # Command runner
│   ├── CommandRegistry.php # Command registry
│   └── Commands/           # Command implementations
├── cache/                  # Framework cache (auto-generated)
│   └── twig/              # Twig template cache
├── bootstrap.php           # Framework bootstrap
└── README.md              # This file
```

## Features

- **Twig Templating**: Full Twig support with custom extensions
- **Data-Driven**: Separate content from presentation using PHP config files
- **Flexible Routing**: Simple array-based routing configuration
- **CDN Support**: Built-in filesystem abstraction for object storage
- **Developer Friendly**: CLI commands, hot reload, and clear error messages

## Usage

### Basic Usage

```php
require_once 'app/bootstrap.php';

use StaticSite\Application;

$app = new Application([
    'base_dir' => __DIR__,
    'config_dir' => __DIR__ . '/config',
    'data_dir' => __DIR__ . '/data',
    'templates_dir' => __DIR__ . '/templates',
]);

$app->run();
```

### CLI Commands

```bash
# Clear all caches
php app/console/please.php cache:clear

# Clear Twig cache only
php app/console/please.php cache:clear:twig
```

## Configuration

The framework expects the following directories at the project root:

- `config/` - Configuration files (routes, site data, etc.)
- `data/` - Page-specific data files
- `templates/` - Twig templates
- `public/` - Web root with index.php

## Namespace

All framework classes use the `StaticSite` namespace:

- `StaticSite\Application`
- `StaticSite\Router`
- `StaticSite\DataLoader`
- `StaticSite\Controllers\*`
- `StaticSite\Helpers\*`
- `StaticSite\Console\*`

## Next Steps

This framework is designed to be extracted into a separate Composer package. Once extracted, projects will only need:

1. `composer.json` requiring the framework
2. `config/` directory with site-specific configuration
3. `data/` directory with page data
4. `templates/` directory with Twig templates
5. `public/index.php` bootstrapping the application

## Version

Current version: 1.0.0 (in-development)
