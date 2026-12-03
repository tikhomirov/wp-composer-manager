<?php

declare(strict_types=1);

namespace Rwsite\ComposerManager\Packages;

final readonly class PackageSuggestion
{
    public function __construct(
        public string $source,
        public string $label,
        public string $description,
        public ?string $packageName,
        public string $sourceUrl,
        public ?string $version = null,
    ) {}
}
