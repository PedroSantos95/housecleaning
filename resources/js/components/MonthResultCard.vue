<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { CalendarCheck, Crown, Gift, X } from '@lucide/vue';
import { computed } from 'vue';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { getInitials } from '@/composables/useInitials';
import { t } from '@/lib/i18n';
import { memberColorClasses } from '@/lib/memberColors';
import {
    describePrize,
    describeTopScore,
    describeWinners,
    winnersOf,
} from '@/lib/results';
import { results } from '@/routes';
import { dismiss } from '@/routes/result';
import type { MonthResult } from '@/types';

/** Tells everyone who won last month, until they put it away. */
const props = defineProps<{ result: MonthResult }>();

const winners = computed(() => winnersOf(props.result.standings));
</script>

<template>
    <section
        class="relative rounded-lg border bg-accent p-4 text-left"
        :aria-label="t('result.title')"
        data-test="month-result"
    >
        <Button
            as-child
            variant="ghost"
            size="icon"
            class="absolute top-1 right-1 size-11"
        >
            <Link
                :href="dismiss(result.id)"
                as="button"
                preserve-scroll
                :aria-label="t('result.dismiss')"
                data-test="dismiss-result"
            >
                <X />
            </Link>
        </Button>
        <div class="flex flex-wrap items-center gap-3 pr-10">
            <span v-for="winner in winners" :key="winner.id" class="relative">
                <Avatar class="size-12">
                    <AvatarFallback :class="memberColorClasses[winner.color]">
                        {{ winner.emoji ?? getInitials(winner.name) }}
                    </AvatarFallback>
                </Avatar>
                <Crown
                    class="absolute -top-2.5 -right-2 size-6 rotate-12 fill-amber-400 text-amber-600"
                    aria-hidden="true"
                />
            </span>
            <CalendarCheck
                v-if="winners.length === 0"
                class="size-8"
                aria-hidden="true"
            />
        </div>
        <p class="mt-3 text-lg font-semibold wrap-anywhere">
            {{ describeWinners(result) }}
        </p>
        <p
            v-if="winners.length > 0"
            class="text-sm text-muted-foreground tabular-nums"
        >
            {{ describeTopScore(result.standings) }}
        </p>
        <p class="mt-2 flex items-start gap-2 text-sm">
            <Gift class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            <span class="min-w-0 wrap-anywhere">{{
                describePrize(result.prize)
            }}</span>
        </p>
        <Button as-child variant="outline" class="mt-3 h-11 w-full">
            <Link :href="results()" data-test="see-result">{{
                t('result.see')
            }}</Link>
        </Button>
    </section>
</template>
