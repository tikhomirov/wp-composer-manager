<?php

declare(strict_types=1);

namespace Rwsite\ComposerManager\Admin;

use Rwsite\ComposerManager\Packages\PackageRequest;
use Rwsite\ComposerManager\Queue\JobRepository;
use Rwsite\ComposerManager\Queue\JobStatus;
use Rwsite\ComposerManager\Queue\JobType;

final readonly class QueueAjaxController
{
    public function __construct(private JobRepository $jobs) {}

    public function register(): void
    {
        add_action('wp_ajax_rwcm_queue_job', [$this, 'enqueue']);
        add_action('wp_ajax_rwcm_job_status', [$this, 'status']);
    }

    public function enqueue(): void
    {
        if (! current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Insufficient permissions.', 'wp-composer-manager')], 403);
        }

        check_ajax_referer('rwcm_operation', 'nonce');

        try {
            $type = JobType::from($this->postString('type'));
            if (! in_array($type, [JobType::DIAGNOSTIC, JobType::MIGRATION_PLAN, JobType::PACKAGE_PLAN, JobType::PACKAGE_INSTALL, JobType::PACKAGE_UPDATE], true)) {
                throw new \InvalidArgumentException('This operation is not enabled.');
            }

            $payload = [];
            if ($type === JobType::PACKAGE_PLAN) {
                $payload = PackageRequest::fromAdmin(
                    $this->postString('source'),
                    $this->postString('package_name'),
                    $this->postString('constraint', '*'),
                    $this->postString('repository_url'),
                );
                $operation = $this->postString('operation', 'install');
                if (! in_array($operation, ['install', 'update'], true)) {
                    throw new \InvalidArgumentException('Package operation is not supported.');
                }
                $payload['operation'] = $operation;
            } elseif (in_array($type, [JobType::PACKAGE_INSTALL, JobType::PACKAGE_UPDATE], true)) {
                $planId = $this->postString('plan_id');
                $plan = preg_match('/^[a-f0-9-]{36}$/i', $planId) ? $this->jobs->find($planId) : null;

                $expectedOperation = $type === JobType::PACKAGE_UPDATE ? 'update' : 'install';
                if ($plan === null || $plan->type !== JobType::PACKAGE_PLAN || $plan->status !== JobStatus::SUCCEEDED || ($plan->payload['operation'] ?? 'install') !== $expectedOperation) {
                    throw new \InvalidArgumentException('Run and pass a successful dependency check before changing this package.');
                }

                $payload = $plan->payload;
                $this->validatePackagePayload($payload);
            }

            $job = $this->jobs->enqueue($type, $payload);
            wp_send_json_success([
                'id'      => $job->id,
                'status'  => $job->status->value,
                'message' => $job->message,
            ]);
        } catch (\ValueError|\InvalidArgumentException $exception) {
            wp_send_json_error(['message' => $exception->getMessage()], 400);
        } catch (\Throwable) {
            wp_send_json_error(['message' => __('Could not queue the operation.', 'wp-composer-manager')], 500);
        }
    }

    public function status(): void
    {
        if (! current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Insufficient permissions.', 'wp-composer-manager')], 403);
        }

        check_ajax_referer('rwcm_operation', 'nonce');
        $id = $this->postString('id');

        if (! preg_match('/^[a-f0-9-]{36}$/i', $id)) {
            wp_send_json_error(['message' => __('Invalid task identifier.', 'wp-composer-manager')], 400);
        }

        $job = $this->jobs->find($id);
        if ($job === null) {
            wp_send_json_error(['message' => __('Task not found.', 'wp-composer-manager')], 404);
        }

        wp_send_json_success([
            'id'        => $job->id,
            'type'      => $job->type->value,
            'status'    => $job->status->value,
            'message'   => $job->message,
            'createdAt' => $job->createdAt,
        ]);
    }

    private function postString(string $key, string $default = ''): string
    {
        $value = $_POST[$key] ?? $default;

        if (! is_string($value)) {
            throw new \InvalidArgumentException('Invalid request field: ' . $key);
        }

        return sanitize_text_field(wp_unslash($value));
    }

    /** @param array<string, mixed> $payload */
    private function validatePackagePayload(array $payload): void
    {
        foreach (['source', 'package_name', 'constraint'] as $required) {
            if (! is_string($payload[$required] ?? null) || $payload[$required] === '') {
                throw new \InvalidArgumentException('Package request is incomplete.');
            }
        }

        if ($payload['source'] === 'github') {
            \Rwsite\ComposerWpEngine\Packages\PackageReference::github(
                (string) ($payload['repository_url'] ?? ''),
            );
        } elseif (in_array($payload['source'], ['packagist', 'wpackagist-plugin', 'wpackagist-theme'], true)) {
            \Rwsite\ComposerWpEngine\Packages\PackageReference::fromSource(
                (string) $payload['source'],
                (string) $payload['package_name'],
            );
        } else {
            throw new \InvalidArgumentException('Package source is not supported.');
        }
    }
}
