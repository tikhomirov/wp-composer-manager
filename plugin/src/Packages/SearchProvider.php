<?php

declare(strict_types=1);

namespace Rwsite\ComposerManager\Packages;

interface SearchProvider
{
    /** @return list<PackageSuggestion> */
    public function search(SearchQuery $query): array;
}
