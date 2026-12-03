<?php

declare(strict_types=1);

namespace Rwsite\ComposerManager\Queue;

enum JobType: string
{
    case DIAGNOSTIC = 'diagnostic';
    case PACKAGE_PLAN = 'package_plan';
    case PACKAGE_INSTALL = 'package_install';
    case PACKAGE_UPDATE = 'package_update';
    case MIGRATION_PLAN = 'migration_plan';
    case MIGRATION_RUN = 'migration_run';
}
