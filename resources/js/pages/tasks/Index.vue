<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { ListChecks } from '@lucide/vue';
import EmptyPage from '@/components/EmptyPage.vue';
import { t } from '@/lib/i18n';
import { tasks } from '@/routes';

defineOptions({
    layout: {
        breadcrumbs: [{ title: t('nav.tasks'), href: tasks() }],
    },
});
</script>

<template>
    <Head :title="t('nav.tasks')" />

    <EmptyPage
        :title="t('nav.tasks')"
        :empty-title="t('tasks.empty_title')"
        :empty-description="t('tasks.empty_description')"
        :icon="ListChecks"
    />
</template>
