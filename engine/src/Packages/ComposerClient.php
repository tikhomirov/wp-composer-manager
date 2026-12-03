<?php

declare(strict_types=1);

namespace Rwsite\ComposerWpEngine\Packages;

use Rwsite\ComposerWpEngine\Process\ProcessResult;
use Rwsite\ComposerWpEngine\Process\ProcessRunner;

final readonly class ComposerClient
{
    /** @param non-empty-list<string> $binaryCommand */
    public function __construct(
        private ProcessRunner $runner,
        private array $binaryCommand,
    ) {}

    public function requirePackage(
        string $siteRoot,
        string $packageName,
        string $constraint,
        bool $dryRun,
    ): ProcessResult {
        $packageName = $this->validatePackageName($packageName);
        $constraint = $this->validateConstraint($constraint);

        $command = array_merge($this->binaryCommand, [
            'require',
            $packageName . ':' . $constraint,
            '--no-interaction',
            '--no-progress',
            '--no-scripts',
        ]);

        if ($dryRun) {
            array_push($command, '--dry-run', '--no-plugins');
        }

        return $this->runner->run($command, $siteRoot, $dryRun ? 180 : 900);
    }

    public function updatePackage(string $siteRoot, string $packageName, bool $dryRun): ProcessResult
    {
        $packageName = $this->validatePackageName($packageName);
        $command = array_merge($this->binaryCommand, [
            'update',
            $packageName,
            '--with-dependencies',
            '--no-interaction',
            '--no-progress',
            '--no-scripts',
        ]);

        if ($dryRun) {
            array_push($command, '--dry-run', '--no-plugins');
        }

        return $this->runner->run($command, $siteRoot, $dryRun ? 180 : 900);
    }

    private function validatePackageName(string $packageName): string
    {
        if (! preg_match('/^[a-z0-9][a-z0-9_.-]*\/[a-z0-9][a-z0-9_.-]*$/i', $packageName)) {
            throw new \RuntimeException('Composer package name must use vendor/package format.');
        }

        return strtolower($packageName);
    }

    private function validateConstraint(string $constraint): string
    {
        $constraint = trim($constraint);
        $valid = $constraint === '*'
            || preg_match('/^(?:\^|~|>=|<=|>|<)?\d+\.\d+(?:\.\d+)?(?:\.\*)?$/', $constraint) === 1
            || preg_match('/^dev-[a-z0-9._-]+(?:#[a-f0-9]{7,40})?$/i', $constraint) === 1;

        if (! $valid) {
            throw new \InvalidArgumentException('Use a version such as ^1.2, 1.2.3, *, or dev-main.');
        }

        return $constraint;
    }
}
