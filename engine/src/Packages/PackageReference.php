<?php

declare(strict_types=1);

namespace Rwsite\ComposerWpEngine\Packages;

final readonly class PackageReference
{
    private function __construct(
        public PackageSource $source,
        public string $identifier,
    ) {}

    public static function packagist(string $name): self
    {
        if (! preg_match('/^[a-z0-9][a-z0-9_.-]*\/[a-z0-9][a-z0-9_.-]*$/i', $name)) {
            throw new \InvalidArgumentException('Packagist package name must use vendor/package format.');
        }

        return new self(PackageSource::PACKAGIST, strtolower($name));
    }

    public static function github(string $url): self
    {
        $parts = parse_url(trim($url));
        $path = is_array($parts) ? trim((string) ($parts['path'] ?? ''), '/') : '';

        if (
            ! is_array($parts)
            || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || strtolower((string) ($parts['host'] ?? '')) !== 'github.com'
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['query'])
            || isset($parts['fragment'])
            || ! preg_match('#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+(?:\.git)?$#', $path)
        ) {
            throw new \InvalidArgumentException('GitHub source must be an HTTPS URL for github.com/owner/repository.');
        }

        return new self(PackageSource::GITHUB, 'https://github.com/' . $path);
    }

    public static function wordpressPlugin(string $slug): self
    {
        return self::wordpress(PackageSource::WPACKAGIST_PLUGIN, $slug);
    }

    public static function wordpressTheme(string $slug): self
    {
        return self::wordpress(PackageSource::WPACKAGIST_THEME, $slug);
    }

    public static function fromSource(string $source, string $identifier): self
    {
        return match ($source) {
            PackageSource::PACKAGIST->value         => self::packagist($identifier),
            PackageSource::GITHUB->value            => self::github($identifier),
            PackageSource::WPACKAGIST_PLUGIN->value => self::wordpressPlugin(
                preg_replace('#^wpackagist-plugin/#', '', $identifier) ?? '',
            ),
            PackageSource::WPACKAGIST_THEME->value => self::wordpressTheme(
                preg_replace('#^wpackagist-theme/#', '', $identifier) ?? '',
            ),
            default => throw new \InvalidArgumentException('Package source is not supported.'),
        };
    }

    private static function wordpress(PackageSource $source, string $slug): self
    {
        $slug = strtolower(trim($slug));

        if (! preg_match('/^[a-z0-9][a-z0-9._-]{0,99}$/', $slug)) {
            throw new \InvalidArgumentException('WordPress package slug contains unsupported characters.');
        }

        return new self($source, $source->value . '/' . $slug);
    }
}
