<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { CalendarDays } from '@lucide/vue';
import EmptyPage from '@/components/EmptyPage.vue';
import { t } from '@/lib/i18n';
import { calendar } from '@/routes';

defineOptions({
    layout: {
        breadcrumbs: [{ title: t('nav.calendar'), href: calendar() }],
    },
});
</script>

<template>
    <Head :title="t('nav.calendar')" />

    <EmptyPage
        :title="t('nav.calendar')"
        :empty-title="t('calendar.empty_title')"
        :empty-description="t('calendar.empty_description')"
        :icon="CalendarDays"
    />
</template>
