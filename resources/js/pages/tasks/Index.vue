<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { ListChecks, Plus } from '@lucide/vue';
import { computed, ref } from 'vue';
import DoneByPicker from '@/components/DoneByPicker.vue';
import EmptyPage from '@/components/EmptyPage.vue';
import Heading from '@/components/Heading.vue';
import ProposePointsDialog from '@/components/ProposePointsDialog.vue';
import TaskList from '@/components/TaskList.vue';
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
import { useDoneBy } from '@/composables/useDoneBy';
import { t } from '@/lib/i18n';
import { groupByFrequency } from '@/lib/tasks';
import { completions, proposals, tasks as index } from '@/routes';
import { create, destroy, starters } from '@/routes/task';
import type { ActiveTask, ListedTask, MemberChoice, Task } from '@/types';

const props = defineProps<{
    tasks: ActiveTask[];
    /** Empty for anyone but the admin. */
    inactiveTasks: ListedTask[];
    canManage: boolean;
    /** How many proposals wait for the admin. */
    openProposals: number;
    /** The day in the household, which the server works out. */
    today: string;
    /** The days before today that take records. */
    earlierDays: string[];
    /** The people the admin can record for. Empty for anyone else. */
    members: MemberChoice[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: t('nav.tasks'), href: index() }],
    },
});

const doneBy = useDoneBy(() => props.members);
const groups = computed(() => groupByFrequency(props.tasks));
const isDeleteOpen = ref(false);
// Kept while the dialog closes, so its text does not vanish first.
const selected = ref<Task | null>(null);

const isProposeOpen = ref(false);
const proposedId = ref<number | null>(null);
const proposed = computed(() =>
    props.tasks.find((task) => task.id === proposedId.value),
);

function askToPropose(task: Task): void {
    proposedId.value = task.id;
    isProposeOpen.value = true;
}

function askToDelete(task: Task): void {
    selected.value = task;
    isDeleteOpen.value = true;
}
</script>

<template>
    <Head :title="t('nav.tasks')" />

    <EmptyPage
        v-if="tasks.length === 0 && inactiveTasks.length === 0"
        :title="t('nav.tasks')"
        :empty-title="t('task.empty_title')"
        :empty-description="
            canManage ? t('task.empty_admin') : t('task.empty_member')
        "
        :icon="ListChecks"
    >
        <div v-if="canManage" class="mt-6 grid gap-2">
            <Form v-bind="starters.form()" v-slot="{ processing }">
                <Button
                    type="submit"
                    class="h-11 w-full"
                    :disabled="processing"
                    data-test="add-starters-button"
                >
                    <Spinner v-if="processing" />
                    {{ t('task.add_starters') }}
                </Button>
            </Form>
            <Button as-child variant="outline" class="h-11">
                <Link :href="create()">{{ t('task.create_submit') }}</Link>
            </Button>
        </div>
    </EmptyPage>

    <div v-else class="max-w-2xl space-y-8 px-4 py-6">
        <div class="flex items-start justify-between gap-4">
            <Heading
                class="mb-0!"
                :title="t('nav.tasks')"
                :description="
                    canManage
                        ? t('task.description_admin')
                        : t('task.description_member')
                "
            />
            <Button
                v-if="canManage"
                as-child
                class="h-11"
                data-test="new-task-button"
            >
                <Link :href="create()"><Plus />{{ t('task.add') }}</Link>
            </Button>
        </div>

        <DoneByPicker v-if="tasks.length > 0" :members="members" />

        <p v-if="tasks.length === 0" class="text-sm text-muted-foreground">
            {{ t('task.empty_active') }}
        </p>

        <section v-for="group in groups" :key="group.days" class="space-y-3">
            <Heading
                variant="small"
                :title="t(group.label)"
                :description="t(group.hint)"
            />
            <TaskList
                :tasks="group.tasks"
                :today="today"
                :earlier-days="earlierDays"
                :done-by="doneBy"
                :can-manage="canManage"
                @delete="askToDelete"
                @propose="askToPropose"
            />
        </section>

        <section
            v-if="inactiveTasks.length > 0"
            class="space-y-3"
            data-test="inactive-tasks"
        >
            <Heading
                variant="small"
                :title="t('task.inactive')"
                :description="t('task.inactive_hint')"
            />
            <TaskList
                :tasks="inactiveTasks"
                :today="today"
                :earlier-days="earlierDays"
                :can-manage="canManage"
                inactive
                @delete="askToDelete"
            />
        </section>

        <div class="grid gap-2">
            <Button as-child variant="outline" class="h-11 w-full">
                <Link :href="proposals()" data-test="see-proposals">{{
                    openProposals > 0
                        ? t('proposal.see_list_count', { count: openProposals })
                        : t('proposal.see_list')
                }}</Link>
            </Button>
            <Button as-child variant="outline" class="h-11 w-full">
                <Link :href="completions()" data-test="see-completions">{{
                    t('completion.see_list')
                }}</Link>
            </Button>
        </div>
    </div>

    <ProposePointsDialog
        v-if="proposed"
        v-model:open="isProposeOpen"
        :task="proposed"
    />

    <Dialog v-model:open="isDeleteOpen">
        <DialogContent v-if="selected">
            <Form
                v-bind="destroy.form(selected.id)"
                :options="{ preserveScroll: true }"
                @success="isDeleteOpen = false"
                class="space-y-6"
                v-slot="{ processing }"
            >
                <DialogHeader class="space-y-3">
                    <DialogTitle>{{
                        t('task.delete_title', { name: selected.name })
                    }}</DialogTitle>
                    <DialogDescription>
                        {{ t('task.delete_text') }}
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button type="button" variant="secondary">
                            {{ t('common.cancel') }}
                        </Button>
                    </DialogClose>
                    <Button
                        type="submit"
                        variant="destructive"
                        :disabled="processing"
                        data-test="confirm-delete-task-button"
                    >
                        {{ t('task.delete') }}
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
