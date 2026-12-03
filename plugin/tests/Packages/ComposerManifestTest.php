<?php

declare(strict_types=1);

namespace Rwsite\ComposerManager\Tests\Packages;

use PHPUnit\Framework\TestCase;
use Rwsite\ComposerManager\Packages\ComposerManifest;

final class ComposerManifestTest extends TestCase
{
    public function test_it_reads_only_direct_composer_requirements(): void
    {
        self::assertSame(
            ['php', 'psr/log', 'wpackagist-plugin/classic-editor', 'wpackagist-theme/example'],
            ComposerManifest::directPackagesFromJson(json_encode([
                'require'      => ['php' => '^8.3', 'psr/log' => '^3.0'],
                'require-dev'  => ['wpackagist-plugin/classic-editor' => '*', 'wpackagist-theme/example' => '*'],
                'repositories' => [['type' => 'vcs', 'url' => 'https://github.com/x/y']],
            ], JSON_THROW_ON_ERROR)),
        );
    }

    public function test_it_returns_no_packages_for_invalid_or_missing_manifest(): void
    {
        self::assertSame([], ComposerManifest::directPackagesFromJson('{invalid'));
        self::assertSame([], ComposerManifest::directPackagesFromJson('{}'));
    }
}
