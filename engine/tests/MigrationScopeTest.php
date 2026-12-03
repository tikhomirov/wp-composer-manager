<?php

declare(strict_types=1);

namespace Rwsite\ComposerWpEngine\Tests;

use PHPUnit\Framework\TestCase;
use Rwsite\ComposerWpEngine\Migration\MigrationScope;

final class MigrationScopeTest extends TestCase
{
    public function test_it_allows_only_bootstrap_composer_vendor_and_wordpress_core_paths(): void
    {
        $scope = new MigrationScope();

        self::assertTrue($scope->allows('index.php'));
        self::assertTrue($scope->allows('wp-config.php'));
        self::assertTrue($scope->allows('composer.json'));
        self::assertTrue($scope->allows('composer.lock'));
        self::assertTrue($scope->allows('wp/wp-load.php'));
        self::assertTrue($scope->allows('vendor/autoload.php'));
    }

    public function test_it_never_allows_changes_under_wp_content(): void
    {
        $scope = new MigrationScope();

        self::assertFalse($scope->allows('wp-content'));
        self::assertFalse($scope->allows('wp-content/uploads/2026/12/photo.jpg'));
        self::assertFalse($scope->allows('wp-content/plugins/plugin.php'));
        self::assertFalse($scope->allows('wp-content/themes/theme/functions.php'));
        self::assertFalse($scope->allows('wp-content/mu-plugins/loader.php'));
    }

    public function test_it_rejects_path_traversal_and_absolute_paths(): void
    {
        $scope = new MigrationScope();

        self::assertFalse($scope->allows('../wp-content/uploads/photo.jpg'));
        self::assertFalse($scope->allows('wp/../../wp-content/uploads/photo.jpg'));
        self::assertFalse($scope->allows('/var/www/wp/index.php'));
        self::assertFalse($scope->allows('wp\\..\\wp-content\\uploads\\photo.jpg'));
    }
}
