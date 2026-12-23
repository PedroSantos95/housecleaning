<script setup lang="ts">
import { Gift } from '@lucide/vue';
import SetPrizeButton from '@/components/SetPrizeButton.vue';
import { useHousehold } from '@/composables/useHousehold';
import { dayOf, formatDay, timeOf } from '@/lib/dates';
import { t } from '@/lib/i18n';
import type { MonthPrize } from '@/types';

/** What the winner of the month gets. The admin also prepares the next one. */
defineProps<{
    prize: MonthPrize;
    nextPrize: MonthPrize | null;
    canSet: boolean;
}>();

const household = useHousehold();

function describeChange(updatedAt: string): string {
    const { timezone } = household.value;

    return t('prize.changed', {
        day: formatDay(dayOf(updatedAt, timezone)),
        time: timeOf(updatedAt, timezone),
    });
}
</script>

<template>
    <section class="divide-y rounded-lg border" data-test="prize-card">
        <div class="flex items-center gap-3 p-4" data-test="prize">
            <Gift class="size-8 shrink-0" aria-hidden="true" />
            <div class="min-w-0 flex-1">
                <h2 class="text-sm text-muted-foreground">
                    {{ t('prize.title') }}
                </h2>
                <p class="font-medium wrap-anywhere">
                    {{ prize.description ?? t('prize.none') }}
                </p>
                <p
                    v-if="prize.updated_at"
                    class="text-xs text-muted-foreground"
                    data-test="prize-changed"
                >
                    {{ describeChange(prize.updated_at) }}
                </p>
            </div>
            <SetPrizeButton
                v-if="canSet"
                :prize="prize"
                :variant="prize.description === null ? 'default' : 'outline'"
                class="h-11 shrink-0"
                :aria-label="
                    t(
                        prize.description === null
                            ? 'prize.set_month'
                            : 'prize.change_label',
                    )
                "
                data-test="set-prize"
            >
                {{
                    t(prize.description === null ? 'prize.set' : 'prize.change')
                }}
            </SetPrizeButton>
        </div>
        <div
            v-if="nextPrize"
            class="flex items-center gap-3 p-4 text-sm"
            data-test="next-prize"
        >
            <div class="min-w-0 flex-1">
                <h2 class="text-muted-foreground">
                    {{ t('prize.next_title') }}
                </h2>
                <p class="wrap-anywhere">
                    {{ nextPrize.description ?? t('prize.next_none') }}
                </p>
                <p class="text-xs text-muted-foreground">
                    {{ t('prize.next_text') }}
                </p>
            </div>
            <SetPrizeButton
                :prize="nextPrize"
                variant="outline"
                class="h-11 shrink-0"
                :aria-label="
                    t(
                        nextPrize.description === null
                            ? 'prize.next_set_label'
                            : 'prize.next_change_label',
                    )
                "
                data-test="set-next-prize"
            >
                {{
                    t(
                        nextPrize.description === null
                            ? 'prize.set'
                            : 'prize.change',
                    )
                }}
            </SetPrizeButton>
        </div>
    </section>
</template>
