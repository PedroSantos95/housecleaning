<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import MonthCalendar from '@/components/MonthCalendar.vue';
import TaskRow from '@/components/TaskRow.vue';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { getInitials } from '@/composables/useInitials';
import { formatMonth } from '@/lib/dates';
import { t } from '@/lib/i18n';
import { memberColorClasses } from '@/lib/memberColors';
import { describePastDay, describeRecord, formatPoints } from '@/lib/tasks';
import { calendar } from '@/routes';
import type { CalendarDay, CalendarMember } from '@/types';

const props = defineProps<{
    /** For example `2027-01`. */
    month: string;
    /** Null at the first month of the household. */
    previousMonth: string | null;
    /** Null at the current month. */
    nextMonth: string | null;
    /** The day in the household, which the server works out. */
    today: string;
    members: CalendarMember[];
    /** The days with records. */
    days: CalendarDay[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: t('nav.calendar'), href: calendar() }],
    },
});

const steps = computed(() => [
    {
        month: props.previousMonth,
        label: t('calendar.previous_month'),
        icon: ChevronLeft,
        test: 'previous-month',
    },
    {
        month: props.nextMonth,
        label: t('calendar.next_month'),
        icon: ChevronRight,
        test: 'next-month',
    },
]);

const isDayOpen = ref(false);
// Kept while the dialog closes, so its text does not vanish first.
const openedDay = ref<string | null>(null);
const openedMembers = computed(() =>
    (
        props.days.find(({ day }) => day === openedDay.value)?.members ?? []
    ).flatMap(({ id, points, records }) => {
        const member = props.members.find((candidate) => candidate.id === id);

        return member === undefined ? [] : [{ member, points, records }];
    }),
);

function openDay(day: string): void {
    openedDay.value = day;
    isDayOpen.value = true;
}
</script>

<template>
    <Head :title="`${t('nav.calendar')} · ${formatMonth(month)}`" />

    <div class="max-w-xl space-y-4 px-4 py-6">
        <Heading
            class="mb-6!"
            :title="t('nav.calendar')"
            :description="t('calendar.description')"
        />

        <nav class="flex items-center gap-2" :aria-label="t('calendar.months')">
            <h3
                class="min-w-0 flex-1 text-lg font-semibold"
                aria-live="polite"
                data-test="calendar-month"
            >
                {{ formatMonth(month) }}
            </h3>
            <template v-for="step in steps" :key="step.test">
                <Button
                    v-if="step.month !== null"
                    as-child
                    variant="outline"
                    size="icon"
                    class="size-11"
                >
                    <Link
                        :href="calendar(step.month)"
                        :aria-label="step.label"
                        preserve-scroll
                        :data-test="step.test"
                        ><component :is="step.icon"
                    /></Link>
                </Button>
                <Button
                    v-else
                    type="button"
                    variant="outline"
                    size="icon"
                    class="size-11"
                    disabled
                    :aria-label="step.label"
                    :data-test="step.test"
                >
                    <component :is="step.icon" />
                </Button>
            </template>
        </nav>

        <MonthCalendar
            :month="month"
            :days="days"
            :members="members"
            :today="today"
            @open="openDay"
        />

        <p
            v-if="days.length === 0"
            class="text-sm text-muted-foreground"
            data-test="calendar-empty"
        >
            {{ t('calendar.no_records') }}
        </p>

        <Button
            v-if="nextMonth !== null"
            as-child
            variant="outline"
            class="h-11 w-full"
        >
            <Link :href="calendar()" preserve-scroll data-test="this-month">{{
                t('calendar.this_month')
            }}</Link>
        </Button>
    </div>

    <Dialog v-model:open="isDayOpen">
        <DialogContent
            v-if="openedDay !== null"
            class="max-h-[min(85dvh,100dvh-2rem-2*max(var(--safe-top),var(--safe-bottom)))] overflow-y-auto px-4"
            data-test="day-detail"
        >
            <DialogHeader>
                <DialogTitle class="px-6 sm:pl-0">{{
                    describePastDay(openedDay, today)
                }}</DialogTitle>
                <DialogDescription>
                    {{
                        openedMembers.length === 0
                            ? t('calendar.day_empty')
                            : t('calendar.day_summary')
                    }}
                </DialogDescription>
            </DialogHeader>
            <section
                v-for="{ member, points, records } in openedMembers"
                :key="member.id"
                class="min-w-0 space-y-2"
                data-test="day-member"
            >
                <div class="flex items-center gap-3 text-sm">
                    <Avatar class="size-9">
                        <AvatarFallback
                            :class="memberColorClasses[member.color]"
                        >
                            {{ member.emoji ?? getInitials(member.name) }}
                        </AvatarFallback>
                    </Avatar>
                    <h3 class="min-w-0 flex-1 font-medium wrap-anywhere">
                        {{ member.name }}
                    </h3>
                    <span
                        class="shrink-0 font-semibold tabular-nums"
                        data-test="day-points"
                        >{{ formatPoints(points) }}</span
                    >
                </div>
                <ul class="divide-y rounded-lg border">
                    <TaskRow
                        v-for="record in records"
                        :key="record.id"
                        :task="record"
                        :detail="
                            describeRecord(
                                { ...record, member_name: member.name },
                                false,
                            )
                        "
                    />
                </ul>
            </section>
        </DialogContent>
    </Dialog>
</template>
