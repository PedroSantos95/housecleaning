<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Gift, ListChecks, PartyPopper } from '@lucide/vue';
import { computed, watch } from 'vue';
import ActivityList from '@/components/ActivityList.vue';
import CompleteTaskButton from '@/components/CompleteTaskButton.vue';
import DoneByPicker from '@/components/DoneByPicker.vue';
import EmptyPage from '@/components/EmptyPage.vue';
import Heading from '@/components/Heading.vue';
import MonthResultCard from '@/components/MonthResultCard.vue';
import OwnStreak from '@/components/OwnStreak.vue';
import SetPrizeButton from '@/components/SetPrizeButton.vue';
import StandingsSummary from '@/components/StandingsSummary.vue';
import TaskRow from '@/components/TaskRow.vue';
import { Button } from '@/components/ui/button';
import { useDoneBy } from '@/composables/useDoneBy';
import { formatDay } from '@/lib/dates';
import { t } from '@/lib/i18n';
import { hasPoints } from '@/lib/standings';
import { describeDueDistance } from '@/lib/tasks';
import { completions, dashboard, tasks } from '@/routes';
import type {
    ActivityRecord,
    DueGroups,
    MemberChoice,
    MonthPrize,
    MonthResult,
    Standing,
} from '@/types';

const props = defineProps<{
    groups: DueGroups;
    /** Whether there are active tasks, also when none is due soon. */
    hasTasks: boolean;
    canManage: boolean;
    /** The day in the household, which the server works out. */
    today: string;
    /** The days before today that take records. */
    earlierDays: string[];
    /** Days in a row with records of the viewer, up to today or yesterday. */
    streak: number;
    /** How last month ended, on the first days and until it is dismissed. */
    lastResult: MonthResult | null;
    /** The places of the members this month, in order. */
    standings: Standing[];
    /** The prize of this month. */
    prize: MonthPrize;
    canSetPrize: boolean;
    /** The people the admin can record for. Empty for anyone else. */
    members: MemberChoice[];
    /** The latest records of the household, newest first. */
    activity: ActivityRecord[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: t('nav.today'), href: dashboard() }],
    },
});

const doneBy = useDoneBy(() => props.members);
const sections = computed(() =>
    (['overdue', 'today', 'upcoming'] as const)
        .map((key) => ({ key, tasks: props.groups[key] }))
        .filter((section) => section.tasks.length > 0),
);
const isAllDone = computed(
    () => props.groups.overdue.length === 0 && props.groups.today.length === 0,
);

/** How long taps are ignored after the rows move. */
const SETTLE_MS = 500;
let movedAt = -Infinity;

watch(
    () => props.groups,
    () => (movedAt = performance.now()),
);

/**
 * A marked row leaves its place and another takes it. A tap aimed at the old
 * row, such as the second of a double tap, must not mark the new one.
 */
function ignoreStrayTap(event: MouseEvent): void {
    if (performance.now() - movedAt < SETTLE_MS) {
        event.stopPropagation();
        event.preventDefault();
    }
}
</script>

<template>
    <Head :title="t('nav.today')" />

    <EmptyPage
        v-if="!hasTasks"
        :title="t('nav.today')"
        :description="formatDay(today)"
        :empty-title="t('today.empty_title')"
        :empty-description="
            canManage ? t('today.empty_admin') : t('today.empty_member')
        "
        :icon="ListChecks"
    >
        <Button v-if="canManage" as-child class="mt-6 h-11">
            <Link :href="tasks()" data-test="go-to-tasks">{{
                t('today.go_to_tasks')
            }}</Link>
        </Button>
        <OwnStreak class="mt-6 justify-center" :streak="streak" />
        <MonthResultCard v-if="lastResult" class="mt-6" :result="lastResult" />
        <!-- Records still count after the last task is deactivated. -->
        <StandingsSummary
            v-if="hasPoints(standings) || prize.description !== null"
            class="mt-6"
            :standings="standings"
            :prize="prize.description"
        />
        <SetPrizeButton
            v-if="canSetPrize && prize.description === null"
            :prize="prize"
            variant="outline"
            class="mt-3 h-11"
            data-test="prize-prompt"
        >
            <Gift aria-hidden="true" />
            {{ t('prize.set_month') }}
        </SetPrizeButton>
    </EmptyPage>
    <ActivityList
        v-if="!hasTasks && activity.length > 0"
        class="max-w-2xl px-4 pb-6"
        :records="activity"
    />

    <div
        v-if="hasTasks"
        class="max-w-2xl space-y-6 px-4 py-6"
        @click.capture="ignoreStrayTap"
    >
        <div class="space-y-2">
            <Heading
                class="mb-0!"
                :title="t('nav.today')"
                :description="formatDay(today)"
            />
            <OwnStreak :streak="streak" />
        </div>

        <MonthResultCard v-if="lastResult" :result="lastResult" />

        <div class="space-y-2">
            <StandingsSummary
                :standings="standings"
                :prize="prize.description"
            />
            <!-- Outside the summary, which is one link. -->
            <SetPrizeButton
                v-if="canSetPrize && prize.description === null"
                :prize="prize"
                variant="outline"
                class="h-11 w-full"
                data-test="prize-prompt"
            >
                <Gift aria-hidden="true" />
                {{ t('prize.set_month') }}
            </SetPrizeButton>
        </div>

        <DoneByPicker v-if="sections.length > 0" :members="members" />

        <div
            v-if="isAllDone"
            class="flex items-center gap-4 rounded-lg border bg-muted/50 p-4"
            data-test="all-done"
        >
            <PartyPopper class="size-8 shrink-0" aria-hidden="true" />
            <div>
                <p class="font-medium">{{ t('today.all_done_title') }}</p>
                <p class="text-sm text-muted-foreground">
                    {{ t('today.all_done_text') }}
                </p>
            </div>
        </div>

        <section
            v-for="section in sections"
            :key="section.key"
            class="space-y-2"
            :data-test="`due-${section.key}`"
        >
            <Heading variant="small" :title="t(`today.${section.key}`)" />
            <ul class="divide-y rounded-lg border">
                <TaskRow
                    v-for="task in section.tasks"
                    :key="task.id"
                    :task="task"
                    :bonus="task.bonus_points"
                    :detail="describeDueDistance(task.next_due_on, today)"
                >
                    <CompleteTaskButton
                        :task="task"
                        :today="today"
                        :earlier-days="earlierDays"
                        :done-by="doneBy"
                    />
                </TaskRow>
            </ul>
        </section>

        <Button as-child variant="outline" class="h-11 w-full">
            <Link :href="tasks()" data-test="all-tasks">{{
                t('today.all_tasks')
            }}</Link>
        </Button>
        <Button as-child variant="ghost" class="-mt-4 h-11 w-full">
            <Link :href="completions()" data-test="see-completions">{{
                t('completion.see_list')
            }}</Link>
        </Button>

        <ActivityList :records="activity" />
    </div>
</template>
