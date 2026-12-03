<?php

declare(strict_types=1);

namespace Rwsite\ComposerManager\Tests\Packages;

use PHPUnit\Framework\TestCase;
use Rwsite\ComposerManager\Packages\SearchQuery;
use Rwsite\ComposerManager\Packages\SearchSource;

final class SearchQueryTest extends TestCase
{
    public function test_it_keeps_each_catalog_in_its_own_search_source(): void
    {
        self::assertSame(SearchSource::COMPOSER, SearchQuery::fromInput('composer', 'psr log')->source);
        self::assertSame(SearchSource::GITHUB, SearchQuery::fromInput('github', 'wordpress plugin')->source);
        self::assertSame(SearchSource::WORDPRESS, SearchQuery::fromInput('wordpress', 'cache')->source);
    }

    public function test_it_trims_and_limits_search_terms(): void
    {
        $query = SearchQuery::fromInput('composer', '  psr/log  ');

        self::assertSame('psr/log', $query->term);

        $this->expectException(\InvalidArgumentException::class);
        SearchQuery::fromInput('composer', str_repeat('x', 201));
    }

    public function test_it_rejects_unknown_sources_and_empty_terms(): void
    {
        try {
            SearchQuery::fromInput('all', 'plugin');
            self::fail('An unsupported source should be rejected.');
        } catch (\InvalidArgumentException) {
            self::assertTrue(true);
        }

        $this->expectException(\InvalidArgumentException::class);
        SearchQuery::fromInput('github', '  ');
    }

    public function test_wordpress_search_selects_plugin_or_theme_catalog_explicitly(): void
    {
        $plugin = SearchQuery::fromInput('wordpress', 'cache', 'plugin');
        $theme = SearchQuery::fromInput('wordpress', 'blog', 'theme');

        self::assertSame('plugin', $plugin->kind);
        self::assertSame('theme', $theme->kind);
    }
}
