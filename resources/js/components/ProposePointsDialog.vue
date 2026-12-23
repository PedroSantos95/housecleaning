<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { t } from '@/lib/i18n';
import { formatPoints } from '@/lib/tasks';
import { store } from '@/routes/proposal';
import type { ActiveTask } from '@/types';

/** Asks a member what a task should be worth. */
defineProps<{
    task: ActiveTask;
}>();

const isOpen = defineModel<boolean>('open', { required: true });
</script>

<template>
    <Dialog v-model:open="isOpen">
        <DialogContent>
            <Form
                v-bind="store.form(task.id)"
                :options="{ preserveScroll: true }"
                @success="isOpen = false"
                class="space-y-6"
                v-slot="{ errors, processing }"
            >
                <DialogHeader class="space-y-3">
                    <DialogTitle class="px-4 wrap-anywhere sm:pl-0">{{
                        t('proposal.propose_title', { name: task.name })
                    }}</DialogTitle>
                    <DialogDescription>
                        {{
                            t('proposal.propose_text', {
                                points: formatPoints(task.points),
                            })
                        }}
                        <template v-if="task.own_proposal">{{
                            t('proposal.replaces', {
                                points: formatPoints(task.own_proposal.points),
                            })
                        }}</template>
                    </DialogDescription>
                </DialogHeader>
                <div class="grid gap-2">
                    <Label for="proposal-points">{{ t('task.points') }}</Label>
                    <!-- Text, for the same reason as in TaskForm. -->
                    <Input
                        id="proposal-points"
                        name="points"
                        type="text"
                        inputmode="numeric"
                        class="h-11"
                        required
                        autocomplete="off"
                        :default-value="task.own_proposal?.points"
                        :aria-invalid="errors.points ? true : undefined"
                    />
                    <InputError :message="errors.points" />
                </div>
                <div class="grid gap-2">
                    <Label for="proposal-reason">{{
                        t('proposal.reason')
                    }}</Label>
                    <Input
                        id="proposal-reason"
                        name="reason"
                        type="text"
                        class="h-11"
                        maxlength="200"
                        autocomplete="off"
                        :placeholder="t('proposal.reason_placeholder')"
                        :default-value="task.own_proposal?.reason ?? ''"
                        :aria-invalid="errors.reason ? true : undefined"
                    />
                    <InputError :message="errors.reason" />
                </div>
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button type="button" variant="secondary" class="h-11">
                            {{ t('common.cancel') }}
                        </Button>
                    </DialogClose>
                    <Button
                        type="submit"
                        class="h-11"
                        :disabled="processing"
                        data-test="send-proposal-button"
                    >
                        <Spinner v-if="processing" />
                        {{ t('proposal.send') }}
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
