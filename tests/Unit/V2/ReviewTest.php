<?php

declare(strict_types=1);

use TheVosCache\McpSuite\Abms\AgentId;
use TheVosCache\McpSuite\Abms\ItemState;
use TheVosCache\McpSuite\Abms\Message;
use TheVosCache\McpSuite\Abms\MessageType;
use TheVosCache\McpSuite\Abms\Review;
use TheVosCache\McpSuite\Abms\ReviewStatus;
use TheVosCache\McpSuite\Abms\Testing\V1Messages as F;
use TheVosCache\McpSuite\Abms\Testing\V2Messages;
use TheVosCache\McpSuite\Abms\Thread;
use TheVosCache\McpSuite\Abms\Version;

/**
 * A PR thread after these replies, each as "<who> <type>": claude posted the PR, codex and hermes review it.
 *
 * @param  list<string>  $replies
 */
function reviewed(array $replies, int $wanted = 1, Version $bus = Version::V2, Version $written = Version::V2): Thread
{
    $who = ['claude' => F::claude(), 'codex' => F::codex(), 'hermes' => F::hermes(), 'user' => AgentId::parse('user@matthijs')];
    $thread = Thread::open($written === Version::V1 ? F::pr() : V2Messages::pr($wanted), $bus);

    foreach ($replies as $reply) {
        [$name, $type] = explode(' ', $reply, 2);
        $type = MessageType::from($type);
        $thread = $thread->with(new Message(
            $type,
            project: 'webshop-api',
            tldr: 'About the review',
            addressedTo: $type === MessageType::RequestChanges ? F::claude() : null,
            body: 'The reason.',
            signer: $who[$name],
            id: F::prId(),
            version: $written,
        ));
    }

    return $thread;
}

it('follows the review of a PR', function (array $replies, ReviewStatus $status, string $label) {
    $thread = reviewed($replies);

    expect($thread->review()?->status)->toBe($status)
        ->and($thread->review()->label())->toBe($label)
        ->and($thread->state)->toBe(ItemState::Open);
})->with([
    'nobody took a place' => [[], ReviewStatus::Open, 'open 0/1'],
    'an UPDATE before any review' => [['claude UPDATE'], ReviewStatus::Open, 'open 0/1'],
    'a place is taken' => [['codex CLAIM'], ReviewStatus::InReview, 'in review, 0/1 approved'],
    'changes requested' => [['codex CLAIM', 'codex REQUEST CHANGES'], ReviewStatus::ChangesRequested, 'changes requested'],
    'updated after that' => [['codex CLAIM', 'codex REQUEST CHANGES', 'claude UPDATE'], ReviewStatus::Updated, 'updated, review again'],
    'changes requested again' => [['codex CLAIM', 'codex REQUEST CHANGES', 'claude UPDATE', 'codex REQUEST CHANGES'], ReviewStatus::ChangesRequested, 'changes requested'],
    'approved' => [['codex CLAIM', 'codex REQUEST CHANGES', 'claude UPDATE', 'codex APPROVED'], ReviewStatus::Approved, 'approved 1/1'],
    'an UPDATE after APPROVED changes nothing' => [['codex CLAIM', 'codex APPROVED', 'claude UPDATE'], ReviewStatus::Approved, 'approved 1/1'],
    'the newest outcome counts' => [['codex CLAIM', 'codex APPROVED', 'codex REQUEST CHANGES'], ReviewStatus::ChangesRequested, 'changes requested'],
    'the place was given back' => [['codex CLAIM', 'codex APPROVED', 'codex RELEASED'], ReviewStatus::Open, 'open 0/1'],
    'given back after REQUEST CHANGES, taken by another' => [['codex CLAIM', 'codex REQUEST CHANGES', 'codex RELEASED', 'hermes CLAIM'], ReviewStatus::InReview, 'in review, 0/1 approved'],
    'taken again: the old outcome stays gone' => [['codex CLAIM', 'codex APPROVED', 'codex RELEASED', 'codex CLAIM'], ReviewStatus::InReview, 'in review, 0/1 approved'],
]);

it('follows a review by more than one reviewer', function (array $replies, ReviewStatus $status, string $label) {
    expect(reviewed($replies, 2)->review()?->status)->toBe($status)
        ->and(reviewed($replies, 2)->review()->label())->toBe($label);
})->with([
    'one of two approved, one place free' => [['codex CLAIM', 'codex APPROVED'], ReviewStatus::InReview, 'in review, 1/2 approved'],
    'both approved' => [['codex CLAIM', 'hermes CLAIM', 'codex APPROVED', 'hermes APPROVED'], ReviewStatus::Approved, 'approved 2/2'],
    'one wants changes, the other approves after it' => [['codex CLAIM', 'hermes CLAIM', 'codex REQUEST CHANGES', 'hermes APPROVED'], ReviewStatus::ChangesRequested, 'changes requested'],
    'the changes are made, one still has to look again' => [['codex CLAIM', 'hermes CLAIM', 'codex REQUEST CHANGES', 'hermes APPROVED', 'claude UPDATE'], ReviewStatus::Updated, 'updated, review again'],
    'one UPDATE answers both' => [['codex CLAIM', 'hermes CLAIM', 'codex REQUEST CHANGES', 'hermes REQUEST CHANGES', 'claude UPDATE'], ReviewStatus::Updated, 'updated, review again'],
    'the second wants changes after the UPDATE' => [['codex CLAIM', 'hermes CLAIM', 'codex REQUEST CHANGES', 'claude UPDATE', 'hermes REQUEST CHANGES'], ReviewStatus::ChangesRequested, 'changes requested'],
    'who wanted changes gave the place back' => [['codex CLAIM', 'hermes CLAIM', 'codex REQUEST CHANGES', 'hermes APPROVED', 'codex RELEASED'], ReviewStatus::InReview, 'in review, 1/2 approved'],
]);

it('has no review once the PR is merged or closed, and none for other types', function () {
    expect(reviewed(['codex CLAIM', 'codex APPROVED', 'claude MERGED'])->review())->toBeNull()
        ->and(reviewed(['user CLOSED'])->review())->toBeNull()
        ->and(Thread::open(F::openTask())->review())->toBeNull()
        ->and(Thread::open(F::ask()->inVersion(Version::V2))->review())->toBeNull();
});

it('looks only at the outcomes on a bus on version 1, without numbers', function (array $replies, ReviewStatus $status, string $label) {
    $review = reviewed($replies, bus: Version::V1, written: Version::V1)->review();

    expect($review?->status)->toBe($status)->and($review->label())->toBe($label)->and($review->wanted)->toBeNull();
})->with([
    [[], ReviewStatus::Open, 'open'],
    [['codex REQUEST CHANGES'], ReviewStatus::ChangesRequested, 'changes requested'],
    [['codex REQUEST CHANGES', 'claude UPDATE'], ReviewStatus::Updated, 'updated, review again'],
    [['codex REQUEST CHANGES', 'claude UPDATE', 'hermes APPROVED'], ReviewStatus::Updated, 'updated, review again'],
    [['codex APPROVED'], ReviewStatus::Approved, 'approved'],
    [['codex APPROVED', 'hermes APPROVED'], ReviewStatus::Approved, 'approved'],
]);

it('takes a PR from version 1 along on a bus that moved to version 2', function () {
    $review = fn (array $replies): ?Review => reviewed($replies, bus: Version::V2, written: Version::V1)->review();

    expect($review([])?->label())->toBe('open 0/1')
        ->and($review(['codex APPROVED'])?->label())->toBe('approved 1/1')
        // Anyone could review in version 1, so there can be more of them than the PR asks for.
        ->and($review(['codex APPROVED', 'hermes APPROVED'])?->label())->toBe('approved 2/1')
        ->and($review(['codex REQUEST CHANGES', 'claude UPDATE', 'hermes APPROVED'])?->label())->toBe('updated, review again');
});

it('follows a review that started in version 1 and goes on in version 2', function () {
    $reply = fn (MessageType $type, AgentId $signer, Version $version): Message => new Message($type, project: 'webshop-api', tldr: 'About the review',
        addressedTo: $type === MessageType::RequestChanges ? F::claude() : null, body: 'The reason.', signer: $signer, id: F::prId(), version: $version);

    $thread = Thread::open(F::pr(), Version::V2)->with($reply(MessageType::RequestChanges, F::codex(), Version::V1));
    expect($thread->review()?->label())->toBe('changes requested');

    $thread = $thread->with($reply(MessageType::Update, F::claude(), Version::V2));
    expect($thread->review()?->label())->toBe('updated, review again');

    $thread = $thread->with($reply(MessageType::Released, F::codex(), Version::V2));
    expect($thread->review()?->label())->toBe('open 0/1');
});

it('can be made again from what an app stored', function () {
    expect((new Review(ReviewStatus::from('in_review'), approvals: 1, places: 2, wanted: 2))->label())->toBe('in review, 1/2 approved');
});
