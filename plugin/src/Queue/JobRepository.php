<?php

declare(strict_types=1);

namespace Rwsite\ComposerManager\Queue;

final readonly class JobRepository
{
    private string $table;

    public function __construct(private object $database)
    {
        $this->table = $database->prefix . 'rwcm_jobs';
    }

    public function install(): void
    {
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset = $this->database->get_charset_collate();
        $sql = "CREATE TABLE {$this->table} (
            id char(36) NOT NULL,
            type varchar(32) NOT NULL,
            payload longtext NOT NULL,
            status varchar(20) NOT NULL DEFAULT 'pending',
            lease_token char(64) NULL,
            message text NOT NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY status_created (status, created_at)
        ) {$charset};";
        dbDelta($sql);
        update_option('rwcm_schema_version', '1', false);
    }

    /** @param array<string, scalar|null> $payload */
    public function enqueue(JobType $type, array $payload = []): JobRecord
    {
        $id = wp_generate_uuid4();
        $now = current_time('mysql', true);
        $json = wp_json_encode($payload);

        if (! is_string($json)) {
            throw new \RuntimeException('Could not encode the job payload.');
        }

        $inserted = $this->database->insert($this->table, [
            'id'          => $id,
            'type'        => $type->value,
            'payload'     => $json,
            'status'      => JobStatus::PENDING->value,
            'lease_token' => null,
            'message'     => __('Waiting for the CLI worker.', 'wp-composer-manager'),
            'created_at'  => $now,
            'updated_at'  => $now,
        ], ['%s', '%s', '%s', '%s', null, '%s', '%s', '%s']);

        if ($inserted !== 1) {
            throw new \RuntimeException('Could not add the task to the queue.');
        }

        return $this->find($id) ?? throw new \RuntimeException('The queued task could not be read.');
    }

    public function claim(string $id): ?array
    {
        $token = bin2hex(random_bytes(32));
        $now = current_time('mysql', true);
        $updated = $this->database->query($this->database->prepare(
            "UPDATE {$this->table} SET status = %s, lease_token = %s, message = %s, updated_at = %s WHERE id = %s AND status = %s",
            JobStatus::RUNNING->value,
            $token,
            __('Running in the CLI worker.', 'wp-composer-manager'),
            $now,
            $id,
            JobStatus::PENDING->value,
        ));

        if ((int) $updated !== 1) {
            return null;
        }

        $row = $this->database->get_row($this->database->prepare(
            "SELECT * FROM {$this->table} WHERE id = %s AND lease_token = %s",
            $id,
            $token,
        ), ARRAY_A);

        return is_array($row) ? $row : null;
    }

    public function claimNext(): ?array
    {
        $id = $this->database->get_var(
            "SELECT id FROM {$this->table} WHERE status = 'pending' ORDER BY created_at ASC LIMIT 1",
        );

        return is_string($id) ? $this->claim($id) : null;
    }

    public function complete(string $id, string $token, bool $success, string $message): bool
    {
        $status = $success ? JobStatus::SUCCEEDED : JobStatus::FAILED;
        $updated = $this->database->query($this->database->prepare(
            "UPDATE {$this->table} SET status = %s, message = %s, updated_at = %s WHERE id = %s AND lease_token = %s AND status = %s",
            $status->value,
            sanitize_textarea_field($message),
            current_time('mysql', true),
            $id,
            $token,
            JobStatus::RUNNING->value,
        ));

        return (int) $updated === 1;
    }

    public function find(string $id): ?JobRecord
    {
        $row = $this->database->get_row($this->database->prepare(
            "SELECT id, type, payload, status, message, created_at FROM {$this->table} WHERE id = %s",
            $id,
        ), ARRAY_A);

        if (! is_array($row)) {
            return null;
        }

        $payload = json_decode((string) $row['payload'], true);
        if (! is_array($payload)) {
            $payload = [];
        }

        try {
            return new JobRecord(
                (string) $row['id'],
                JobType::from((string) $row['type']),
                $payload,
                JobStatus::from((string) $row['status']),
                (string) $row['message'],
                (string) $row['created_at'],
            );
        } catch (\ValueError) {
            return null;
        }
    }
}
