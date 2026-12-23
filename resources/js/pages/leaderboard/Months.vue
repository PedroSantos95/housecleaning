<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ChevronDown, Crown, Trophy } from '@lucide/vue';
import { computed } from 'vue';
import EmptyPage from '@/components/EmptyPage.vue';
import Heading from '@/components/Heading.vue';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { getInitials } from '@/composables/useInitials';
import { formatMonth } from '@/lib/dates';
import { t } from '@/lib/i18n';
import { memberColorClasses } from '@/lib/memberColors';
import {
    describePrize,
    describeTopScore,
    describeWinners,
} from '@/lib/results';
import { hasPoints } from '@/lib/standings';
import { formatPoints } from '@/lib/tasks';
import { leaderboard, results as index } from '@/routes';
import { show } from '@/routes/result';
import type { MonthResult } from '@/types';

defineProps<{
    /** The closed months, newest first. */
    results: MonthResult[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: t('nav.leaderboard'), href: leaderboard() },
            { title: t('result.list_title'), href: index() },
        ],
    },
});

const page = usePage();
const ownId = computed(() => page.props.auth.member?.id);
</script>

<template>
    <Head :title="t('result.list_title')" />

    <EmptyPage
        v-if="results.length === 0"
        :title="t('result.list_title')"
        :description="t('result.list_description')"
        :empty-title="t('result.list_empty_title')"
        :empty-description="t('result.list_empty_text')"
        :icon="Trophy"
    />

    <div v-else class="max-w-2xl space-y-6 px-4 py-6">
        <Heading
            class="mb-6!"
            :title="t('result.list_title')"
            :description="t('result.list_description')"
        />

        <ul class="space-y-3">
            <!-- The newest one starts open. -->
            <Collapsible
                v-for="(result, position) in results"
                :key="result.id"
                as="li"
                class="overflow-hidden rounded-lg border"
                :default-open="position === 0"
                data-test="past-month"
            >
                <CollapsibleTrigger
                    class="group flex w-full items-center gap-3 p-4 text-left text-sm focus-visible:ring-[3px] focus-visible:ring-ring focus-visible:outline-none focus-visible:ring-inset"
                >
                    <span class="min-w-0 flex-1 space-y-1">
                        <span
                            class="block text-base font-medium wrap-anywhere"
                            data-test="winners"
                            >{{ describeWinners(result) }}</span
                        >
                        <span
                            class="block wrap-anywhere text-muted-foreground"
                            data-test="result-prize"
                            >{{
                                [
                                    describeTopScore(result.standings),
                                    describePrize(result.prize),
                                ]
                                    .filter((part) => part !== '')
                                    .join(' · ')
                            }}</span
                        >
                    </span>
                    <ChevronDown
                        class="size-4 shrink-0 text-muted-foreground transition-transform group-data-[state=open]:rotate-180"
                        aria-hidden="true"
                    />
                </CollapsibleTrigger>
                <CollapsibleContent class="border-t">
                    <ol class="divide-y" :aria-label="t('result.standings')">
                        <li
                            v-for="standing in result.standings"
                            :key="standing.id"
                            class="flex min-h-14 items-center gap-3 px-3 py-2 text-sm"
                            :class="{ 'bg-accent': standing.id === ownId }"
                            data-test="final-standing"
                        >
                            <span
                                v-if="hasPoints(result.standings)"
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
                                        standing.emoji ??
                                        getInitials(standing.name)
                                    }}
                                </AvatarFallback>
                            </Avatar>
                            <span
                                class="flex min-w-0 flex-1 flex-wrap items-center gap-x-2 gap-y-1 font-medium"
                            >
                                <span class="min-w-0 wrap-anywhere">{{
                                    standing.name
                                }}</span>
                                <Badge v-if="standing.isLeader">
                                    <Crown aria-hidden="true" />
                                    {{ t('result.won') }}
                                </Badge>
                            </span>
                            <span class="shrink-0 font-semibold tabular-nums">{{
                                formatPoints(standing.points)
                            }}</span>
                        </li>
                    </ol>
                    <div class="border-t p-3">
                        <Button as-child variant="outline" class="h-11 w-full">
                            <Link
                                :href="show(result.id)"
                                data-test="see-recap"
                                >{{
                                    t('recap.see_label', {
                                        month: formatMonth(
                                            result.month,
                                        ).toLowerCase(),
                                    })
                                }}</Link
                            >
                        </Button>
                    </div>
                </CollapsibleContent>
            </Collapsible>
        </ul>
    </div>
</template>
