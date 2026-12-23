<script setup lang="ts">
import { Users } from '@lucide/vue';
import { computed } from 'vue';
import { describeLedDay, leadersIn, marksOf, MAX_MARKS } from '@/lib/calendar';
import { formatDayAndMonth, formatMonth, weekdays, weeksOf } from '@/lib/dates';
import { t } from '@/lib/i18n';
import { memberColorClasses } from '@/lib/memberColors';
import type { CalendarMember, LedDay } from '@/types';

/**
 * A month as a grid, each day in the colours of who led it. It is as wide as
 * its container and the days stay square, so give it a narrow one to show it
 * in small.
 *
 * With `today` it marks that day, and the days up to it are buttons that emit
 * `open`. Without it the days are plain, for a month that ended.
 */
const props = defineProps<{
    /** For example `2027-01`. */
    month: string;
    /** The days with leaders. The others are neutral. */
    days: LedDay[];
    /** Everyone who may lead a day, with the names and colours to show. */
    members: CalendarMember[];
    /** The day in the household, to let days open. */
    today?: string;
}>();

const emit = defineEmits<{ open: [day: string] }>();

const marks = computed(() => marksOf(props.members));
const legend = computed(() => leadersIn(props.members, props.days));
const hasBigTie = computed(() =>
    props.days.some(({ leaders }) => leaders.length > MAX_MARKS),
);
const weeks = computed(() => {
    const leadersOf = new Map(
        props.days.map(({ day, leaders }) => [day, leaders]),
    );

    return weeksOf(props.month).map((week) =>
        week.map((day) => ({
            day,
            isFuture:
                day !== null && props.today !== undefined && day > props.today,
            // In the order of the legend.
            leaders: props.members.filter(
                ({ id }) => day !== null && leadersOf.get(day)?.includes(id),
            ),
        })),
    );
});
</script>

<template>
    <div data-test="month-calendar">
        <table class="w-full table-fixed border-separate border-spacing-0.5">
            <caption class="sr-only">
                {{ t('calendar.caption', { month: formatMonth(month) }) }}
            </caption>
            <thead>
                <tr>
                    <th
                        v-for="weekday in weekdays()"
                        :key="weekday.name"
                        scope="col"
                        class="pb-1 text-xs font-normal text-muted-foreground"
                    >
                        <span aria-hidden="true">{{ weekday.letter }}</span>
                        <span class="sr-only">{{ weekday.name }}</span>
                    </th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="(week, index) in weeks" :key="index">
                    <td
                        v-for="({ day, isFuture, leaders }, place) in week"
                        :key="place"
                        class="p-0"
                    >
                        <component
                            :is="today && !isFuture ? 'button' : 'div'"
                            v-if="day !== null"
                            :type="today && !isFuture ? 'button' : undefined"
                            class="relative flex aspect-square w-full overflow-hidden rounded-md text-xs outline-offset-2 focus-visible:outline-2 focus-visible:outline-ring"
                            :class="[
                                leaders.length > 0
                                    ? 'text-member-foreground'
                                    : isFuture
                                      ? 'border text-muted-foreground'
                                      : 'bg-muted text-foreground',
                                {
                                    'cursor-pointer': today && !isFuture,
                                    'ring-2 ring-foreground ring-offset-1 ring-offset-background':
                                        day === today,
                                },
                            ]"
                            :aria-current="day === today ? 'date' : undefined"
                            :aria-haspopup="
                                today && !isFuture ? 'dialog' : undefined
                            "
                            data-test="calendar-day"
                            v-on="
                                today && !isFuture
                                    ? { click: () => emit('open', day) }
                                    : {}
                            "
                        >
                            <span v-if="isFuture" class="sr-only">{{
                                formatDayAndMonth(day)
                            }}</span>
                            <span v-else class="sr-only">{{
                                describeLedDay(
                                    day,
                                    leaders.map(({ name }) => name),
                                )
                            }}</span>
                            <span
                                v-for="leader in leaders"
                                :key="leader.id"
                                class="flex min-w-0 flex-1 items-end justify-center overflow-hidden pb-1 leading-none font-semibold"
                                :class="memberColorClasses[leader.color]"
                                aria-hidden="true"
                                data-test="calendar-part"
                                ><template v-if="leaders.length <= MAX_MARKS">{{
                                    marks.get(leader.id)
                                }}</template></span
                            >
                            <span
                                v-if="leaders.length > MAX_MARKS"
                                class="absolute inset-x-0 bottom-1 flex items-center justify-center gap-0.5 leading-none font-semibold"
                                aria-hidden="true"
                            >
                                <Users class="size-3" />{{ leaders.length }}
                            </span>
                            <span
                                class="absolute top-1 left-1 text-[0.625rem] leading-none tabular-nums"
                                aria-hidden="true"
                                >{{ Number(day.slice(8)) }}</span
                            >
                        </component>
                    </td>
                </tr>
            </tbody>
        </table>
        <ul
            v-if="legend.length > 0"
            class="mt-3 flex flex-wrap gap-x-4 gap-y-2 text-sm"
            :aria-label="t('calendar.legend')"
            data-test="calendar-legend"
        >
            <li
                v-for="member in legend"
                :key="member.id"
                class="flex min-w-0 items-center gap-2"
            >
                <span
                    class="flex h-6 min-w-6 shrink-0 items-center justify-center rounded-md px-1 text-xs font-semibold"
                    :class="memberColorClasses[member.color]"
                    aria-hidden="true"
                    >{{ marks.get(member.id) }}</span
                >
                <span class="min-w-0 wrap-anywhere">{{ member.name }}</span>
            </li>
            <li v-if="hasBigTie" class="flex items-center gap-2">
                <Users class="size-4 shrink-0" aria-hidden="true" />
                {{ t('calendar.big_tie') }}
            </li>
        </ul>
    </div>
</template>
