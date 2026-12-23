<?php

namespace App\Enums;

/**
 * Why a link does not let a person join. Each case has its copy under
 * `invitation.<value>_title` and `invitation.<value>_text`.
 */
enum InvitationRefusal: string
{
    case Unknown = 'unknown';
    case Used = 'used';
    case Revoked = 'revoked';
    case Expired = 'expired';
    case AlreadyMember = 'already_member';
    case Full = 'full';
}
