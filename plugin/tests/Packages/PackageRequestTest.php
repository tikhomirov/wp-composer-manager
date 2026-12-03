<?php

declare(strict_types=1);

namespace Rwsite\ComposerManager\Tests\Packages;

use PHPUnit\Framework\TestCase;
use Rwsite\ComposerManager\Packages\PackageRequest;

final class PackageRequestTest extends TestCase
{
    public function test_it_maps_general_composer_search_to_packagist_operation(): void
    {
        $request = PackageRequest::fromAdmin('composer', 'monolog/monolog', '*');

        self::assertSame('packagist', $request['source']);
        self::assertSame('monolog/monolog', $request['package_name']);
    }

    public function test_it_maps_wordpress_plugin_search_to_wpackagist_package(): void
    {
        $request = PackageRequest::fromAdmin('wordpress', 'wpackagist-plugin/classic-editor', '^1.0', '');

        self::assertSame('wpackagist-plugin', $request['source']);
        self::assertSame('wpackagist-plugin/classic-editor', $request['package_name']);
    }

    public function test_it_requires_a_composer_name_for_github_repository(): void
    {
        $request = PackageRequest::fromAdmin('github', 'owner/package', '*', 'https://github.com/owner/repo');

        self::assertSame('github', $request['source']);
        self::assertSame('https://github.com/owner/repo', $request['repository_url']);
    }

    public function test_it_rejects_unsupported_or_malformed_admin_sources(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        PackageRequest::fromAdmin('wordpress', 'vendor/injected', '*');
    }
}
