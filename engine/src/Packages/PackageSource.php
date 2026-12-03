<?php

declare(strict_types=1);

namespace Rwsite\ComposerWpEngine\Packages;

enum PackageSource: string
{
    case PACKAGIST = 'packagist';
    case GITHUB = 'github';
    case WPACKAGIST_PLUGIN = 'wpackagist-plugin';
    case WPACKAGIST_THEME = 'wpackagist-theme';
}
