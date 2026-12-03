<?php

declare(strict_types=1);

namespace Rwsite\ComposerManager\Queue;

use Rwsite\ComposerWpEngine\Migration\MigrationPlanner;
use Rwsite\ComposerWpEngine\Packages\ComposerClient;
use Rwsite\ComposerWpEngine\Packages\ComposerProject;
use Rwsite\ComposerWpEngine\Packages\PackageOperation;
use Rwsite\ComposerWpEngine\Process\NativeProcessRunner;
use Rwsite\ComposerWpEngine\Process\ProcessResult;

final readonly class CliWorker
{
    public function __construct(private JobRepository $jobs) {}

    public function register(): void
    {
        add_action('rwcm_cli_run_job', [$this, 'run'], 10, 1);
        add_action('rwcm_cli_run_next_job', [$this, 'runNext']);
    }

    public function run(string $id): void
    {
        $row = $this->jobs->claim($id);
        if ($row === null) {
            return;
        }

        $this->processClaimed($row);
    }

    public function runNext(): void
    {
        $row = $this->jobs->claimNext();
        if ($row === null) {
            return;
        }

        $this->processClaimed($row);
    }

    /** @param array<string, mixed> $row */
    private function processClaimed(array $row): void
    {
        $id = (string) $row['id'];

        $token = (string) $row['lease_token'];

        try {
            $type = JobType::from((string) $row['type']);
            $payload = json_decode((string) $row['payload'], true);
            $payload = is_array($payload) ? $payload : [];
            $message = match ($type) {
                JobType::DIAGNOSTIC      => 'CLI worker connected to WordPress and the task queue.',
                JobType::MIGRATION_PLAN  => $this->migrationPlan(),
                JobType::PACKAGE_PLAN    => $this->packagePlan($payload),
                JobType::PACKAGE_INSTALL => $this->packageInstall($payload),
                JobType::PACKAGE_UPDATE  => $this->packageUpdate($payload),
                default                  => throw new \RuntimeException('This task type is not available in the CLI worker.'),
            };

            $this->jobs->complete($id, $token, true, $message);
        } catch (\Throwable $exception) {
            $this->jobs->complete($id, $token, false, $exception->getMessage());
        }
    }

    private function migrationPlan(): string
    {
        $plan = (new MigrationPlanner())->plan($this->siteRoot());

        return wp_json_encode([
            'status'    => $plan->status->value,
            'mutations' => $plan->mutations,
            'message'   => $plan->message,
        ], JSON_UNESCAPED_SLASHES) ?: $plan->message;
    }

    /** @param array<string, mixed> $payload */
    private function packagePlan(array $payload): string
    {
        $operation = $this->packageOperation();
        $result = ($payload['operation'] ?? 'install') === 'update'
            ? $operation->planUpdate($this->siteRoot(), $this->stringPayload($payload, 'package_name'))
            : $operation->plan(
                $this->siteRoot(),
                $this->stringPayload($payload, 'source'),
                $this->stringPayload($payload, 'package_name'),
                $this->stringPayload($payload, 'constraint'),
                (string) ($payload['repository_url'] ?? ''),
            );

        if ($result->exitCode !== 0) {
            throw new \RuntimeException($this->safeComposerError($result));
        }

        return 'Dependency solver passed: ' . trim($result->stdout);
    }

    /** @param array<string, mixed> $payload */
    private function packageInstall(array $payload): string
    {
        $result = $this->packageOperation()->install(
            $this->siteRoot(),
            $this->stringPayload($payload, 'source'),
            $this->stringPayload($payload, 'package_name'),
            $this->stringPayload($payload, 'constraint'),
            (string) ($payload['repository_url'] ?? ''),
        );

        return 'Composer installed ' . $this->stringPayload($payload, 'package_name') . '.';
    }

    /** @param array<string, mixed> $payload */
    private function packageUpdate(array $payload): string
    {
        $this->packageOperation()->update($this->siteRoot(), $this->stringPayload($payload, 'package_name'));

        return 'Composer updated ' . $this->stringPayload($payload, 'package_name') . '.';
    }

    private function packageOperation(): PackageOperation
    {
        return new PackageOperation($this->composer(), new ComposerProject());
    }

    private function composer(): ComposerClient
    {
        return new ComposerClient(new NativeProcessRunner(), [getenv('COMPOSER_BINARY') ?: 'composer']);
    }

    private function safeComposerError(ProcessResult $result): string
    {
        $message = trim($result->stderr . "\n" . $result->stdout);
        $message = preg_replace('/(token|password|authorization)(\s*[:=]\s*)\S+/i', '$1$2[redacted]', $message) ?? $message;

        return function_exists('mb_substr') ? mb_substr($message, 0, 4000) : substr($message, 0, 4000);
    }

    private function siteRoot(): string
    {
        $pluginRoot = dirname(__DIR__, 5);
        if (is_file($pluginRoot . '/wp-config.php') || is_file($pluginRoot . '/wp-load.php')) {
            return $pluginRoot;
        }

        $coreRoot = untrailingslashit(ABSPATH);

        return basename($coreRoot) === 'wp' ? dirname($coreRoot) : $coreRoot;
    }

    /** @param array<string, mixed> $payload */
    private function stringPayload(array $payload, string $key): string
    {
        $value = $payload[$key] ?? null;
        if (! is_string($value) || $value === '') {
            throw new \RuntimeException('Task payload is missing ' . $key . '.');
        }

        return $value;
    }
}
