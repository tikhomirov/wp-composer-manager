<?php

declare(strict_types=1);

namespace Rwsite\ComposerWpEngine\Process;

final class NativeProcessRunner implements ProcessRunner
{
    public function run(array $command, string $workingDirectory, int $timeoutSeconds = 120): ProcessResult
    {
        if ($command === [] || ! is_dir($workingDirectory)) {
            throw new \RuntimeException('A command and an existing working directory are required.');
        }

        if (! function_exists('proc_open')) {
            throw new \RuntimeException('PHP proc_open is disabled; configure a CLI cron worker.');
        }

        $process = proc_open($command, [
            0 => ['file', '/dev/null', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ], $pipes, $workingDirectory, null, ['bypass_shell' => true]);

        if (! is_resource($process)) {
            throw new \RuntimeException('Could not start the requested process.');
        }

        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $stdout = '';
        $stderr = '';
        $startedAt = microtime(true);
        $exitCode = -1;

        while (true) {
            $status = proc_get_status($process);
            if (! $status['running']) {
                $exitCode = (int) $status['exitcode'];
                break;
            }

            if (microtime(true) - $startedAt > max(1, $timeoutSeconds)) {
                proc_terminate($process, 15);
                usleep(100_000);
                proc_terminate($process, 9);
                foreach ($pipes as $pipe) {
                    if (is_resource($pipe)) {
                        fclose($pipe);
                    }
                }
                proc_close($process);
                throw new \RuntimeException('Process timed out after ' . max(1, $timeoutSeconds) . ' seconds.');
            }

            $read = array_values(array_filter($pipes, 'is_resource'));
            $write = null;
            $except = null;
            if ($read !== []) {
                @stream_select($read, $write, $except, 0, 100_000);
                foreach ($read as $pipe) {
                    $chunk = stream_get_contents($pipe);
                    if ($chunk !== false && $chunk !== '') {
                        if ($pipe === $pipes[1]) {
                            $stdout .= $chunk;
                        } else {
                            $stderr .= $chunk;
                        }
                    }
                }
            }
        }

        foreach ([1 => &$stdout, 2 => &$stderr] as $index => &$buffer) {
            $remaining = stream_get_contents($pipes[$index]);
            if ($remaining !== false) {
                $buffer .= $remaining;
            }
            fclose($pipes[$index]);
        }
        unset($buffer);

        $closeCode = proc_close($process);
        if ($exitCode < 0) {
            $exitCode = $closeCode;
        }

        return new ProcessResult($exitCode, $stdout, $stderr);
    }
}
