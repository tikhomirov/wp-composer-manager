<?php

declare(strict_types=1);

namespace Rwsite\ComposerManager\Packages;

final readonly class WordPressProvider extends AbstractJsonSearchProvider
{
    public function search(SearchQuery $query): array
    {
        if ($query->source !== SearchSource::WORDPRESS) {
            return [];
        }

        $isPlugin = $query->kind === 'plugin';
        $endpoint = $isPlugin
            ? 'https://api.wordpress.org/plugins/info/1.2/'
            : 'https://api.wordpress.org/themes/info/1.2/';
        $action = $isPlugin ? 'query_plugins' : 'query_themes';
        $itemsKey = $isPlugin ? 'plugins' : 'themes';
        $data = $this->getJson($endpoint . '?' . http_build_query([
            'action'  => $action,
            'request' => [
                'search'   => $query->term,
                'per_page' => 12,
                'fields'   => ['sections' => false, 'ratings' => false],
            ],
        ]));
        $items = $data[$itemsKey] ?? [];

        if (! is_array($items)) {
            return [];
        }

        $namespace = $isPlugin ? 'wpackagist-plugin/' : 'wpackagist-theme/';
        $baseUrl = $isPlugin ? 'https://wordpress.org/plugins/' : 'https://wordpress.org/themes/';
        $suggestions = [];

        foreach (array_slice($items, 0, 12) as $item) {
            if (! is_array($item) || ! is_string($item['slug'] ?? null)) {
                continue;
            }

            $slug = $this->text($item['slug'], 100);

            if (! preg_match('/^[a-z0-9][a-z0-9._-]{0,99}$/', $slug)) {
                continue;
            }

            $suggestions[] = new PackageSuggestion(
                SearchSource::WORDPRESS->value,
                $this->text($item['name'] ?? $slug, 200),
                $this->text($item['short_description'] ?? $item['description'] ?? ''),
                $namespace . $slug,
                $baseUrl . $slug . '/',
                $this->text($item['version'] ?? '', 100) ?: null,
            );
        }

        return $suggestions;
    }
}
