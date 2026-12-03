<?php

declare(strict_types=1);

namespace Rwsite\ComposerWpEngine\Migration;

enum MigrationStatus: string
{
    case READY = 'ready';
    case ALREADY_MIGRATED = 'already_migrated';
    case UNSUPPORTED = 'unsupported';
}
