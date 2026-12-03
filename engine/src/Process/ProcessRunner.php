<?php

declare(strict_types=1);

namespace Rwsite\ComposerWpEngine\Process;

interface ProcessRunner
{
    /** @param non-empty-list<string> $command */
    public function run(array $command, string $workingDirectory, int $timeoutSeconds = 120): ProcessResult;
}
