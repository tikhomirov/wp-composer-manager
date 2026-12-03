<?php

declare(strict_types=1);

namespace Rwsite\ComposerManager\Packages;

enum SearchSource: string
{
    case COMPOSER = 'composer';
    case GITHUB = 'github';
    case WORDPRESS = 'wordpress';
}
