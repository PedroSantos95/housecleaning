<?php

namespace App\Enums;

/**
 * Where a proposal for the points of a task stands. Only an open one can
 * change, and it changes once.
 */
enum ProposalStatus: string
{
    case Open = 'open';
    case Accepted = 'accepted';
    case Declined = 'declined';
    /** The task was deactivated before the admin decided. */
    case Closed = 'closed';
    /** The same member sent another one. Not shown. */
    case Replaced = 'replaced';
}
