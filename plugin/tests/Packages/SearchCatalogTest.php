<?php

declare(strict_types=1);

namespace Rwsite\ComposerManager\Tests\Packages;

use PHPUnit\Framework\TestCase;
use Rwsite\ComposerManager\Packages\PackageSuggestion;
use Rwsite\ComposerManager\Packages\SearchCatalog;
use Rwsite\ComposerManager\Packages\SearchProvider;
use Rwsite\ComposerManager\Packages\SearchQuery;

final class SearchCatalogTest extends TestCase
{
    public function test_it_dispatches_to_only_the_selected_catalog_provider(): void
    {
        $composer = new FakeSearchProvider([new PackageSuggestion('composer', 'psr/log', '', 'psr/log', 'https://packagist.org/packages/psr/log')]);
        $github = new FakeSearchProvider([]);
        $wordpress = new FakeSearchProvider([]);
        $catalog = new SearchCatalog([
            'composer'  => $composer,
            'github'    => $github,
            'wordpress' => $wordpress,
        ]);

        $results = $catalog->search(SearchQuery::fromInput('composer', 'psr/log'));

        self::assertCount(1, $results);
        self::assertSame(1, $composer->calls);
        self::assertSame(0, $github->calls);
        self::assertSame(0, $wordpress->calls);
    }
}

final class FakeSearchProvider implements SearchProvider
{
    public int $calls = 0;

    /** @param list<PackageSuggestion> $results */
    public function __construct(private readonly array $results) {}

    public function search(SearchQuery $query): array
    {
        $this->calls++;

        return $this->results;
    }
}
