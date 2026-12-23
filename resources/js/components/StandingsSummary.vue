<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { ChevronRight, Crown, Gift, Trophy } from '@lucide/vue';
import { computed } from 'vue';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { getInitials } from '@/composables/useInitials';
import { t } from '@/lib/i18n';
import { memberColorClasses } from '@/lib/memberColors';
import { hasPoints, summarize } from '@/lib/standings';
import { formatPoints } from '@/lib/tasks';
import { leaderboard } from '@/routes';
import type { Standing } from '@/types';

/**
 * The first places of the month in one row, with the signed-in member, and
 * the prize. One row keeps its height when places change, so the tasks below stay put.
 */
const props = defineProps<{
    standings: Standing[];
    /** What the winner gets, or null while the admin has not said. */
    prize: string | null;
}>();

const page = usePage();
const ownId = computed(() => page.props.auth.member?.id);
const shown = computed(() => summarize(props.standings, ownId.value));
</script>

<template>
    <Link
        :href="leaderboard()"
        class="block rounded-lg border p-3 hover:bg-accent/50 focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
        data-test="standings-summary"
    >
        <span class="flex items-center gap-2 text-sm font-medium">
            <Trophy class="size-4 shrink-0" aria-hidden="true" />
            <span class="flex-1">{{ t('leaderboard.summary_title') }}</span>
            <ChevronRight
                class="size-4 shrink-0 text-muted-foreground"
                aria-hidden="true"
            />
        </span>
        <ol
            v-if="hasPoints(standings)"
            class="mt-3 grid auto-cols-fr grid-flow-col gap-2"
        >
            <li
                v-for="standing in shown"
                :key="standing.id"
                class="flex min-w-0 flex-col items-center text-center text-xs"
                data-test="summary-member"
            >
                <span class="relative">
                    <Avatar class="size-9">
                        <AvatarFallback
                            :class="memberColorClasses[standing.color]"
                        >
                            {{ standing.emoji ?? getInitials(standing.name) }}
                        </AvatarFallback>
                    </Avatar>
                    <Crown
                        v-if="standing.isLeader"
                        class="absolute -top-2.5 -right-2.5 size-5 rotate-12 fill-amber-400 text-amber-600"
                        role="img"
                        :aria-label="t('leaderboard.leader')"
                    />
                </span>
                <span
                    class="mt-1 w-full truncate"
                    :class="{ 'font-semibold': standing.id === ownId }"
                    >{{
                        t('leaderboard.place', {
                            position: standing.position,
                            name: standing.name,
                        })
                    }}</span
                >
                <span class="text-muted-foreground tabular-nums">{{
                    formatPoints(standing.points)
                }}</span>
            </li>
        </ol>
        <span v-else class="mt-1 block text-sm text-muted-foreground">{{
            t('leaderboard.empty_title')
        }}</span>
        <span
            class="mt-3 flex items-start gap-2 border-t pt-3 text-sm"
            :class="{ 'text-muted-foreground': prize === null }"
            data-test="summary-prize"
        >
            <Gift class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            <span class="min-w-0 wrap-anywhere">{{
                prize === null ? t('prize.none') : t('prize.label', { prize })
            }}</span>
        </span>
    </Link>
</template>
