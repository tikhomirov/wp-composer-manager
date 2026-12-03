<?php

declare(strict_types=1);

namespace Rwsite\ComposerManager\Tests\Packages;

use PHPUnit\Framework\TestCase;
use Rwsite\ComposerManager\Http\HttpClient;
use Rwsite\ComposerManager\Http\HttpResponse;
use Rwsite\ComposerManager\Packages\GitHubProvider;
use Rwsite\ComposerManager\Packages\PackagistProvider;
use Rwsite\ComposerManager\Packages\SearchQuery;
use Rwsite\ComposerManager\Packages\WordPressProvider;

final class SearchProvidersTest extends TestCase
{
    public function test_packagist_search_returns_composer_package_references(): void
    {
        $http = new FakeHttpClient(new HttpResponse(200, json_encode([
            'results' => [[
                'name'        => 'psr/log',
                'description' => 'Common logger interface',
                'url'         => 'https://packagist.org/packages/psr/log',
                'repository'  => 'https://github.com/php-fig/log',
            ]],
        ], JSON_THROW_ON_ERROR)));

        $results = (new PackagistProvider($http))->search(SearchQuery::fromInput('composer', 'logger'));

        self::assertSame('psr/log', $results[0]->packageName);
        self::assertSame('Common logger interface', $results[0]->description);
        self::assertStringContainsString('q=logger', $http->url);
        self::assertStringStartsWith('https://packagist.org/search.json?', $http->url);
    }

    public function test_github_search_returns_https_vcs_sources(): void
    {
        $http = new FakeHttpClient(new HttpResponse(200, json_encode([
            'items' => [[
                'full_name'        => 'vendor/example',
                'description'      => 'Example library',
                'html_url'         => 'https://github.com/vendor/example',
                'stargazers_count' => 17,
            ]],
        ], JSON_THROW_ON_ERROR)));

        $results = (new GitHubProvider($http))->search(SearchQuery::fromInput('github', 'example'));

        self::assertSame('https://github.com/vendor/example', $results[0]->sourceUrl);
        self::assertStringContainsString('api.github.com/search/repositories', $http->url);
        self::assertStringContainsString('q=example', $http->url);
    }

    public function test_wordpress_search_maps_plugins_to_wpackagist_names(): void
    {
        $http = new FakeHttpClient(new HttpResponse(200, json_encode([
            'plugins' => [[
                'slug'              => 'classic-editor',
                'name'              => 'Classic Editor',
                'short_description' => 'Restores the previous editor.',
                'version'           => '1.6.7',
                'homepage'          => 'https://wordpress.org/plugins/classic-editor/',
            ]],
        ], JSON_THROW_ON_ERROR)));

        $results = (new WordPressProvider($http))->search(SearchQuery::fromInput('wordpress', 'editor', 'plugin'));

        self::assertSame('wpackagist-plugin/classic-editor', $results[0]->packageName);
        self::assertStringContainsString('api.wordpress.org/plugins/info/1.2/', $http->url);
        self::assertStringContainsString('action=query_plugins', $http->url);
    }

    public function test_http_errors_are_returned_as_provider_failures(): void
    {
        $http = new FakeHttpClient(new HttpResponse(503, '{"error":"unavailable"}'));

        $this->expectException(\RuntimeException::class);
        (new PackagistProvider($http))->search(SearchQuery::fromInput('composer', 'psr/log'));
    }

    public function test_wp_theme_search_uses_theme_api_and_wpackagist_theme_namespace(): void
    {
        $http = new FakeHttpClient(new HttpResponse(200, json_encode([
            'themes' => [[
                'slug'        => 'twentytwentyfive',
                'name'        => 'Twenty Twenty-Five',
                'description' => 'A theme.',
                'version'     => '1.0',
                'homepage'    => 'https://wordpress.org/themes/twentytwentyfive/',
            ]],
        ], JSON_THROW_ON_ERROR)));

        $results = (new WordPressProvider($http))->search(SearchQuery::fromInput('wordpress', 'blog', 'theme'));

        self::assertSame('wpackagist-theme/twentytwentyfive', $results[0]->packageName);
        self::assertStringContainsString('api.wordpress.org/themes/info/1.2/', $http->url);
        self::assertStringContainsString('action=query_themes', $http->url);
    }
}

final class FakeHttpClient implements HttpClient
{
    public string $url = '';

    public function __construct(private readonly HttpResponse $response) {}

    public function get(string $url, array $headers = [], int $timeout = 8): HttpResponse
    {
        $this->url = $url;

        return $this->response;
    }
}
