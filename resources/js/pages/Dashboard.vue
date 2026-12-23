<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { SquareCheckBig } from '@lucide/vue';
import EmptyPage from '@/components/EmptyPage.vue';
import { useHousehold } from '@/composables/useHousehold';
import { formatDay, today } from '@/lib/dates';
import { t } from '@/lib/i18n';
import { dashboard } from '@/routes';

defineOptions({
    layout: {
        breadcrumbs: [{ title: t('nav.today'), href: dashboard() }],
    },
});

const household = useHousehold();
</script>

<template>
    <Head :title="t('nav.today')" />

    <EmptyPage
        :title="t('nav.today')"
        :description="formatDay(today(household.timezone))"
        :empty-title="t('today.empty_title')"
        :empty-description="t('today.empty_description')"
        :icon="SquareCheckBig"
    />
</template>
