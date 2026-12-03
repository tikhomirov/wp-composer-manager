<?php

declare(strict_types=1);

namespace Rwsite\ComposerWpEngine\Packages;

final readonly class ComposerProject
{
    public function createSolverWorkspace(string $siteRoot, string $source, string $repositoryUrl): string
    {
        $root = realpath($siteRoot);
        if ($root === false || ! is_file($root . '/composer.json')) {
            throw new \RuntimeException('This site has no composer.json. Run the migration first.');
        }

        $manifest = $this->readManifest($root . '/composer.json');
        $manifest = $this->addRepository($manifest, $source, $repositoryUrl);
        $workspace = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . '/rwcm-solver-' . bin2hex(random_bytes(12));

        if (! mkdir($workspace, 0700, true)) {
            throw new \RuntimeException('Could not create an isolated solver directory.');
        }

        try {
            file_put_contents(
                $workspace . '/composer.json',
                json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL,
                LOCK_EX,
            );

            if (is_file($root . '/composer.lock') && ! copy($root . '/composer.lock', $workspace . '/composer.lock')) {
                throw new \RuntimeException('Could not copy the current lock file for solver validation.');
            }
        } catch (\Throwable $exception) {
            $this->removeSolverWorkspace($workspace);
            throw $exception;
        }

        return $workspace;
    }

    public function prepareRepository(string $siteRoot, string $source, string $repositoryUrl): void
    {
        $path = rtrim($siteRoot, DIRECTORY_SEPARATOR) . '/composer.json';
        $manifest = $this->readManifest($path);
        $updated = $this->addRepository($manifest, $source, $repositoryUrl);

        if ($updated === $manifest) {
            return;
        }

        $encoded = json_encode($updated, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL;
        if (file_put_contents($path, $encoded, LOCK_EX) === false) {
            throw new \RuntimeException('Could not add the selected Composer repository.');
        }
    }

    public function removeSolverWorkspace(string $workspace): void
    {
        $root = realpath($workspace);
        $tmp = realpath(sys_get_temp_dir());

        if ($root === false || $tmp === false || ! str_starts_with($root, $tmp . DIRECTORY_SEPARATOR) || ! str_contains(basename($root), 'rwcm-solver-')) {
            return;
        }

        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($items as $item) {
            if ($item->isLink()) {
                unlink($item->getPathname());
            } elseif ($item->isDir()) {
                rmdir($item->getPathname());
            } else {
                unlink($item->getPathname());
            }
        }

        rmdir($root);
    }

    /** @param array<string, mixed> $manifest
     * @return array<string, mixed>
     */
    private function addRepository(array $manifest, string $source, string $repositoryUrl): array
    {
        $repositories = $manifest['repositories'] ?? [];
        if (! is_array($repositories)) {
            throw new \RuntimeException('Composer repositories configuration must be a list.');
        }

        $repository = match ($source) {
            PackageSource::GITHUB->value => [
                'type' => 'vcs',
                'url'  => PackageReference::github($repositoryUrl)->identifier,
            ],
            PackageSource::WPACKAGIST_PLUGIN->value, PackageSource::WPACKAGIST_THEME->value => [
                'type' => 'composer',
                'url'  => 'https://wpackagist.org',
                'only' => ['wpackagist-plugin/*', 'wpackagist-theme/*'],
            ],
            default => null,
        };

        if ($repository === null) {
            return $manifest;
        }

        foreach ($repositories as $existing) {
            if (is_array($existing) && ($existing['type'] ?? null) === $repository['type'] && ($existing['url'] ?? null) === $repository['url']) {
                return $manifest;
            }
        }

        $repositories[] = $repository;
        $manifest['repositories'] = array_values($repositories);

        return $manifest;
    }

    /** @return array<string, mixed> */
    private function readManifest(string $path): array
    {
        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new \RuntimeException('Could not read composer.json.');
        }

        try {
            $manifest = json_decode($contents, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new \RuntimeException('composer.json contains invalid JSON.', previous: $exception);
        }

        if (! is_array($manifest)) {
            throw new \RuntimeException('composer.json must contain a JSON object.');
        }

        return $manifest;
    }
}
