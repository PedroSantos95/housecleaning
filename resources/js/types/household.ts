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

/** The rule for overdue tasks, with the rates of `CompletionService`. */
export type OverdueBonus = {
    enabled: boolean;
    dailyPercent: number;
    maxPercent: number;
};

/** A member the admin can record a task for. */
export type MemberChoice = Pick<Member, 'id' | 'name' | 'color'>;

/** A member in the list on Casa, with what the viewer can do to it. */
export type ListedMember = Member & {
    hasAccount: boolean;
    canUpdate: boolean;
    canRemove: boolean;
};

export type Invitation = {
    id: number;
    /** The member whose place it hands over, in a personal invitation. */
    member_id: number | null;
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
