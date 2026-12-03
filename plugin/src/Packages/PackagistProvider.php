<?php

declare(strict_types=1);

namespace Rwsite\ComposerManager\Packages;

final readonly class PackagistProvider extends AbstractJsonSearchProvider
{
    public function search(SearchQuery $query): array
    {
        if ($query->source !== SearchSource::COMPOSER) {
            return [];
        }

        $url = 'https://packagist.org/search.json?' . http_build_query([
            'q'        => $query->term,
            'per_page' => 12,
        ]);
        $results = $this->getJson($url)['results'] ?? [];

        if (! is_array($results)) {
            return [];
        }

        $suggestions = [];
        foreach (array_slice($results, 0, 12) as $result) {
            if (! is_array($result) || ! is_string($result['name'] ?? null)) {
                continue;
            }

            $suggestions[] = new PackageSuggestion(
                SearchSource::COMPOSER->value,
                $this->text($result['name'], 200),
                $this->text($result['description'] ?? ''),
                $this->text($result['name'], 200),
                $this->validUrl($result['url'] ?? '', 'https://packagist.org/'),
            );
        }

        return $suggestions;
    }

    private function validUrl(mixed $url, string $fallback): string
    {
        return is_string($url) && str_starts_with($url, $fallback) ? $url : $fallback;
    }
}
