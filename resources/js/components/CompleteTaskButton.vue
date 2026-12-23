<script lang="ts">
/**
 * Marks go out one at a time, whichever button they come from. The answers
 * share one session, so two at once would lose a confirmation.
 */
let lastMark = Promise.resolve();
</script>

<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Check } from '@lucide/vue';
import { onBeforeUnmount, ref } from 'vue';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { newIdempotencyKey } from '@/lib/idempotencyKey';
import { t } from '@/lib/i18n';
import { store } from '@/routes/completion';
import type { Task } from '@/types';

const props = defineProps<{
    task: Pick<Task, 'id' | 'name'>;
}>();

/** How long a second tap is taken as part of the first. */
const PAUSE_MS = 1500;

const state = ref<'ready' | 'saving' | 'saved'>('ready');
// Kept until a request succeeds. When the answer is lost, the next tap sends
// the same key and the server does not record the task twice.
let key = newIdempotencyKey();
let timer: ReturnType<typeof setTimeout> | undefined;

function complete(): void {
    if (state.value !== 'ready') {
        return;
    }

    state.value = 'saving';
    lastMark = lastMark.then(() => new Promise<void>(send));
}

function send(finished: () => void): void {
    router.post(
        store(props.task.id).url,
        { idempotency_key: key },
        {
            preserveScroll: true,
            // So that opening another page does not cancel this request.
            async: true,
            onSuccess: () => {
                key = newIdempotencyKey();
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
    <!-- Not `disabled`, which would drop the keyboard focus. -->
    <Button
        type="button"
        :variant="state === 'saved' ? 'default' : 'outline'"
        class="h-11 px-3"
        :aria-disabled="state !== 'ready'"
        :aria-label="t('completion.mark_label', { name: task.name })"
        data-test="complete-task-button"
        @click="complete"
    >
        <Spinner v-if="state === 'saving'" />
        <Check v-else />
        {{ t('completion.mark') }}
    </Button>
</template>
