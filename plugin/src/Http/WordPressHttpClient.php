<?php

declare(strict_types=1);

namespace Rwsite\ComposerManager\Http;

final class WordPressHttpClient implements HttpClient
{
    public function get(string $url, array $headers = [], int $timeout = 8): HttpResponse
    {
        $response = wp_remote_get($url, [
            'timeout'            => max(1, min($timeout, 15)),
            'redirection'        => 2,
            'headers'            => $headers + ['Accept' => 'application/json'],
            'reject_unsafe_urls' => true,
        ]);

        if (is_wp_error($response)) {
            throw new \RuntimeException('Package catalog request failed: ' . $response->get_error_message());
        }

        return new HttpResponse(
            (int) wp_remote_retrieve_response_code($response),
            (string) wp_remote_retrieve_body($response),
        );
    }
}
