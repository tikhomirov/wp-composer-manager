<?php

declare(strict_types=1);

namespace Rwsite\ComposerWpEngine\Migration;

final readonly class MigrationScope
{
    /** @var list<string> */
    private const ROOT_FILES = [
        'index.php',
        'wp-config.php',
        'composer.json',
        'composer.lock',
    ];

    /**
     * Whether a relative path is within the migration's explicitly managed area.
     * wp-content is intentionally excluded from this policy.
     */
    public function allows(string $path): bool
    {
        if ($path === '' || str_contains($path, "\0") || str_starts_with($path, '/') || preg_match('/^[A-Za-z]:/', $path)) {
            return false;
        }

        $normalized = str_replace('\\', '/', $path);
        $segments = explode('/', $normalized);

        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return false;
            }
        }

        if (in_array($normalized, self::ROOT_FILES, true)) {
            return true;
        }

        foreach (['wp', 'vendor'] as $managedDirectory) {
            if ($normalized === $managedDirectory || str_starts_with($normalized, $managedDirectory . '/')) {
                return true;
            }
        }

        return false;
    }
}
