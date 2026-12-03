<?php

declare(strict_types=1);

namespace Rwsite\ComposerManager\Tests\Queue;

use PHPUnit\Framework\TestCase;
use Rwsite\ComposerManager\Queue\JobStatus;

final class JobStatusTest extends TestCase
{
    public function test_pending_jobs_can_only_be_claimed_once(): void
    {
        self::assertTrue(JobStatus::PENDING->canTransitionTo(JobStatus::RUNNING));
        self::assertFalse(JobStatus::PENDING->canTransitionTo(JobStatus::SUCCEEDED));
        self::assertFalse(JobStatus::PENDING->canTransitionTo(JobStatus::PENDING));
    }

    public function test_running_jobs_finish_or_fail_but_terminal_jobs_cannot_restart(): void
    {
        self::assertTrue(JobStatus::RUNNING->canTransitionTo(JobStatus::SUCCEEDED));
        self::assertTrue(JobStatus::RUNNING->canTransitionTo(JobStatus::FAILED));
        self::assertFalse(JobStatus::SUCCEEDED->canTransitionTo(JobStatus::RUNNING));
        self::assertFalse(JobStatus::FAILED->canTransitionTo(JobStatus::RUNNING));
    }
}
