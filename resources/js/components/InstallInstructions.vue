<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import { t } from '@/lib/i18n';

/** How to put the app on the home screen. Each phone does it its own way. */
const { name } = usePage().props;

const phones = [
    {
        key: 'android',
        title: t('install.android'),
        steps: [
            t('install.android_open'),
            t('install.android_menu'),
            t('install.android_add'),
        ],
    },
    {
        key: 'iphone',
        title: t('install.iphone'),
        steps: [
            t('install.iphone_open'),
            t('install.iphone_share'),
            t('install.iphone_add'),
        ],
        note: t('install.iphone_note'),
    },
];
</script>

<template>
    <section class="space-y-3" data-test="install-instructions">
        <Heading
            variant="small"
            :title="t('install.title')"
            :description="t('install.description', { app: name })"
        />
        <div class="grid gap-3 sm:grid-cols-2">
            <div
                v-for="phone in phones"
                :key="phone.key"
                class="space-y-2 rounded-lg border p-4 text-sm"
            >
                <h3 class="font-medium">{{ phone.title }}</h3>
                <ol class="list-decimal space-y-1 pl-5">
                    <li v-for="step in phone.steps" :key="step">{{ step }}</li>
                </ol>
                <p v-if="phone.note" class="text-muted-foreground">
                    {{ phone.note }}
                </p>
            </div>
        </div>
    </section>
</template>
