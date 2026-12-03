<?php

declare(strict_types=1);

namespace Rwsite\ComposerManager\Packages;

final readonly class SearchQuery
{
    private function __construct(
        public SearchSource $source,
        public string $term,
        public string $kind,
    ) {}

    public static function fromInput(string $source, string $term, string $kind = 'plugin'): self
    {
        try {
            $searchSource = SearchSource::from($source);
        } catch (\ValueError) {
            throw new \InvalidArgumentException('Choose one of the supported package catalogs.');
        }

        $term = trim(strip_tags($term));

        if ($term === '' || strlen($term) > 200) {
            throw new \InvalidArgumentException('Search text must contain between 1 and 200 characters.');
        }

        if ($searchSource === SearchSource::WORDPRESS && ! in_array($kind, ['plugin', 'theme'], true)) {
            throw new \InvalidArgumentException('WordPress catalog must be either plugin or theme.');
        }

        return new self($searchSource, $term, $searchSource === SearchSource::WORDPRESS ? $kind : '');
    }
}
