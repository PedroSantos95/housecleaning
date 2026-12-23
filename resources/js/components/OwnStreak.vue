<script setup lang="ts">
import { Flame } from '@lucide/vue';
import { t } from '@/lib/i18n';
import { formatStreak } from '@/lib/standings';

/** The streak of the signed-in member, on Hoje. Without one it takes no space. */
defineProps<{ streak: number }>();
</script>

<template>
    <p
        v-if="streak > 0"
        class="flex items-center gap-2 text-sm font-medium"
        data-test="own-streak"
    >
        <Flame class="size-4 shrink-0" aria-hidden="true" />
        {{ t('streak.own', { days: formatStreak(streak) }) }}
    </p>
</template>
