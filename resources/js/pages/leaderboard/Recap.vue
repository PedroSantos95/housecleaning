<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { CalendarX, Crown, Gift } from '@lucide/vue';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import MonthCalendar from '@/components/MonthCalendar.vue';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { getInitials } from '@/composables/useInitials';
import { formatMonth } from '@/lib/dates';
import { t } from '@/lib/i18n';
import { memberColorClasses } from '@/lib/memberColors';
import {
    compareWithPrevious,
    describeBestDay,
    describeHighlights,
    describeOwnMonth,
} from '@/lib/recap';
import {
    describePrize,
    describeTopScore,
    describeWinners,
    winnersOf,
} from '@/lib/results';
import { formatTaskCount } from '@/lib/standings';
import { formatPoints } from '@/lib/tasks';
import { leaderboard, results } from '@/routes';
import { show } from '@/routes/result';
import type { MonthRecap } from '@/types';

const props = defineProps<MonthRecap>();

defineOptions({
    layout: (page: MonthRecap) => ({
        breadcrumbs: [
            { title: t('nav.leaderboard'), href: leaderboard() },
            { title: t('result.list_title'), href: results() },
            { title: t('recap.title'), href: show(page.result.id) },
        ],
    }),
});

const page = usePage();
const own = computed(() =>
    props.result.standings.find(({ id }) => id === page.props.auth.member?.id),
);
const comparison = computed(() =>
    compareWithPrevious(own.value, props.previous),
);
const winners = computed(() => winnersOf(props.result.standings));
</script>

<template>
    <Head :title="`${t('recap.title')} · ${formatMonth(result.month)}`" />

    <div class="max-w-2xl space-y-6 px-4 py-6">
        <Heading
            class="mb-6!"
            :title="t('recap.title')"
            :description="formatMonth(result.month)"
        />

        <section
            v-if="highlights === null"
            class="flex items-center gap-4 rounded-lg border bg-muted/50 p-4"
            data-test="recap-empty"
        >
            <CalendarX class="size-8 shrink-0" aria-hidden="true" />
            <div>
                <p class="font-medium">
                    {{
                        t('recap.empty_title', {
                            month: formatMonth(result.month).toLowerCase(),
                        })
                    }}
                </p>
                <p class="text-sm text-muted-foreground">
                    {{ t('recap.empty_text') }}
                </p>
            </div>
        </section>

        <template v-else>
            <section
                class="rounded-lg border bg-accent p-4"
                data-test="recap-winner"
            >
                <div class="flex flex-wrap items-center gap-3">
                    <span
                        v-for="winner in winners"
                        :key="winner.id"
                        class="relative"
                    >
                        <Avatar class="size-12">
                            <AvatarFallback
                                :class="memberColorClasses[winner.color]"
                            >
                                {{ winner.emoji ?? getInitials(winner.name) }}
                            </AvatarFallback>
                        </Avatar>
                        <Crown
                            class="absolute -top-2.5 -right-2 size-6 rotate-12 fill-amber-400 text-amber-600"
                            aria-hidden="true"
                        />
                    </span>
                </div>
                <p class="mt-3 text-lg font-semibold wrap-anywhere">
                    {{ describeWinners(result) }}
                </p>
                <p class="text-sm text-muted-foreground tabular-nums">
                    {{ describeTopScore(result.standings) }}
                </p>
                <p class="mt-2 flex items-start gap-2 text-sm">
                    <Gift class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                    <span class="min-w-0 wrap-anywhere">{{
                        describePrize(result.prize)
                    }}</span>
                </p>
            </section>

            <section class="rounded-lg border p-4" data-test="recap-own">
                <h3 class="font-medium">{{ t('recap.own_title') }}</h3>
                <p class="mt-1 text-sm">{{ describeOwnMonth(own) }}</p>
                <p
                    v-if="comparison !== ''"
                    class="mt-1 text-sm text-muted-foreground"
                    data-test="recap-comparison"
                >
                    {{ comparison }}
                </p>
            </section>

            <section class="space-y-3">
                <h3 class="font-medium">{{ t('recap.highlights') }}</h3>
                <ul class="grid gap-3 sm:grid-cols-2">
                    <li
                        v-for="highlight in describeHighlights(
                            highlights,
                            result.standings,
                        )"
                        :key="highlight.key"
                        class="rounded-lg border p-4 text-sm"
                        :data-test="`highlight-${highlight.key}`"
                    >
                        <p class="text-muted-foreground">
                            {{ highlight.title }}
                        </p>
                        <p
                            v-for="item in highlight.items"
                            :key="item"
                            class="mt-1 text-base font-medium wrap-anywhere"
                        >
                            {{ item }}
                        </p>
                        <p class="mt-1 tabular-nums">{{ highlight.detail }}</p>
                    </li>
                </ul>
            </section>

            <section class="space-y-3">
                <h3 class="font-medium">{{ t('recap.calendar') }}</h3>
                <MonthCalendar
                    class="max-w-72"
                    :month="result.month"
                    :days="days"
                    :members="result.standings"
                />
            </section>

            <section class="space-y-3">
                <div>
                    <h3 class="font-medium">{{ t('result.standings') }}</h3>
                    <p
                        class="text-sm text-muted-foreground"
                        data-test="recap-total"
                    >
                        {{
                            t('recap.household_total', {
                                tasks: formatTaskCount(taskCount),
                            })
                        }}
                    </p>
                </div>
                <ol class="divide-y overflow-hidden rounded-lg border">
                    <li
                        v-for="standing in result.standings"
                        :key="standing.id"
                        class="flex min-h-16 items-center gap-3 px-3 py-2 text-sm"
                        :class="{ 'bg-accent': standing.id === own?.id }"
                        :aria-current="
                            standing.id === own?.id ? 'true' : undefined
                        "
                        data-test="recap-standing"
                    >
                        <span
                            class="w-7 shrink-0 text-center font-semibold tabular-nums"
                            >{{
                                t('leaderboard.position', {
                                    position: standing.position,
                                })
                            }}</span
                        >
                        <Avatar class="size-9">
                            <AvatarFallback
                                :class="memberColorClasses[standing.color]"
                            >
                                {{
                                    standing.emoji ?? getInitials(standing.name)
                                }}
                            </AvatarFallback>
                        </Avatar>
                        <span class="min-w-0 flex-1">
                            <span class="block font-medium wrap-anywhere">{{
                                standing.name
                            }}</span>
                            <span
                                class="flex flex-wrap items-center gap-x-2 gap-y-1 text-muted-foreground"
                            >
                                {{ formatTaskCount(standing.taskCount) }}
                                <Badge v-if="standing.isLeader">
                                    <Crown aria-hidden="true" />
                                    {{ t('result.won') }}
                                </Badge>
                            </span>
                            <span
                                v-if="standing.bestDay !== null"
                                class="block text-muted-foreground"
                                >{{ describeBestDay(standing) }}</span
                            >
                        </span>
                        <span class="shrink-0 font-semibold tabular-nums">{{
                            formatPoints(standing.points)
                        }}</span>
                    </li>
                </ol>
            </section>
        </template>
    </div>
</template>
