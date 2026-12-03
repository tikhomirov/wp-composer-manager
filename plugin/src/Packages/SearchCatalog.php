<?php

declare(strict_types=1);

namespace Rwsite\ComposerManager\Packages;

final readonly class SearchCatalog
{
    /** @param array<string, SearchProvider> $providers */
    public function __construct(private array $providers) {}

    /** @return list<PackageSuggestion> */
    public function search(SearchQuery $query): array
    {
        $provider = $this->providers[$query->source->value] ?? null;

        if (! $provider instanceof SearchProvider) {
            throw new \InvalidArgumentException('No provider is configured for the selected catalog.');
        }

        return $provider->search($query);
    }
}
