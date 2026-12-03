<?php

declare(strict_types=1);

namespace Rwsite\ComposerWpEngine\Tests;

use PHPUnit\Framework\TestCase;
use Rwsite\ComposerWpEngine\Migration\MigrationPlanner;
use Rwsite\ComposerWpEngine\Migration\MigrationStatus;

final class MigrationPlannerTest extends TestCase
{
    private string $siteRoot;

    protected function setUp(): void
    {
        $this->siteRoot = sys_get_temp_dir() . '/rwsite-composer-manager-' . bin2hex(random_bytes(6));
        mkdir($this->siteRoot, 0770, true);
    }

    protected function tearDown(): void
    {
        $paths = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->siteRoot, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($paths as $path) {
            $path->isDir() ? rmdir($path->getPathname()) : unlink($path->getPathname());
        }

        rmdir($this->siteRoot);
    }

    public function test_it_reports_an_existing_composer_layout_without_planning_content_changes(): void
    {
        mkdir($this->siteRoot . '/wp', 0770, true);
        file_put_contents($this->siteRoot . '/wp/wp-settings.php', '<?php');

        $plan = (new MigrationPlanner())->plan($this->siteRoot);

        self::assertSame(MigrationStatus::ALREADY_MIGRATED, $plan->status);
        self::assertSame([], $plan->mutations);
    }

    public function test_it_builds_a_legacy_migration_plan_only_for_wordpress_core_paths(): void
    {
        mkdir($this->siteRoot . '/wp-admin', 0770, true);
        mkdir($this->siteRoot . '/wp-includes', 0770, true);
        file_put_contents($this->siteRoot . '/index.php', '<?php');
        file_put_contents($this->siteRoot . '/wp-admin/index.php', '<?php');
        file_put_contents($this->siteRoot . '/wp-includes/version.php', '<?php');
        file_put_contents($this->siteRoot . '/wp-settings.php', '<?php');
        file_put_contents($this->siteRoot . '/wp-config.php', '<?php');
        mkdir($this->siteRoot . '/wp-content/uploads/2026/12', 0770, true);
        file_put_contents($this->siteRoot . '/wp-content/uploads/2026/12/sentinel.jpg', 'must-not-be-read');

        $plan = (new MigrationPlanner())->plan($this->siteRoot);

        self::assertSame(MigrationStatus::READY, $plan->status);
        self::assertNotEmpty($plan->mutations);
        self::assertSame([], array_filter(
            $plan->mutations,
            static fn (string $path): bool => str_starts_with($path, 'wp-content'),
        ));
        self::assertSame('must-not-be-read', file_get_contents($this->siteRoot . '/wp-content/uploads/2026/12/sentinel.jpg'));
    }

    public function test_it_refuses_a_partial_or_ambiguous_wordpress_tree(): void
    {
        mkdir($this->siteRoot . '/wp-admin', 0770, true);
        file_put_contents($this->siteRoot . '/wp-admin/index.php', '<?php');

        $plan = (new MigrationPlanner())->plan($this->siteRoot);

        self::assertSame(MigrationStatus::UNSUPPORTED, $plan->status);
        self::assertNotSame('', $plan->message);
    }
}
