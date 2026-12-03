<?php

declare(strict_types=1);

namespace Rwsite\ComposerWpEngine\Tests;

use PHPUnit\Framework\TestCase;
use Rwsite\ComposerWpEngine\Packages\ComposerClient;
use Rwsite\ComposerWpEngine\Process\ProcessResult;
use Rwsite\ComposerWpEngine\Process\ProcessRunner;

final class ComposerClientTest extends TestCase
{
    public function test_it_runs_a_dry_solver_pass_without_scripts_or_plugins(): void
    {
        $runner = new FakeProcessRunner(new ProcessResult(0, 'No changes', ''));
        $client = new ComposerClient($runner, ['composer']);

        $result = $client->requirePackage('/site', 'psr/log', '^3.0', true);

        self::assertSame(0, $result->exitCode);
        self::assertSame('/site', $runner->workingDirectory);
        self::assertContains('--dry-run', $runner->command);
        self::assertContains('--no-scripts', $runner->command);
        self::assertContains('--no-plugins', $runner->command);
        self::assertContains('psr/log:^3.0', $runner->command);
    }

    public function test_it_rejects_unsafe_package_names_and_constraints_before_process_launch(): void
    {
        $runner = new FakeProcessRunner(new ProcessResult(0, '', ''));
        $client = new ComposerClient($runner, ['composer']);

        try {
            $client->requirePackage('/site', '../wp-content/uploads', '*', true);
            self::fail('Unsafe package name should have been rejected.');
        } catch (\RuntimeException) {
            self::assertSame([], $runner->command);
        }

        $this->expectException(\InvalidArgumentException::class);
        $client->requirePackage('/site', 'psr/log', '1.0; touch nope', true);
    }

    public function test_it_reports_composer_solver_failures_without_hiding_diagnostics(): void
    {
        $runner = new FakeProcessRunner(new ProcessResult(2, '', 'Your requirements could not be resolved.'));
        $result = (new ComposerClient($runner, ['composer']))->requirePackage('/site', 'psr/log', '^99.0', true);

        self::assertSame(2, $result->exitCode);
        self::assertStringContainsString('could not be resolved', $result->stderr);
    }

    public function test_it_runs_a_targeted_update_plan_without_plugins_or_scripts(): void
    {
        $runner = new FakeProcessRunner(new ProcessResult(0, 'No changes', ''));
        $client = new ComposerClient($runner, ['composer']);

        $client->updatePackage('/site', 'psr/log', true);

        self::assertContains('update', $runner->command);
        self::assertContains('psr/log', $runner->command);
        self::assertContains('--dry-run', $runner->command);
        self::assertContains('--no-plugins', $runner->command);
        self::assertContains('--no-scripts', $runner->command);
    }
}

final class FakeProcessRunner implements ProcessRunner
{
    /** @var list<string> */
    public array $command = [];

    public string $workingDirectory = '';

    public function __construct(private readonly ProcessResult $result) {}

    public function run(array $command, string $workingDirectory, int $timeoutSeconds = 120): ProcessResult
    {
        $this->command = $command;
        $this->workingDirectory = $workingDirectory;

        return $this->result;
    }
}
