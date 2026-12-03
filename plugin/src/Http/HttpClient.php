<?php

declare(strict_types=1);

namespace Rwsite\ComposerManager\Http;

interface HttpClient
{
    /** @param array<string, string> $headers */
    public function get(string $url, array $headers = [], int $timeout = 8): HttpResponse;
}
