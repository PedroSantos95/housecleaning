<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import TaskForm from '@/components/TaskForm.vue';
import { t } from '@/lib/i18n';
import { tasks } from '@/routes';
import { edit } from '@/routes/task';
import type { Task } from '@/types';

defineProps<{
    task: Task;
}>();

defineOptions({
    layout: (props: { task: Task }) => ({
        breadcrumbs: [
            { title: t('nav.tasks'), href: tasks() },
            { title: t('task.edit_title'), href: edit(props.task.id) },
        ],
    }),
});
</script>

<template>
    <Head :title="t('task.edit_title')" />

    <div class="max-w-2xl px-4 py-6">
        <Heading :title="t('task.edit_title')" />
        <TaskForm :key="task.id" :task="task" />
    </div>
</template>
