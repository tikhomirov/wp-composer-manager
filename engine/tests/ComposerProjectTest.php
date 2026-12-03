<?php

declare(strict_types=1);

namespace Rwsite\ComposerWpEngine\Tests;

use PHPUnit\Framework\TestCase;
use Rwsite\ComposerWpEngine\Packages\ComposerProject;

final class ComposerProjectTest extends TestCase
{
    private string $siteRoot;

    protected function setUp(): void
    {
        $this->siteRoot = sys_get_temp_dir() . '/rwsite-composer-project-' . bin2hex(random_bytes(6));
        mkdir($this->siteRoot, 0770, true);
        file_put_contents($this->siteRoot . '/composer.json', json_encode([
            'name'         => 'example/site',
            'require'      => ['php' => '^8.3'],
            'repositories' => [],
        ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    }

    protected function tearDown(): void
    {
        $this->removeTree($this->siteRoot);
    }

    public function test_it_adds_wpackagist_repository_to_an_isolated_solver_copy(): void
    {
        $project = new ComposerProject();
        $workspace = $project->createSolverWorkspace($this->siteRoot, 'wpackagist-plugin', '');

        try {
            $data = json_decode((string) file_get_contents($workspace . '/composer.json'), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame('https://wpackagist.org', $data['repositories'][0]['url']);
            self::assertSame('composer', $data['repositories'][0]['type']);
            self::assertSame('[]', json_encode(json_decode((string) file_get_contents($this->siteRoot . '/composer.json'), true)['repositories']));
        } finally {
            $project->removeSolverWorkspace($workspace);
        }
    }

    public function test_it_adds_only_canonical_github_vcs_urls(): void
    {
        $project = new ComposerProject();
        $workspace = $project->createSolverWorkspace(
            $this->siteRoot,
            'github',
            'https://github.com/vendor/package.git',
        );

        try {
            $data = json_decode((string) file_get_contents($workspace . '/composer.json'), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame('vcs', $data['repositories'][0]['type']);
            self::assertSame('https://github.com/vendor/package.git', $data['repositories'][0]['url']);
        } finally {
            $project->removeSolverWorkspace($workspace);
        }
    }

    private function removeTree(string $root): void
    {
        if (! is_dir($root)) {
            return;
        }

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
