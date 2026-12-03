<?php

declare(strict_types=1);

namespace Rwsite\ComposerManager\Packages;

final readonly class GitHubProvider extends AbstractJsonSearchProvider
{
    public function search(SearchQuery $query): array
    {
        if ($query->source !== SearchSource::GITHUB) {
            return [];
        }

        $url = 'https://api.github.com/search/repositories?' . http_build_query([
            'q'        => $query->term . ' in:name,description language:php',
            'per_page' => 12,
        ]);
        $data = $this->getJson($url, ['Accept' => 'application/vnd.github+json', 'User-Agent' => 'rwsite-composer-manager']);
        $items = $data['items'] ?? [];

        if (! is_array($items)) {
            return [];
        }

        $suggestions = [];
        foreach (array_slice($items, 0, 12) as $item) {
            if (! is_array($item) || ! is_string($item['full_name'] ?? null)) {
                continue;
            }

            $fullName = $this->text($item['full_name'], 200);
            $sourceUrl = 'https://github.com/' . $fullName;

            $suggestions[] = new PackageSuggestion(
                SearchSource::GITHUB->value,
                $fullName,
                $this->text($item['description'] ?? ''),
                null,
                $sourceUrl,
            );
        }

        return $suggestions;
    }
}
