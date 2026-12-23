<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import {
    EllipsisVertical,
    Eye,
    EyeOff,
    Pencil,
    Scale,
    Trash2,
} from '@lucide/vue';
import CompleteTaskButton from '@/components/CompleteTaskButton.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { t } from '@/lib/i18n';
import { describeDue, describeLastDone, formatPoints } from '@/lib/tasks';
import { deactivate, edit, reactivate } from '@/routes/task';
import type { ListedTask, MemberChoice, Task } from '@/types';

defineProps<{
    tasks: ListedTask[];
    today: string;
    earlierDays: string[];
    canManage: boolean;
    /** Who did it, when the admin records for somebody else. */
    doneBy?: MemberChoice | null;
    inactive?: boolean;
}>();

const emit = defineEmits<{
    delete: [task: Task];
    propose: [task: Task];
}>();
</script>

<template>
    <ul class="divide-y rounded-lg border">
        <li
            v-for="task in tasks"
            :key="task.id"
            class="flex min-h-14 items-center gap-2 py-1.5 pr-1.5 pl-3"
            data-test="task"
        >
            <span
                class="w-7 shrink-0 text-center text-xl"
                :class="{ 'opacity-50': inactive }"
                aria-hidden="true"
                >{{ task.emoji ?? '•' }}</span
            >
            <component
                :is="canManage ? Link : 'span'"
                :href="canManage ? edit(task.id) : undefined"
                class="flex min-h-11 min-w-0 flex-1 flex-col justify-center rounded-sm text-sm focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                :class="{ 'text-muted-foreground': inactive }"
            >
                <span class="font-medium wrap-anywhere">{{ task.name }}</span>
                <span
                    class="tabular-nums"
                    :class="{ 'font-medium': task.bonus_points > 0 }"
                    data-test="points"
                    >{{ formatPoints(task.points, task.bonus_points) }}</span
                >
                <span
                    class="text-xs wrap-anywhere text-muted-foreground"
                    data-test="last-done"
                    >{{ describeLastDone(task, today) }}</span
                >
                <span
                    v-if="!inactive"
                    class="text-xs text-muted-foreground"
                    data-test="next-due"
                    >{{ describeDue(task.next_due_on, today) }}</span
                >
            </component>
            <CompleteTaskButton
                v-if="!inactive"
                :task="task"
                :today="today"
                :earlier-days="earlierDays"
                :done-by="doneBy"
            />
            <!-- The admin changes the points instead of proposing them. -->
            <DropdownMenu v-if="canManage || !inactive">
                <DropdownMenuTrigger as-child>
                    <Button
                        variant="ghost"
                        size="icon"
                        class="size-11"
                        :aria-label="t('task.actions', { name: task.name })"
                    >
                        <EllipsisVertical />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent v-if="!canManage" align="end">
                    <DropdownMenuItem
                        class="min-h-11"
                        data-test="propose-points"
                        @select="emit('propose', task)"
                    >
                        <Scale />
                        {{ t('proposal.propose') }}
                    </DropdownMenuItem>
                </DropdownMenuContent>
                <DropdownMenuContent v-else align="end">
                    <DropdownMenuItem
                        class="min-h-11"
                        @select="router.visit(edit(task.id))"
                    >
                        <Pencil />
                        {{ t('task.edit') }}
                    </DropdownMenuItem>
                    <DropdownMenuItem
                        v-if="inactive"
                        class="min-h-11"
                        @select="
                            router.visit(reactivate(task.id), {
                                preserveScroll: true,
                            })
                        "
                    >
                        <Eye />
                        {{ t('task.reactivate') }}
                    </DropdownMenuItem>
                    <DropdownMenuItem
                        v-else
                        class="min-h-11"
                        @select="
                            router.visit(deactivate(task.id), {
                                preserveScroll: true,
                            })
                        "
                    >
                        <EyeOff />
                        {{ t('task.deactivate') }}
                    </DropdownMenuItem>
                    <DropdownMenuItem
                        class="min-h-11"
                        variant="destructive"
                        @select="emit('delete', task)"
                    >
                        <Trash2 />
                        {{ t('task.delete') }}
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </li>
    </ul>
</template>
