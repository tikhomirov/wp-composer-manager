<?php

declare(strict_types=1);

namespace Rwsite\ComposerWpEngine\Cli;

use Rwsite\ComposerWpEngine\Migration\MigrationPlanner;
use Rwsite\ComposerWpEngine\Packages\PackageReference;

final readonly class Application
{
    /** @param list<string> $arguments */
    public function run(array $arguments): int
    {
        $command = array_shift($arguments) ?? '';

        try {
            return match ($command) {
                '--version', 'version' => $this->version(),
                'package:validate'     => $this->validatePackage($this->options($arguments)),
                'migration:plan'       => $this->migrationPlan($this->options($arguments)),
                'queue:work'           => $this->queueWork($this->options($arguments)),
                default                => $this->usage(),
            };
        } catch (\Throwable $exception) {
            fwrite(STDERR, $exception->getMessage() . PHP_EOL);

            return 2;
        }
    }

    private function version(): int
    {
        fwrite(STDOUT, "0.1.0\n");

        return 0;
    }

    /** @param array<string, string> $options */
    private function validatePackage(array $options): int
    {
        $source = $options['source'] ?? '';
        $identifier = $options['identifier'] ?? '';
        $reference = match ($source) {
            'packagist'         => PackageReference::packagist($identifier),
            'github'            => PackageReference::github($identifier),
            'wpackagist-plugin' => PackageReference::wordpressPlugin($identifier),
            'wpackagist-theme'  => PackageReference::wordpressTheme($identifier),
            default             => throw new \InvalidArgumentException('Package source is not supported.'),
        };

        $this->writeJson([
            'source'     => $reference->source->value,
            'identifier' => $reference->identifier,
        ]);

        return 0;
    }

    /** @param array<string, string> $options */
    private function migrationPlan(array $options): int
    {
        $root = $options['root'] ?? '';

        if ($root === '') {
            throw new \InvalidArgumentException('Pass --root=/absolute/path/to/site.');
        }

        $plan = (new MigrationPlanner())->plan($root);
        $this->writeJson([
            'status'    => $plan->status->value,
            'mutations' => $plan->mutations,
            'message'   => $plan->message,
        ]);

        return $plan->status === \Rwsite\ComposerWpEngine\Migration\MigrationStatus::UNSUPPORTED ? 3 : 0;
    }

    /** @param array<string, string> $options */
    private function queueWork(array $options): int
    {
        $root = realpath($options['root'] ?? '');
        $jobId = $options['job'] ?? '';
        $once = ($options['once'] ?? '') === 'true';

        if ($root === false || ! is_dir($root)) {
            throw new \InvalidArgumentException('Pass --root=/absolute/path/to/site.');
        }

        if ($jobId !== '' && ! preg_match('/^[a-f0-9-]{36}$/i', $jobId)) {
            throw new \InvalidArgumentException('Pass a valid --job UUID.');
        }

        if ($jobId === '' && ! $once) {
            throw new \InvalidArgumentException('Pass --job=<UUID> or --once=true.');
        }

        $wpLoad = is_file($root . '/wp/wp-load.php') ? $root . '/wp/wp-load.php' : $root . '/wp-load.php';
        if (! is_file($wpLoad)) {
            throw new \InvalidArgumentException('WordPress bootstrap was not found under the site root.');
        }

        $_SERVER['HTTP_HOST'] ??= 'localhost';
        $_SERVER['REQUEST_METHOD'] ??= 'GET';
        $_SERVER['SERVER_NAME'] ??= 'localhost';
        $_SERVER['REQUEST_URI'] ??= '/';
        chdir($root);
        require_once $wpLoad;

        if (! function_exists('do_action')) {
            throw new \InvalidArgumentException('WordPress did not initialize its action system.');
        }

        if ($jobId !== '') {
            do_action('rwcm_cli_run_job', $jobId);
        } else {
            do_action('rwcm_cli_run_next_job');
        }
        fwrite(STDOUT, "Job dispatched to WordPress worker.\n");

        return 0;
    }

    /** @param list<string> $arguments
     * @return array<string, string>
     */
    private function options(array $arguments): array
    {
        $options = [];

        foreach ($arguments as $argument) {
            if (! preg_match('/^--([a-z][a-z0-9-]*)=(.*)$/', $argument, $matches)) {
                throw new \InvalidArgumentException('Options must use --name=value format.');
            }

            if (isset($options[$matches[1]])) {
                throw new \InvalidArgumentException('Duplicate option: --' . $matches[1]);
            }

            $options[$matches[1]] = $matches[2];
        }

        return $options;
    }

    /** @param array<string, mixed> $data */
    private function writeJson(array $data): void
    {
        try {
            fwrite(STDOUT, json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . PHP_EOL);
        } catch (\JsonException $exception) {
            throw new \InvalidArgumentException('Could not encode the command result.', previous: $exception);
        }
    }

    private function usage(): int
    {
        fwrite(STDERR, "Usage: wp-composer <version|doctor|migration:plan|package:validate|queue:work> [--option=value]\n");

        return 64;
    }
}
