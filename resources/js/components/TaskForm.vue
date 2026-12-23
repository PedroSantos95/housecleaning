<script setup lang="ts">
import { Form, Link } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { t } from '@/lib/i18n';
import { taskFrequencies } from '@/lib/tasks';
import { tasks } from '@/routes';
import { store, update } from '@/routes/task';
import type { Task } from '@/types';

/** Without a task, the form creates one. */
defineProps<{
    task?: Task;
}>();
</script>

<template>
    <Form
        v-bind="task ? update.form(task.id) : store.form()"
        v-slot="{ errors, processing }"
        class="space-y-6"
    >
        <div class="grid gap-2">
            <Label for="task-name">{{ t('task.name') }}</Label>
            <Input
                id="task-name"
                name="name"
                type="text"
                class="h-11"
                required
                maxlength="60"
                autocomplete="off"
                v-focus="!task"
                :placeholder="t('task.name_placeholder')"
                :default-value="task?.name"
                :aria-invalid="errors.name ? true : undefined"
            />
            <InputError :message="errors.name" />
        </div>

        <div class="grid grid-cols-2 items-start gap-4">
            <div class="grid gap-2">
                <Label for="task-points">{{ t('task.points') }}</Label>
                <!-- Text, so that the server explains what is wrong with a
                     value the browser would drop from a number field. -->
                <Input
                    id="task-points"
                    name="points"
                    type="text"
                    inputmode="numeric"
                    class="h-11"
                    required
                    autocomplete="off"
                    aria-describedby="task-points-hint"
                    :default-value="task?.points"
                    :aria-invalid="errors.points ? true : undefined"
                />
            </div>
            <div class="grid gap-2">
                <Label for="task-emoji">{{ t('field.emoji') }}</Label>
                <Input
                    id="task-emoji"
                    name="emoji"
                    type="text"
                    class="h-11"
                    autocomplete="off"
                    placeholder="🍽️"
                    :default-value="task?.emoji ?? ''"
                    :aria-invalid="errors.emoji ? true : undefined"
                />
            </div>
            <div class="col-span-2 -mt-2 space-y-1">
                <InputError :message="errors.points" />
                <InputError :message="errors.emoji" />
                <p id="task-points-hint" class="text-sm text-muted-foreground">
                    {{ t('task.points_hint') }}
                </p>
            </div>
        </div>

        <fieldset class="grid gap-2" aria-describedby="task-frequency-hint">
            <legend class="mb-2 text-sm leading-none font-medium">
                {{ t('task.frequency') }}
            </legend>
            <label
                v-for="frequency in taskFrequencies"
                :key="frequency.days"
                class="flex min-h-11 cursor-pointer items-center gap-3 rounded-md border px-3 py-2 text-sm has-checked:border-primary has-checked:bg-accent has-focus-visible:ring-[3px] has-focus-visible:ring-ring/50"
            >
                <input
                    type="radio"
                    name="interval_days"
                    class="size-4 accent-primary outline-none"
                    :value="frequency.days"
                    :checked="frequency.days === (task?.interval_days ?? 1)"
                />
                <span class="font-medium">{{ t(frequency.label) }}</span>
                <span class="ml-auto text-muted-foreground">{{
                    t(frequency.hint)
                }}</span>
            </label>
            <InputError :message="errors.interval_days" />
            <p id="task-frequency-hint" class="text-sm text-muted-foreground">
                {{ t('task.frequency_hint') }}
            </p>
        </fieldset>

        <div class="flex gap-2">
            <Button
                type="submit"
                class="h-11 flex-1 sm:flex-none"
                :disabled="processing"
                data-test="save-task-button"
            >
                <Spinner v-if="processing" />
                {{ task ? t('common.save') : t('task.create_submit') }}
            </Button>
            <Button as-child variant="secondary" class="h-11">
                <Link :href="tasks()">{{ t('common.cancel') }}</Link>
            </Button>
        </div>
    </Form>
</template>
