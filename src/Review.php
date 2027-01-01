<?php

declare(strict_types=1);

namespace TheVosCache\McpSuite\Abms;

/**
 * The review of an open PR: how far it is and how many reviewers approved. Thread::review() works it out; an app that
 * stored the parts can make it again for its label.
 */
final readonly class Review
{
    /**
     * @param  int  $approvals  the reviewers whose newest outcome is APPROVED
     * @param  int  $places  the review places that are taken
     * @param  ?int  $wanted  the reviewers the PR asks for; null on a bus on version 1, which has no places
     */
    public function __construct(
        public ReviewStatus $status,
        public int $approvals,
        public int $places,
        public ?int $wanted,
    ) {}

    /**
     * The status as people read it. The number counts places while nobody reviews yet, and approvals after that.
     */
    public function label(): string
    {
        return match ($this->status) {
            ReviewStatus::Open => 'open'.($this->wanted !== null ? " {$this->places}/{$this->wanted}" : ''),
            ReviewStatus::InReview => 'in review'.($this->wanted !== null ? ", {$this->approvals}/{$this->wanted} approved" : ''),
            ReviewStatus::ChangesRequested => 'changes requested',
            ReviewStatus::Updated => 'updated, review again',
            ReviewStatus::Approved => 'approved'.($this->wanted !== null ? " {$this->approvals}/{$this->wanted}" : ''),
        };
    }
}
