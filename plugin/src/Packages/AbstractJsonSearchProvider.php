<?php

declare(strict_types=1);

namespace Rwsite\ComposerManager\Packages;

use Rwsite\ComposerManager\Http\HttpClient;

abstract readonly class AbstractJsonSearchProvider implements SearchProvider
{
    public function __construct(protected HttpClient $http) {}

    /** @return array<string, mixed> */
    protected function getJson(string $url, array $headers = []): array
    {
        $response = $this->http->get($url, $headers);

        if ($response->status !== 200) {
            throw new \RuntimeException('Package catalog returned HTTP ' . $response->status . '.');
        }

        try {
            $data = json_decode($response->body, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new \RuntimeException('Package catalog returned invalid JSON.', previous: $exception);
        }

        if (! is_array($data)) {
            throw new \RuntimeException('Package catalog returned an unexpected response.');
        }

        return $data;
    }

    protected function text(mixed $value, int $maxLength = 500): string
    {
        if (! is_string($value)) {
            return '';
        }

        return mb_substr(trim(strip_tags($value)), 0, $maxLength);
    }
}
