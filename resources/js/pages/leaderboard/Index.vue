<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Trophy } from '@lucide/vue';
import EmptyPage from '@/components/EmptyPage.vue';
import { t } from '@/lib/i18n';
import { leaderboard } from '@/routes';

defineOptions({
    layout: {
        breadcrumbs: [{ title: t('nav.leaderboard'), href: leaderboard() }],
    },
});
</script>

<template>
    <Head :title="t('nav.leaderboard')" />

    <EmptyPage
        :title="t('nav.leaderboard')"
        :empty-title="t('leaderboard.empty_title')"
        :empty-description="t('leaderboard.empty_description')"
        :icon="Trophy"
    />
</template>
