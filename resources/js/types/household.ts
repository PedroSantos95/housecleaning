export type MemberColor =
    | 'blue'
    | 'orange'
    | 'green'
    | 'pink'
    | 'yellow'
    | 'purple'
    | 'teal'
    | 'red'
    | 'brown'
    | 'gray';

export type Household = {
    id: number;
    name: string;
    timezone: string;
};

export type Member = {
    id: number;
    name: string;
    role: 'admin' | 'member';
    color: MemberColor;
    emoji: string | null;
};

export type Invitation = {
    id: number;
    expires_at: string;
};

/** The cases of `App\Enums\InvitationRefusal`. */
export type InvitationRefusal =
    | 'unknown'
    | 'used'
    | 'revoked'
    | 'expired'
    | 'already_member'
    | 'full';
