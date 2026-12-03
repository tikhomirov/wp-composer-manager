<?php
/**
 * Plugin Name: Composer WordPress Manager
 * Description: Search and manage Composer, GitHub, and WPackagist packages.
 * Version: 0.1.0
 * Requires at least: 6.6
 * Tested up to: 7.1
 * Requires PHP: 8.3
 * Text Domain: wp-composer-manager
 */

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

spl_autoload_register(static function (string $class): void {
    $prefixes = [
        'Rwsite\\ComposerManager\\' => __DIR__ . '/src/',
        'Rwsite\\ComposerWpEngine\\' => __DIR__ . '/engine/src/',
    ];

    foreach ($prefixes as $prefix => $baseDirectory) {
        if (! str_starts_with($class, $prefix)) {
            continue;
        }

        $relativeClass = substr($class, strlen($prefix));
        $file = $baseDirectory . str_replace('\\', '/', $relativeClass) . '.php';

        if (is_file($file)) {
            require_once $file;
        }

        return;
    }
});

add_action('plugins_loaded', static function (): void {
    (new \Rwsite\ComposerManager\Plugin())->boot();
}, 10);
