<?php

declare(strict_types=1);

namespace Rwsite\ComposerWpEngine\Packages;

use Rwsite\ComposerWpEngine\Process\ProcessResult;

final readonly class PackageOperation
{
    public function __construct(
        private ComposerClient $composer,
        private ComposerProject $project,
    ) {}

    public function plan(
        string $siteRoot,
        string $source,
        string $packageName,
        string $constraint,
        string $repositoryUrl,
    ): ProcessResult {
        $this->validate($source, $packageName, $repositoryUrl);
        $workspace = $this->project->createSolverWorkspace($siteRoot, $source, $repositoryUrl);

        try {
            return $this->composer->requirePackage($workspace, $packageName, $constraint, true);
        } finally {
            $this->project->removeSolverWorkspace($workspace);
        }
    }

    public function install(
        string $siteRoot,
        string $source,
        string $packageName,
        string $constraint,
        string $repositoryUrl,
    ): ProcessResult {
        $this->validate($source, $packageName, $repositoryUrl);
        $root = realpath($siteRoot);

        if ($root === false) {
            throw new \RuntimeException('Site root does not exist.');
        }

        $packagePath = $this->wordpressTarget($source, $packageName);
        if ($packagePath !== null && file_exists($root . '/' . $packagePath)) {
            throw new \RuntimeException('The package destination already exists and is not owned by Composer Manager.');
        }

        $journal = OperationJournal::begin($root, $packagePath);

        try {
            $plan = $this->plan($root, $source, $packageName, $constraint, $repositoryUrl);
            if ($plan->exitCode !== 0) {
                throw new \RuntimeException($this->diagnostic($plan));
            }

            $this->project->prepareRepository($root, $source, $repositoryUrl);
            $result = $this->composer->requirePackage($root, $packageName, $constraint, false);
            if ($result->exitCode !== 0) {
                throw new \RuntimeException($this->diagnostic($result));
            }

            $journal->commit();

            return $result;
        } catch (\Throwable $exception) {
            try {
                $journal->rollback();
            } catch (\Throwable $rollbackException) {
                throw new \RuntimeException(
                    'Composer operation failed and automatic file recovery also failed. Preserve the recovery directory and restore the site manually.',
                    previous: $rollbackException,
                );
            }

            throw new \RuntimeException('Composer operation failed; the saved files were restored. ' . $exception->getMessage(), previous: $exception);
        }
    }

    public function update(string $siteRoot, string $packageName): ProcessResult
    {
        $root = realpath($siteRoot);
        if ($root === false) {
            throw new \RuntimeException('Site root does not exist.');
        }

        $packageName = strtolower(trim($packageName));
        if (! preg_match('/^[a-z0-9][a-z0-9_.-]*\/[a-z0-9][a-z0-9_.-]*$/', $packageName)) {
            throw new \RuntimeException('Composer package name must use vendor/package format.');
        }

        $this->assertDirectDependency($root, $packageName);

        $source = str_starts_with($packageName, 'wpackagist-plugin/')
            ? PackageSource::WPACKAGIST_PLUGIN->value
            : (str_starts_with($packageName, 'wpackagist-theme/') ? PackageSource::WPACKAGIST_THEME->value : '');
        $packagePath = $source !== '' ? $this->wordpressTarget($source, $packageName) : null;
        $journal = OperationJournal::begin($root, $packagePath);

        try {
            $plan = $this->composer->updatePackage($root, $packageName, true);
            if ($plan->exitCode !== 0) {
                throw new \RuntimeException($this->diagnostic($plan));
            }

            $result = $this->composer->updatePackage($root, $packageName, false);
            if ($result->exitCode !== 0) {
                throw new \RuntimeException($this->diagnostic($result));
            }

            $journal->commit();

            return $result;
        } catch (\Throwable $exception) {
            try {
                $journal->rollback();
            } catch (\Throwable $rollbackException) {
                throw new \RuntimeException(
                    'Composer update failed and automatic file recovery also failed. Preserve the recovery directory and restore the site manually.',
                    previous: $rollbackException,
                );
            }

            throw new \RuntimeException('Composer update failed; the saved files were restored. ' . $exception->getMessage(), previous: $exception);
        }
    }

    public function planUpdate(string $siteRoot, string $packageName): ProcessResult
    {
        $root = realpath($siteRoot);
        if ($root === false) {
            throw new \RuntimeException('Site root does not exist.');
        }

        $packageName = strtolower(trim($packageName));
        $this->assertDirectDependency($root, $packageName);

        return $this->composer->updatePackage($root, $packageName, true);
    }

    private function assertDirectDependency(string $root, string $packageName): void
    {
        if (! preg_match('/^[a-z0-9][a-z0-9_.-]*\/[a-z0-9][a-z0-9_.-]*$/', $packageName)) {
            throw new \RuntimeException('Composer package name must use vendor/package format.');
        }

        $manifest = json_decode((string) file_get_contents($root . '/composer.json'), true);
        $direct = array_merge(
            is_array($manifest['require'] ?? null) ? array_keys($manifest['require']) : [],
            is_array($manifest['require-dev'] ?? null) ? array_keys($manifest['require-dev']) : [],
        );
        if (! in_array($packageName, $direct, true)) {
            throw new \RuntimeException('Only a direct Composer dependency can be updated by this operation.');
        }
    }

    private function validate(string $source, string $packageName, string $repositoryUrl): void
    {
        if ($source === PackageSource::GITHUB->value) {
            PackageReference::github($repositoryUrl);
            if (! preg_match('/^[a-z0-9][a-z0-9_.-]*\/[a-z0-9][a-z0-9_.-]*$/i', $packageName)) {
                throw new \RuntimeException('GitHub package name must use vendor/package format from its composer.json.');
            }

            return;
        }

        PackageReference::fromSource($source, $packageName);
    }

    private function wordpressTarget(string $source, string $packageName): ?string
    {
        if (! in_array($source, [PackageSource::WPACKAGIST_PLUGIN->value, PackageSource::WPACKAGIST_THEME->value], true)) {
            return null;
        }

        $slug = substr($packageName, strpos($packageName, '/') + 1);
        if (! preg_match('/^[a-z0-9][a-z0-9._-]{0,99}$/i', $slug)) {
            throw new \RuntimeException('WordPress package has an invalid install slug.');
        }

        $type = $source === PackageSource::WPACKAGIST_PLUGIN->value ? 'plugins' : 'themes';

        return 'wp-content/' . $type . '/' . strtolower($slug);
    }

    private function diagnostic(ProcessResult $result): string
    {
        $message = trim($result->stderr . "\n" . $result->stdout);
        $message = preg_replace('/(token|password|authorization)(\s*[:=]\s*)\S+/i', '$1$2[redacted]', $message) ?? $message;

        return function_exists('mb_substr') ? mb_substr($message, 0, 4000) : substr($message, 0, 4000);
    }
}
