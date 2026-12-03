<?php

declare(strict_types=1);

namespace Rwsite\ComposerWpEngine\Tests;

use PHPUnit\Framework\TestCase;
use Rwsite\ComposerWpEngine\Packages\OperationJournal;

final class OperationJournalTest extends TestCase
{
    private string $siteRoot;

    protected function setUp(): void
    {
        $this->siteRoot = sys_get_temp_dir() . '/rwsite-operation-journal-' . bin2hex(random_bytes(6));
        mkdir($this->siteRoot . '/vendor/sample', 0770, true);
        mkdir($this->siteRoot . '/wp-content/uploads/2026', 0770, true);
        file_put_contents($this->siteRoot . '/composer.json', '{"name":"old/site"}');
        file_put_contents($this->siteRoot . '/composer.lock', '{"packages":[]}');
        file_put_contents($this->siteRoot . '/vendor/sample/lib.php', 'old vendor');
        file_put_contents($this->siteRoot . '/wp-content/uploads/2026/photo.jpg', 'keep uploads');
    }

    protected function tearDown(): void
    {
        $this->removeTree($this->siteRoot);
    }

    public function test_it_restores_composer_files_vendor_and_only_the_selected_package_after_failure(): void
    {
        $journal = OperationJournal::begin($this->siteRoot, 'wp-content/plugins/classic-editor');
        file_put_contents($this->siteRoot . '/composer.json', '{"name":"broken/site"}');
        file_put_contents($this->siteRoot . '/composer.lock', '{"packages":["new"]}');
        file_put_contents($this->siteRoot . '/vendor/sample/lib.php', 'new vendor');
        mkdir($this->siteRoot . '/wp-content/plugins/classic-editor', 0770, true);
        file_put_contents($this->siteRoot . '/wp-content/plugins/classic-editor/plugin.php', 'partial install');

        $journal->rollback();

        self::assertSame('{"name":"old/site"}', file_get_contents($this->siteRoot . '/composer.json'));
        self::assertSame('{"packages":[]}', file_get_contents($this->siteRoot . '/composer.lock'));
        self::assertSame('old vendor', file_get_contents($this->siteRoot . '/vendor/sample/lib.php'));
        self::assertDirectoryDoesNotExist($this->siteRoot . '/wp-content/plugins/classic-editor');
        self::assertSame('keep uploads', file_get_contents($this->siteRoot . '/wp-content/uploads/2026/photo.jpg'));
    }

    public function test_it_refuses_to_use_uploads_as_a_package_rollback_target(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        OperationJournal::begin($this->siteRoot, 'wp-content/uploads/2026');
    }

    private function removeTree(string $root): void
    {
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($root);
    }
}
