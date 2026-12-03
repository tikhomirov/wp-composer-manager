<?php

declare(strict_types=1);

namespace Rwsite\ComposerWpEngine\Tests;

use PHPUnit\Framework\TestCase;
use Rwsite\ComposerWpEngine\Process\NativeProcessRunner;

final class NativeProcessRunnerTest extends TestCase
{
    public function test_it_runs_argv_without_shell_interpolation_and_captures_output(): void
    {
        $runner = new NativeProcessRunner();
        $payload = 'semicolon; $(touch should-not-exist)';
        $result = $runner->run([PHP_BINARY, '-r', 'echo $argv[1];', $payload], getcwd(), 5);

        self::assertSame(0, $result->exitCode);
        self::assertSame($payload, $result->stdout);
        self::assertFileDoesNotExist(getcwd() . '/should-not-exist');
    }

    public function test_it_returns_nonzero_exit_codes_and_standard_error(): void
    {
        $result = (new NativeProcessRunner())->run([
            PHP_BINARY,
            '-r',
            'fwrite(STDERR, "failed"); exit(7);',
        ], getcwd(), 5);

        self::assertSame(7, $result->exitCode);
        self::assertSame('failed', $result->stderr);
    }

    public function test_it_stops_processes_after_the_timeout(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('timed out');

        (new NativeProcessRunner())->run([PHP_BINARY, '-r', 'usleep(1500000);'], getcwd(), 1);
    }
}
