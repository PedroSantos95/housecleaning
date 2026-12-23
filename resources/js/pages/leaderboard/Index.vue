<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ChevronDown, Crown, Flame, Trophy } from '@lucide/vue';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import MonthlyPrizeCard from '@/components/MonthlyPrizeCard.vue';
import TaskRow from '@/components/TaskRow.vue';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { getInitials } from '@/composables/useInitials';
import { formatDay, formatMonth } from '@/lib/dates';
import { t } from '@/lib/i18n';
import { memberColorClasses } from '@/lib/memberColors';
import {
    describeDaysLeft,
    formatStreak,
    formatTaskCount,
    formatTimes,
    hasPoints,
} from '@/lib/standings';
import { formatPoints } from '@/lib/tasks';
import { leaderboard, results, tasks } from '@/routes';
import type { DoneTask, ListedStanding, MonthPrize } from '@/types';

const props = defineProps<{
    /** In the order to show. */
    standings: ListedStanding[];
    prize: MonthPrize;
    /** The prize of next month. Null for anyone but the admin. */
    nextPrize: MonthPrize | null;
    canSetPrize: boolean;
    /** The day in the household, which the server works out. */
    today: string;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: t('nav.leaderboard'), href: leaderboard() }],
    },
});

const page = usePage();
const ownId = computed(() => page.props.auth.member?.id);
const hasStarted = computed(() => hasPoints(props.standings));

function countOf(done: DoneTask[]): number {
    return done.reduce((total, task) => total + task.count, 0);
}
</script>

<template>
    <Head :title="t('nav.leaderboard')" />

    <div class="max-w-2xl space-y-6 px-4 py-6">
        <Heading
            class="mb-6!"
            :title="t('nav.leaderboard')"
            :description="`${formatMonth(today)} · ${describeDaysLeft(today)}`"
        />

        <MonthlyPrizeCard
            :prize="prize"
            :next-prize="nextPrize"
            :can-set="canSetPrize"
        />

        <div
            v-if="!hasStarted"
            class="rounded-lg border bg-muted/50 p-4"
            data-test="no-points"
        >
            <div class="flex items-center gap-4">
                <Trophy class="size-8 shrink-0" aria-hidden="true" />
                <div>
                    <p class="font-medium">
                        {{ t('leaderboard.empty_title') }}
                    </p>
                    <p class="text-sm text-muted-foreground">
                        {{ t('leaderboard.empty_description') }}
                    </p>
                </div>
            </div>
            <Button as-child class="mt-4 h-11 w-full">
                <Link :href="tasks()">{{ t('today.go_to_tasks') }}</Link>
            </Button>
        </div>

        <ol class="divide-y overflow-hidden rounded-lg border">
            <Collapsible
                v-for="standing in standings"
                :key="standing.id"
                as="li"
                :class="{ 'bg-accent': standing.id === ownId }"
                :aria-current="standing.id === ownId ? 'true' : undefined"
                data-test="standing"
            >
                <CollapsibleTrigger
                    class="group flex min-h-16 w-full items-center gap-3 px-3 py-2 text-left text-sm focus-visible:ring-[3px] focus-visible:ring-ring focus-visible:outline-none focus-visible:ring-inset"
                >
                    <span
                        v-if="hasStarted"
                        class="w-7 shrink-0 text-center font-semibold tabular-nums"
                        data-test="position"
                        >{{
                            t('leaderboard.position', {
                                position: standing.position,
                            })
                        }}</span
                    >
                    <Avatar class="size-10">
                        <AvatarFallback
                            :class="memberColorClasses[standing.color]"
                        >
                            {{ standing.emoji ?? getInitials(standing.name) }}
                        </AvatarFallback>
                    </Avatar>
                    <span class="min-w-0 flex-1">
                        <span class="block font-medium wrap-anywhere">
                            {{ standing.name }}
                            <span
                                v-if="standing.id === ownId"
                                class="font-normal text-muted-foreground"
                                >{{ t('member.you') }}</span
                            >
                        </span>
                        <span
                            class="flex flex-wrap items-center gap-x-2 gap-y-1 text-muted-foreground"
                        >
                            {{ formatTaskCount(countOf(standing.tasks)) }}
                            <span
                                v-if="standing.streak > 0"
                                class="inline-flex items-center gap-1 whitespace-nowrap"
                                data-test="streak"
                            >
                                <Flame
                                    class="size-3.5 shrink-0"
                                    aria-hidden="true"
                                />
                                <span class="sr-only">{{
                                    t('streak.label')
                                }}</span>
                                {{ formatStreak(standing.streak) }}
                            </span>
                            <!-- Opening the row gives their names. -->
                            <span
                                v-if="standing.badges.length > 0"
                                aria-hidden="true"
                                data-test="badge-emojis"
                                >{{
                                    standing.badges
                                        .map(({ emoji }) => emoji)
                                        .join(' ')
                                }}</span
                            >
                            <Badge v-if="standing.isLeader" data-test="leader">
                                <Crown aria-hidden="true" />
                                {{ t('leaderboard.leader') }}
                            </Badge>
                            <Badge
                                v-if="standing.isRemoved"
                                variant="outline"
                                data-test="removed"
                                >{{ t('leaderboard.removed') }}</Badge
                            >
                        </span>
                    </span>
                    <span
                        class="shrink-0 font-semibold tabular-nums"
                        data-test="standing-points"
                        >{{ formatPoints(standing.points) }}</span
                    >
                    <ChevronDown
                        class="size-4 shrink-0 text-muted-foreground transition-transform group-data-[state=open]:rotate-180"
                        aria-hidden="true"
                    />
                </CollapsibleTrigger>
                <CollapsibleContent class="border-t bg-background">
                    <ul
                        v-if="standing.tasks.length > 0"
                        class="divide-y"
                        data-test="breakdown"
                    >
                        <TaskRow
                            v-for="task in standing.tasks"
                            :key="task.id"
                            :task="task"
                            :detail="formatTimes(task.count)"
                        />
                    </ul>
                    <p v-else class="px-3 py-4 text-sm text-muted-foreground">
                        {{ t('leaderboard.nothing_done') }}
                    </p>
                    <section
                        v-if="standing.badges.length > 0"
                        class="border-t px-3 py-3 text-sm"
                        data-test="badges"
                    >
                        <h3 class="font-medium">{{ t('badge.title') }}</h3>
                        <ul class="mt-2 space-y-3">
                            <li
                                v-for="badge in standing.badges"
                                :key="badge.key"
                                class="flex gap-2"
                                data-test="badge"
                            >
                                <span
                                    class="w-7 shrink-0 text-center text-xl"
                                    aria-hidden="true"
                                    >{{ badge.emoji }}</span
                                >
                                <div class="min-w-0">
                                    <p class="font-medium">{{ badge.name }}</p>
                                    <p class="text-muted-foreground">
                                        {{ badge.description }}
                                        {{
                                            t('badge.earned_on', {
                                                day: formatDay(badge.earned_on),
                                            })
                                        }}.
                                    </p>
                                </div>
                            </li>
                        </ul>
                    </section>
                </CollapsibleContent>
            </Collapsible>
        </ol>

        <Button as-child variant="outline" class="h-11 w-full">
            <Link :href="results()" data-test="past-months">{{
                t('result.list_title')
            }}</Link>
        </Button>
    </div>
</template>
