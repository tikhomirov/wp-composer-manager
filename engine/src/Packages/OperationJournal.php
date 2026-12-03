<?php

declare(strict_types=1);

namespace Rwsite\ComposerWpEngine\Packages;

final class OperationJournal
{
    private bool $closed = false;

    private function __construct(
        private readonly string $siteRoot,
        private readonly string $backupRoot,
        private readonly ?string $packagePath,
        private readonly bool $packageExisted,
        private readonly bool $vendorExisted,
        private readonly bool $lockExisted,
    ) {}

    public static function begin(string $siteRoot, ?string $packagePath = null): self
    {
        $root = realpath($siteRoot);
        if ($root === false || ! is_file($root . '/composer.json')) {
            throw new \RuntimeException('An existing Composer project is required before a package operation.');
        }

        if ($packagePath !== null && ! preg_match('#^wp-content/(?:plugins|themes)/[a-z0-9][a-z0-9._-]{0,99}$#i', $packagePath)) {
            throw new \InvalidArgumentException('Rollback target must be one plugin or theme directory.');
        }

        $backupRoot = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . '/rwcm-backup-' . bin2hex(random_bytes(12));
        if (! mkdir($backupRoot, 0700, true)) {
            throw new \RuntimeException('Could not create an operation backup directory.');
        }

        $lockExisted = is_file($root . '/composer.lock');
        $vendorExisted = is_dir($root . '/vendor');
        $packageExisted = $packagePath !== null && file_exists($root . '/' . $packagePath);

        try {
            self::copyFile($root . '/composer.json', $backupRoot . '/composer.json');
            if ($lockExisted) {
                self::copyFile($root . '/composer.lock', $backupRoot . '/composer.lock');
            }
            if ($vendorExisted) {
                self::copyTree($root . '/vendor', $backupRoot . '/vendor');
            }
            if ($packageExisted && $packagePath !== null) {
                self::copyTree($root . '/' . $packagePath, $backupRoot . '/package');
            }
        } catch (\Throwable $exception) {
            self::removeTree($backupRoot);
            throw $exception;
        }

        return new self($root, $backupRoot, $packagePath, $packageExisted, $vendorExisted, $lockExisted);
    }

    public function commit(): void
    {
        if ($this->closed) {
            return;
        }

        self::removeTree($this->backupRoot);
        $this->closed = true;
    }

    public function rollback(): void
    {
        if ($this->closed) {
            return;
        }

        self::copyFile($this->backupRoot . '/composer.json', $this->siteRoot . '/composer.json');
        if ($this->lockExisted) {
            self::copyFile($this->backupRoot . '/composer.lock', $this->siteRoot . '/composer.lock');
        } else {
            @unlink($this->siteRoot . '/composer.lock');
        }

        self::removeTree($this->siteRoot . '/vendor');
        if ($this->vendorExisted) {
            self::copyTree($this->backupRoot . '/vendor', $this->siteRoot . '/vendor');
        }

        if ($this->packagePath !== null) {
            self::removeTree($this->siteRoot . '/' . $this->packagePath);
            if ($this->packageExisted) {
                self::copyTree($this->backupRoot . '/package', $this->siteRoot . '/' . $this->packagePath);
            }
        }

        self::removeTree($this->backupRoot);
        $this->closed = true;
    }

    private static function copyFile(string $source, string $target): void
    {
        if (! is_file($source) || ! copy($source, $target)) {
            throw new \RuntimeException('Could not copy operation snapshot file.');
        }
    }

    private static function copyTree(string $source, string $target): void
    {
        if (is_link($source)) {
            throw new \RuntimeException('Symbolic links are not supported in operation snapshots.');
        }

        if (! mkdir($target, 0700, true) && ! is_dir($target)) {
            throw new \RuntimeException('Could not create a snapshot directory.');
        }

        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST,
        );

        foreach ($items as $item) {
            $relative = substr($item->getPathname(), strlen($source) + 1);
            $destination = $target . '/' . $relative;

            if ($item->isLink()) {
                throw new \RuntimeException('Symbolic links are not supported in operation snapshots.');
            }

            if ($item->isDir()) {
                if (! mkdir($destination, 0700, true) && ! is_dir($destination)) {
                    throw new \RuntimeException('Could not copy a directory into the operation snapshot.');
                }

                continue;
            }

            if (! copy($item->getPathname(), $destination)) {
                throw new \RuntimeException('Could not copy a file into the operation snapshot.');
            }
        }
    }

    private static function removeTree(string $path): void
    {
        if (! file_exists($path) && ! is_link($path)) {
            return;
        }

        if (is_link($path) || is_file($path)) {
            unlink($path);

            return;
        }

        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($items as $item) {
            if ($item->isLink() || ! $item->isDir()) {
                unlink($item->getPathname());
            } else {
                rmdir($item->getPathname());
            }
        }

        rmdir($path);
    }
}
