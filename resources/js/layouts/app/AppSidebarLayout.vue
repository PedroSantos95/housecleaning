<script setup lang="ts">
import AppContent from '@/components/AppContent.vue';
import AppShell from '@/components/AppShell.vue';
import AppSidebar from '@/components/AppSidebar.vue';
import AppSidebarHeader from '@/components/AppSidebarHeader.vue';
import BottomNav from '@/components/BottomNav.vue';
import CelebrationLayer from '@/components/CelebrationLayer.vue';
import { Toaster } from '@/components/ui/sonner';
import type { BreadcrumbItem } from '@/types';

type Props = {
    breadcrumbs?: BreadcrumbItem[];
};

withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
});
</script>

<template>
    <AppShell variant="sidebar">
        <AppSidebar />
        <AppContent
            variant="sidebar"
            class="min-w-0 overflow-x-clip pb-16 md:pb-0"
        >
            <AppSidebarHeader :breadcrumbs="breadcrumbs" />
            <slot />
        </AppContent>
        <BottomNav />
        <CelebrationLayer />
        <!-- On a phone, keep messages above the bottom navigation. -->
        <Toaster
            :offset="{
                bottom: 'calc(1.5rem + var(--safe-bottom))',
                right: 'calc(1.5rem + var(--safe-right))',
            }"
            :mobile-offset="{ bottom: 'calc(5rem + var(--safe-bottom))' }"
        />
    </AppShell>
</template>
