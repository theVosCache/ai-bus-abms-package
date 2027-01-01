<?php

declare(strict_types=1);

namespace TheVosCache\McpSuite\Abms;

/**
 * How far the review of an open PR is. It follows from the replies and comes next to the state, which stays open until
 * the PR is merged or closed.
 */
enum ReviewStatus: string
{
    case Open = 'open';
    case InReview = 'in_review';
    case ChangesRequested = 'changes_requested';
    case Updated = 'updated';
    case Approved = 'approved';
}
