<?php

declare(strict_types=1);

namespace Rwsite\ComposerManager\Packages;

final readonly class ComposerManifest
{
    /** @return list<string> */
    public static function directPackagesFromJson(string $json): array
    {
        $manifest = json_decode($json, true);
        if (! is_array($manifest)) {
            return [];
        }

        $packages = [];
        foreach (['require', 'require-dev'] as $section) {
            if (! is_array($manifest[$section] ?? null)) {
                continue;
            }
            foreach (array_keys($manifest[$section]) as $name) {
                if (is_string($name) && $name !== '') {
                    $packages[] = $name;
                }
            }
        }

        return array_values(array_unique($packages));
    }
}
