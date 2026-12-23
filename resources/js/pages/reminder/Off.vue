<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { dashboard } from '@/routes';

/** Where the link in a reminder email leads, also when signed out. */
defineOptions({
    layout: {
        title: t('reminder.off_title'),
        description: t('reminder.off_text'),
    },
});
</script>

<template>
    <Head :title="t('reminder.off_title')" />

    <Button as-child class="h-11">
        <Link :href="dashboard()">{{ t('reminder.open_today') }}</Link>
    </Button>
</template>
