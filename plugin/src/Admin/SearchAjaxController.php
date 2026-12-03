<?php

declare(strict_types=1);

namespace Rwsite\ComposerManager\Admin;

use Rwsite\ComposerManager\Packages\ComposerManifest;
use Rwsite\ComposerManager\Packages\SearchCatalog;
use Rwsite\ComposerManager\Packages\SearchQuery;

final readonly class SearchAjaxController
{
    public function __construct(private SearchCatalog $catalog) {}

    public function register(): void
    {
        add_action('wp_ajax_rwcm_search', [$this, 'search']);
    }

    public function search(): never
    {
        if (! current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Insufficient permissions.', 'wp-composer-manager')], 403);
        }

        check_ajax_referer('rwcm_search', 'nonce');

        $source = sanitize_key(wp_unslash($_POST['source'] ?? ''));
        $term = sanitize_text_field(wp_unslash($_POST['term'] ?? ''));
        $kind = sanitize_key(wp_unslash($_POST['kind'] ?? 'plugin'));

        try {
            $query = SearchQuery::fromInput($source, $term, $kind);
            $suggestions = $this->catalog->search($query);
            $coreRoot = untrailingslashit(ABSPATH);
            $siteRoot = basename($coreRoot) === 'wp' ? dirname($coreRoot) : $coreRoot;
            $composerJson = @file_get_contents($siteRoot . '/composer.json');
            $directPackages = is_string($composerJson) ? ComposerManifest::directPackagesFromJson($composerJson) : [];
            $results = array_map(static fn ($suggestion): array => [
                'source'      => $suggestion->source,
                'label'       => $suggestion->label,
                'description' => $suggestion->description,
                'packageName' => $suggestion->packageName,
                'sourceUrl'   => $suggestion->sourceUrl,
                'version'     => $suggestion->version,
                'isInstalled' => is_string($suggestion->packageName) && in_array($suggestion->packageName, $directPackages, true),
            ], $suggestions);

            wp_send_json_success(['results' => $results]);
        } catch (\InvalidArgumentException $exception) {
            wp_send_json_error(['message' => $exception->getMessage()], 400);
        } catch (\Throwable) {
            wp_send_json_error(['message' => __('Package search is temporarily unavailable.', 'wp-composer-manager')], 502);
        }
    }
}
