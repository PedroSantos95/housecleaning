<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { ListChecks, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import EmptyPage from '@/components/EmptyPage.vue';
import Heading from '@/components/Heading.vue';
import TaskRow from '@/components/TaskRow.vue';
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
import { Spinner } from '@/components/ui/spinner';
import { removeCompletion } from '@/lib/completions';
import { formatDay } from '@/lib/dates';
import { t } from '@/lib/i18n';
import { describePastDay, describeRecord, groupByDay } from '@/lib/tasks';
import { completions as index, dashboard } from '@/routes';
import type { ListedCompletion } from '@/types';

const props = defineProps<{
    /** The records of this month, latest day first. */
    completions: ListedCompletion[];
    /** Whether they are of the whole household, for the admin. */
    showsEveryone: boolean;
    /** The day in the household, which the server works out. */
    today: string;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: t('nav.today'), href: dashboard() },
            { title: t('completion.list_title'), href: index() },
        ],
    },
});

const days = computed(() => groupByDay(props.completions));
const description = computed(() =>
    props.showsEveryone
        ? t('completion.list_description_admin')
        : t('completion.list_description'),
);
const isRemoveOpen = ref(false);
const isRemoving = ref(false);
// Kept while the dialog closes, so its text does not vanish first.
const selected = ref<ListedCompletion | null>(null);

function askToRemove(completion: ListedCompletion): void {
    selected.value = completion;
    isRemoveOpen.value = true;
}

function remove(id: number): void {
    isRemoving.value = true;
    removeCompletion(id, {
        onSuccess: () => (isRemoveOpen.value = false),
        onFinish: () => (isRemoving.value = false),
    });
}
</script>

<template>
    <Head :title="t('completion.list_title')" />

    <EmptyPage
        v-if="completions.length === 0"
        :title="t('completion.list_title')"
        :description="description"
        :empty-title="t('completion.list_empty_title')"
        :empty-description="t('completion.list_empty_text')"
        :icon="ListChecks"
    />

    <div v-else class="max-w-2xl space-y-6 px-4 py-6">
        <Heading
            class="mb-6!"
            :title="t('completion.list_title')"
            :description="description"
        />

        <section
            v-for="group in days"
            :key="group.day"
            class="space-y-2"
            data-test="completion-day"
        >
            <Heading
                variant="small"
                :title="describePastDay(group.day, today)"
            />
            <ul class="divide-y rounded-lg border">
                <TaskRow
                    v-for="completion in group.completions"
                    :key="completion.id"
                    :task="completion"
                    :detail="describeRecord(completion, showsEveryone)"
                >
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        class="size-11"
                        :aria-label="
                            t('completion.remove_label', {
                                name: completion.name,
                            })
                        "
                        data-test="remove-completion-button"
                        @click="askToRemove(completion)"
                    >
                        <Trash2 />
                    </Button>
                </TaskRow>
            </ul>
        </section>
    </div>

    <Dialog v-model:open="isRemoveOpen">
        <DialogContent v-if="selected">
            <DialogHeader class="space-y-3">
                <DialogTitle class="px-4 sm:pl-0">{{
                    t('completion.remove_title', { name: selected.name })
                }}</DialogTitle>
                <DialogDescription>
                    {{
                        t('completion.remove_text', {
                            day: formatDay(selected.done_on),
                            member: selected.member_name,
                        })
                    }}
                </DialogDescription>
            </DialogHeader>
            <DialogFooter class="gap-2">
                <DialogClose as-child>
                    <Button type="button" variant="secondary">
                        {{ t('common.cancel') }}
                    </Button>
                </DialogClose>
                <Button
                    type="button"
                    variant="destructive"
                    :disabled="isRemoving"
                    data-test="confirm-remove-completion-button"
                    @click="remove(selected.id)"
                >
                    <Spinner v-if="isRemoving" />
                    {{ t('completion.remove') }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
