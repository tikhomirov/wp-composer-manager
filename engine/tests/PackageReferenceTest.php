<?php

declare(strict_types=1);

namespace Rwsite\ComposerWpEngine\Tests;

use PHPUnit\Framework\TestCase;
use Rwsite\ComposerWpEngine\Packages\PackageReference;
use Rwsite\ComposerWpEngine\Packages\PackageSource;

final class PackageReferenceTest extends TestCase
{
    public function test_it_accepts_packagist_package_names(): void
    {
        $reference = PackageReference::packagist('psr/log');

        self::assertSame(PackageSource::PACKAGIST, $reference->source);
        self::assertSame('psr/log', $reference->identifier);
    }

    public function test_it_accepts_only_github_vcs_urls_for_github_packages(): void
    {
        $reference = PackageReference::github('https://github.com/vendor/package.git');

        self::assertSame(PackageSource::GITHUB, $reference->source);
        self::assertSame('https://github.com/vendor/package.git', $reference->identifier);

        $this->expectException(\InvalidArgumentException::class);
        PackageReference::github('https://example.com/vendor/package.git');
    }

    public function test_it_accepts_wpackagist_plugin_or_theme_slugs(): void
    {
        $plugin = PackageReference::wordpressPlugin('classic-editor');
        $theme = PackageReference::wordpressTheme('twentytwentyfive');

        self::assertSame(PackageSource::WPACKAGIST_PLUGIN, $plugin->source);
        self::assertSame(PackageSource::WPACKAGIST_THEME, $theme->source);
    }

    public function test_it_rejects_invalid_identifiers(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        PackageReference::packagist('../wp-content/plugins/unknown');
    }
}
