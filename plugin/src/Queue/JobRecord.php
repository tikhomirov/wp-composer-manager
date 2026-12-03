<?php

declare(strict_types=1);

namespace Rwsite\ComposerManager\Queue;

final readonly class JobRecord
{
    /** @param array<string, scalar|null> $payload */
    public function __construct(
        public string $id,
        public JobType $type,
        public array $payload,
        public JobStatus $status,
        public string $message,
        public string $createdAt,
    ) {}
}
