<?php

declare(strict_types=1);

namespace Rwsite\ComposerWpEngine\Migration;

final readonly class MigrationPlan
{
    /** @param list<string> $mutations */
    public function __construct(
        public MigrationStatus $status,
        public array $mutations,
        public string $message,
    ) {}
}
