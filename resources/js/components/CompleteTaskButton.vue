<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Check, ChevronDown } from '@lucide/vue';
import { onBeforeUnmount, ref } from 'vue';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Spinner } from '@/components/ui/spinner';
import { enqueue } from '@/lib/completions';
import { newIdempotencyKey } from '@/lib/idempotencyKey';
import { t } from '@/lib/i18n';
import { describePastDay } from '@/lib/tasks';
import { store } from '@/routes/completion';
import type { MemberChoice, Task } from '@/types';

const props = defineProps<{
    task: Pick<Task, 'id' | 'name'>;
    /** The day in the household, and the ones before it that take records. */
    today: string;
    earlierDays: string[];
    /** Who did it, when the admin records for somebody else. */
    doneBy?: MemberChoice | null;
}>();

/** How long a second tap is taken as part of the first. */
const PAUSE_MS = 1500;

const state = ref<'ready' | 'saving' | 'saved'>('ready');
// One for each person and day, kept until a request succeeds. When the answer is lost,
// the next tap sends the same key and the server does not record it twice.
const keys = new Map<string, string>();
let timer: ReturnType<typeof setTimeout> | undefined;

/** Without a day, the server records today. */
function complete(day: string | null = null): void {
    if (state.value !== 'ready') {
        return;
    }

    state.value = 'saving';
    // The person is the one shown at the tap, also when the request waits.
    const memberId = props.doneBy?.id ?? null;
    enqueue((finished) => send(memberId, day, finished));
}

function send(
    memberId: number | null,
    day: string | null,
    finished: () => void,
): void {
    const press = `${memberId ?? ''} ${day ?? ''}`;
    const key = keys.get(press) ?? newIdempotencyKey();
    keys.set(press, key);

    router.post(
        store(props.task.id).url,
        { idempotency_key: key, member_id: memberId, done_on: day },
        {
            preserveScroll: true,
            // So that opening another page does not cancel this request.
            async: true,
            onSuccess: () => {
                keys.delete(press);
                state.value = 'saved';
                timer = setTimeout(() => (state.value = 'ready'), PAUSE_MS);
            },
            onError: (errors) => {
                toast.error(Object.values(errors)[0] ?? t('common.error'));
            },
            onNetworkError: () => {
                toast.error(t('completion.network_error'));

                return false;
            },
            onFinish: () => {
                if (state.value === 'saving') {
                    state.value = 'ready';
                }

                finished();
            },
        },
    );
}

onBeforeUnmount(() => clearTimeout(timer));
</script>

<template>
    <div class="flex shrink-0">
        <!-- Not `disabled`, which would drop the keyboard focus. -->
        <Button
            type="button"
            :variant="state === 'saved' ? 'default' : 'outline'"
            class="h-11 px-3 focus-visible:z-10"
            :class="{ 'rounded-r-none': earlierDays.length > 0 }"
            :aria-disabled="state !== 'ready'"
            :aria-label="
                doneBy
                    ? t('completion.mark_label_for', {
                          member: doneBy.name,
                          name: task.name,
                      })
                    : t('completion.mark_label', { name: task.name })
            "
            data-test="complete-task-button"
            @click="complete()"
        >
            <Spinner v-if="state === 'saving'" />
            <Check v-else />
            {{ t('completion.mark') }}
        </Button>
        <!-- On the first day of a month there is no earlier day. -->
        <DropdownMenu v-if="earlierDays.length > 0">
            <DropdownMenuTrigger as-child>
                <Button
                    type="button"
                    variant="outline"
                    class="h-11 w-9 rounded-l-none border-l-0 px-0"
                    :aria-label="t('completion.earlier', { name: task.name })"
                    data-test="earlier-day-button"
                >
                    <ChevronDown />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
                <DropdownMenuLabel>{{
                    t('completion.earlier_title')
                }}</DropdownMenuLabel>
                <DropdownMenuItem
                    v-for="day in earlierDays"
                    :key="day"
                    class="min-h-11 tabular-nums"
                    data-test="earlier-day"
                    @select="complete(day)"
                >
                    {{ describePastDay(day, today) }}
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    </div>
</template>
