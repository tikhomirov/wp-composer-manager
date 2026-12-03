<?php

declare(strict_types=1);

namespace Rwsite\ComposerWpEngine\Tests;

use PHPUnit\Framework\TestCase;
use Rwsite\ComposerWpEngine\Packages\ComposerClient;
use Rwsite\ComposerWpEngine\Packages\ComposerProject;
use Rwsite\ComposerWpEngine\Packages\PackageOperation;
use Rwsite\ComposerWpEngine\Process\ProcessResult;
use Rwsite\ComposerWpEngine\Process\ProcessRunner;

final class PackageOperationTest extends TestCase
{
    private string $siteRoot;

    protected function setUp(): void
    {
        $this->siteRoot = sys_get_temp_dir() . '/rwsite-package-operation-' . bin2hex(random_bytes(6));
        mkdir($this->siteRoot, 0770, true);
        file_put_contents($this->siteRoot . '/composer.json', json_encode([
            'name'         => 'example/site',
            'require'      => ['php' => '^8.3'],
            'repositories' => [],
        ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        file_put_contents($this->siteRoot . '/composer.lock', '{"packages":[]}');
    }

    protected function tearDown(): void
    {
        $this->removeTree($this->siteRoot);
    }

    public function test_solver_plan_uses_a_temporary_manifest_and_leaves_the_site_unchanged(): void
    {
        $runner = new OperationFakeRunner(new ProcessResult(0, 'No dependency conflicts', ''));
        $operation = $this->operation($runner);

        $result = $operation->plan(
            $this->siteRoot,
            'wpackagist-plugin',
            'wpackagist-plugin/classic-editor',
            '*',
            '',
        );

        self::assertSame(0, $result->exitCode);
        self::assertStringContainsString('rwcm-solver-', $runner->workingDirectory);
        self::assertSame([], json_decode((string) file_get_contents($this->siteRoot . '/composer.json'), true)['repositories']);
    }

    public function test_failed_install_restores_metadata_vendor_and_new_plugin_directory(): void
    {
        mkdir($this->siteRoot . '/vendor/old', 0770, true);
        mkdir($this->siteRoot . '/wp-content/uploads', 0770, true);
        file_put_contents($this->siteRoot . '/vendor/old/package.php', 'stable');
        file_put_contents($this->siteRoot . '/wp-content/uploads/sentinel.jpg', 'keep');
        $runner = new OperationFakeRunner(new ProcessResult(1, '', 'Composer installation failed.'));
        $runner->onActual = function (string $root): void {
            file_put_contents($root . '/composer.lock', '{"packages":["partial"]}');
            file_put_contents($root . '/vendor/old/package.php', 'partial update');
            mkdir($root . '/wp-content/plugins/classic-editor', 0770, true);
            file_put_contents($root . '/wp-content/plugins/classic-editor/classic-editor.php', 'partial');
        };

        try {
            $this->operation($runner)->install(
                $this->siteRoot,
                'wpackagist-plugin',
                'wpackagist-plugin/classic-editor',
                '*',
                '',
            );
            self::fail('Failed Composer install should throw.');
        } catch (\RuntimeException) {
            self::assertSame('{"packages":[]}', file_get_contents($this->siteRoot . '/composer.lock'));
            self::assertSame('stable', file_get_contents($this->siteRoot . '/vendor/old/package.php'));
            self::assertDirectoryDoesNotExist($this->siteRoot . '/wp-content/plugins/classic-editor');
            self::assertSame('keep', file_get_contents($this->siteRoot . '/wp-content/uploads/sentinel.jpg'));
        }
    }

    public function test_it_refuses_to_replace_an_unowned_existing_plugin_directory(): void
    {
        mkdir($this->siteRoot . '/wp-content/plugins/classic-editor', 0770, true);
        file_put_contents($this->siteRoot . '/wp-content/plugins/classic-editor/local.php', 'local');
        $runner = new OperationFakeRunner(new ProcessResult(0, '', ''));

        $this->expectException(\RuntimeException::class);
        $this->operation($runner)->install(
            $this->siteRoot,
            'wpackagist-plugin',
            'wpackagist-plugin/classic-editor',
            '*',
            '',
        );
    }

    public function test_it_requires_a_direct_dependency_before_updating(): void
    {
        $runner = new OperationFakeRunner(new ProcessResult(0, '', ''));

        $this->expectException(\RuntimeException::class);
        $this->operation($runner)->update($this->siteRoot, 'psr/log');
    }

    public function test_it_solver_checks_a_direct_dependency_before_running_update(): void
    {
        $manifest = json_decode((string) file_get_contents($this->siteRoot . '/composer.json'), true);
        $manifest['require']['psr/log'] = '^3.0';
        file_put_contents($this->siteRoot . '/composer.json', json_encode($manifest, JSON_THROW_ON_ERROR));
        $runner = new OperationFakeRunner(new ProcessResult(0, 'No changes', ''));
        $operation = $this->operation($runner);

        $result = $operation->update($this->siteRoot, 'psr/log');

        self::assertSame(0, $result->exitCode);
        self::assertContains('update', $runner->command);
        self::assertContains('psr/log', $runner->command);
        self::assertNotContains('--dry-run', $runner->command);
    }

    private function operation(OperationFakeRunner $runner): PackageOperation
    {
        return new PackageOperation(new ComposerClient($runner, ['composer']), new ComposerProject());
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

final class OperationFakeRunner implements ProcessRunner
{
    /** @var list<string> */
    public array $command = [];

    public string $workingDirectory = '';

    /** @var (callable(string): void)|null */
    public $onActual = null;

    public function __construct(private readonly ProcessResult $result) {}

    public function run(array $command, string $workingDirectory, int $timeoutSeconds = 120): ProcessResult
    {
        $this->command = $command;
        $this->workingDirectory = $workingDirectory;

        if (! in_array('--dry-run', $command, true) && is_callable($this->onActual)) {
            ($this->onActual)($workingDirectory);
        }

        return $this->result;
    }
}
