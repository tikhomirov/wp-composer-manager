<?php

declare(strict_types=1);

namespace Rwsite\ComposerManager\Packages;

final readonly class PackageRequest
{
    /** @return array{source: string, package_name: string, constraint: string, repository_url: string} */
    public static function fromAdmin(string $source, string $packageName, string $constraint, string $repositoryUrl = ''): array
    {
        $packageName = strtolower(trim($packageName));
        $constraint = trim($constraint);

        if ($constraint === '' || strlen($constraint) > 100) {
            throw new \InvalidArgumentException('Enter a Composer version constraint.');
        }

        $operationSource = match ($source) {
            'composer'  => self::validateComposerName($packageName, 'packagist'),
            'github'    => self::validateComposerName($packageName, 'github'),
            'wordpress' => self::wordpressSource($packageName),
            default     => throw new \InvalidArgumentException('Package source is not supported.'),
        };

        if ($operationSource === 'github') {
            self::validateGitHubUrl($repositoryUrl);
        } elseif ($repositoryUrl !== '') {
            throw new \InvalidArgumentException('Only GitHub packages accept a repository URL.');
        }

        return [
            'source'         => $operationSource,
            'package_name'   => $packageName,
            'constraint'     => $constraint,
            'repository_url' => $repositoryUrl,
        ];
    }

    private static function validateComposerName(string $packageName, string $source): string
    {
        if (! preg_match('/^[a-z0-9][a-z0-9_.-]*\/[a-z0-9][a-z0-9_.-]*$/', $packageName)) {
            throw new \InvalidArgumentException('Composer package name must use vendor/package format.');
        }

        return $source;
    }

    private static function wordpressSource(string $packageName): string
    {
        foreach (['wpackagist-plugin', 'wpackagist-theme'] as $source) {
            if (str_starts_with($packageName, $source . '/')) {
                $slug = substr($packageName, strlen($source) + 1);
                if (preg_match('/^[a-z0-9][a-z0-9._-]{0,99}$/', $slug)) {
                    return $source;
                }
            }
        }

        throw new \InvalidArgumentException('Choose a valid WordPress plugin or theme result.');
    }

    private static function validateGitHubUrl(string $repositoryUrl): void
    {
        $parts = parse_url(trim($repositoryUrl));
        $path = is_array($parts) ? trim((string) ($parts['path'] ?? ''), '/') : '';

        if (
            ! is_array($parts)
            || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || strtolower((string) ($parts['host'] ?? '')) !== 'github.com'
            || array_intersect(['user', 'pass', 'query', 'fragment'], array_keys($parts)) !== []
            || ! preg_match('#^[a-z0-9_.-]+/[a-z0-9_.-]+(?:\.git)?$#i', $path)
        ) {
            throw new \InvalidArgumentException('GitHub source must be an HTTPS URL for github.com/owner/repository.');
        }
    }
}
