<?php

declare(strict_types=1);

namespace Rwsite\ComposerWpEngine\Migration;

final readonly class MigrationPlanner
{
    /** @var list<string> */
    private const MUTABLE_PATHS = [
        'index.php',
        'wp-config.php',
        'composer.json',
        'composer.lock',
        'wp',
        'vendor',
    ];

    public function plan(string $siteRoot): MigrationPlan
    {
        $root = realpath($siteRoot);

        if ($root === false || ! is_dir($root)) {
            throw new \InvalidArgumentException('Site root must be an existing directory.');
        }

        if (is_file($root . '/wp/wp-settings.php')) {
            return new MigrationPlan(
                MigrationStatus::ALREADY_MIGRATED,
                [],
                'WordPress core is already installed in wp/.',
            );
        }

        $legacyCoreFiles = [
            'index.php',
            'wp-config.php',
            'wp-settings.php',
            'wp-admin/index.php',
            'wp-includes/version.php',
        ];

        foreach ($legacyCoreFiles as $relativePath) {
            if (! is_file($root . '/' . $relativePath)) {
                return new MigrationPlan(
                    MigrationStatus::UNSUPPORTED,
                    [],
                    'The root does not match a supported standard WordPress installation.',
                );
            }
        }

        if (file_exists($root . '/wp')) {
            return new MigrationPlan(
                MigrationStatus::UNSUPPORTED,
                [],
                'The wp/ destination already exists but is not a complete WordPress core.',
            );
        }

        return new MigrationPlan(
            MigrationStatus::READY,
            self::MUTABLE_PATHS,
            'The standard WordPress layout is recognized. wp-content/ is excluded from all migration operations.',
        );
    }
}
