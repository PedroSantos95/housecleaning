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
