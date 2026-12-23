<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import TaskForm from '@/components/TaskForm.vue';
import { t } from '@/lib/i18n';
import { tasks } from '@/routes';
import { create } from '@/routes/task';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: t('nav.tasks'), href: tasks() },
            { title: t('task.create_title'), href: create() },
        ],
    },
});
</script>

<template>
    <Head :title="t('task.create_title')" />

    <div class="max-w-2xl px-4 py-6">
        <Heading :title="t('task.create_title')" />
        <TaskForm />
    </div>
</template>
