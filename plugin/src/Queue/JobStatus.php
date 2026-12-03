<?php

declare(strict_types=1);

namespace Rwsite\ComposerManager\Queue;

enum JobStatus: string
{
    case PENDING = 'pending';
    case RUNNING = 'running';
    case SUCCEEDED = 'succeeded';
    case FAILED = 'failed';

    public function canTransitionTo(self $next): bool
    {
        return match ($this) {
            self::PENDING                 => $next === self::RUNNING || $next === self::FAILED,
            self::RUNNING                 => $next === self::SUCCEEDED || $next === self::FAILED,
            self::SUCCEEDED, self::FAILED => false,
        };
    }
}
