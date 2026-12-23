<script setup lang="ts">
import { formatPoints } from '@/lib/tasks';
import type { Task } from '@/types';

/**
 * One task in a list, for any screen. `detail` is a short note such as when it
 * was due, and the slot takes what goes at the end of the row, such as a button.
 */
defineProps<{
    task: Pick<Task, 'name' | 'emoji' | 'points'>;
    /** What it is worth on top of its points, for being overdue. */
    bonus?: number;
    detail?: string;
}>();
</script>

<template>
    <li
        class="flex min-h-14 items-center gap-2 py-1.5 pr-1.5 pl-3"
        data-test="task"
    >
        <span class="w-7 shrink-0 text-center text-xl" aria-hidden="true">{{
            task.emoji ?? '•'
        }}</span>
        <div class="min-w-0 flex-1 text-sm">
            <p class="font-medium wrap-anywhere">{{ task.name }}</p>
            <p class="text-muted-foreground tabular-nums">
                <span
                    :class="{ 'font-medium text-foreground': bonus }"
                    data-test="points"
                    >{{ formatPoints(task.points, bonus) }}</span
                ><template v-if="detail">
                    · <span data-test="detail">{{ detail }}</span></template
                >
            </p>
        </div>
        <slot />
    </li>
</template>
