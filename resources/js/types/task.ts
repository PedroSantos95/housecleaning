import type { MemberColor } from './household';

/** The cases of `App\Enums\TaskFrequency`, in days. */
export type TaskInterval = 1 | 7 | 15 | 30 | 90;

export type Task = {
    id: number;
    name: string;
    emoji: string | null;
    points: number;
    interval_days: TaskInterval;
};

/** A task in a list, with its last completion. Days are like `2027-01-05`. */
export type ListedTask = Task & {
    /** What it is worth today on top of its points, for being overdue. */
    bonus_points: number;
    last_done_on: string | null;
    last_done_by: string | null;
    next_due_on: string;
};

/** An active task in Tarefas, with the open proposal of the signed-in member. */
export type ActiveTask = ListedTask & {
    own_proposal: Pick<PointsProposal, 'points' | 'reason'> | null;
};

/** Other points for a task. The status is a case of `App\Enums\ProposalStatus`. */
export type PointsProposal = {
    id: number;
    points: number;
    reason: string | null;
    status: 'open' | 'accepted' | 'declined' | 'closed';
    task_name: string;
    task_emoji: string | null;
    /** What the task is worth now. */
    task_points: number;
    member_name: string;
    decided_by_name: string | null;
    decided_on: string | null;
};

/** A record in the recent activity, from `CompletionReport::recentActivity()`. */
export type ActivityRecord = Omit<ListedCompletion, 'done_on'> & {
    member_color: MemberColor;
    member_emoji: string | null;
    /** The day it is for, when it was entered after it. */
    for_day: string | null;
    minutes_ago: number;
};

/** A task in Hoje. */
export type DueTask = Pick<
    ListedTask,
    'id' | 'name' | 'emoji' | 'points' | 'bonus_points' | 'next_due_on'
>;

/** A record of this month, with the name and the points it copied. */
export type ListedCompletion = Pick<
    Task,
    'id' | 'name' | 'emoji' | 'points'
> & {
    /** The part of `points` that was a bonus. */
    bonus_points: number;
    done_on: string;
    member_name: string;
    /** Who entered it, when it was not the member who earned the points. */
    logged_by_name: string | null;
};

/** The groups of `CompletionReport::dueTasks()`, each in the order to show. */
export type DueGroups = Record<'overdue' | 'today' | 'upcoming', DueTask[]>;
