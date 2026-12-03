<?php

declare(strict_types=1);

namespace Rwsite\ComposerWpEngine\Tests;

use PHPUnit\Framework\TestCase;

final class CliApplicationTest extends TestCase
{
    public function test_it_normalizes_a_valid_package_reference_as_json(): void
    {
        $result = $this->runCli('package:validate', '--source=packagist', '--identifier=PSR/Log');

        self::assertSame(0, $result['exit']);
        self::assertSame('psr/log', json_decode($result['stdout'], true, flags: JSON_THROW_ON_ERROR)['identifier']);
    }

    public function test_it_refuses_an_invalid_package_reference(): void
    {
        $result = $this->runCli('package:validate', '--source=github', '--identifier=https://example.com/evil/repo');

        self::assertNotSame(0, $result['exit']);
        self::assertStringContainsString('GitHub source', $result['stderr']);
    }

    public function test_it_emits_a_read_only_plan_for_an_existing_target_layout(): void
    {
        $root = sys_get_temp_dir() . '/rwsite-composer-cli-' . bin2hex(random_bytes(6));
        mkdir($root . '/wp', 0770, true);
        file_put_contents($root . '/wp/wp-settings.php', '<?php');

        try {
            $result = $this->runCli('migration:plan', '--root=' . $root);
            $plan = json_decode($result['stdout'], true, flags: JSON_THROW_ON_ERROR);

            self::assertSame(0, $result['exit']);
            self::assertSame('already_migrated', $plan['status']);
            self::assertSame([], $plan['mutations']);
        } finally {
            unlink($root . '/wp/wp-settings.php');
            rmdir($root . '/wp');
            rmdir($root);
        }
    }

    public function test_it_bootstraps_wordpress_and_dispatches_a_queue_job(): void
    {
        $root = sys_get_temp_dir() . '/rwsite-composer-worker-' . bin2hex(random_bytes(6));
        mkdir($root, 0770, true);
        file_put_contents($root . '/wp-load.php', '<?php function do_action($hook, $id): void { file_put_contents(__DIR__ . "/called", $hook . ":" . $id); }');
        $id = '84e7be68-1441-45f1-bc18-4c4172e949d0';

        try {
            $result = $this->runCli('queue:work', '--root=' . $root, '--job=' . $id);

            self::assertSame(0, $result['exit']);
            self::assertSame('rwcm_cli_run_job:' . $id, file_get_contents($root . '/called'));
        } finally {
            if (is_file($root . '/called')) {
                unlink($root . '/called');
            }
            unlink($root . '/wp-load.php');
            rmdir($root);
        }
    }

    public function test_it_runs_one_pending_queue_job_when_no_identifier_is_given(): void
    {
        $root = sys_get_temp_dir() . '/rwsite-composer-worker-' . bin2hex(random_bytes(6));
        mkdir($root, 0770, true);
        file_put_contents($root . '/wp-load.php', '<?php function do_action($hook): void { file_put_contents(__DIR__ . "/called", $hook); }');

        try {
            $result = $this->runCli('queue:work', '--root=' . $root, '--once=true');

            self::assertSame(0, $result['exit']);
            self::assertSame('rwcm_cli_run_next_job', file_get_contents($root . '/called'));
        } finally {
            if (is_file($root . '/called')) {
                unlink($root . '/called');
            }
            unlink($root . '/wp-load.php');
            rmdir($root);
        }
    }

    /** @return array{exit: int, stdout: string, stderr: string} */
    private function runCli(string ...$arguments): array
    {
        $command = array_merge([PHP_BINARY, dirname(__DIR__) . '/bin/wp-composer'], $arguments);
        $process = proc_open($command, [
            0 => ['file', '/dev/null', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ], $pipes, dirname(__DIR__));

        self::assertIsResource($process);
        $stdout = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[2]);

        return [
            'exit'   => proc_close($process),
            'stdout' => (string) $stdout,
            'stderr' => (string) $stderr,
        ];
    }
}
