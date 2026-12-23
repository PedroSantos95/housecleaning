<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';
import Heading from '@/components/Heading.vue';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
} from '@/components/ui/select';
import { t } from '@/lib/i18n';
import { edit, update } from '@/routes/reminder';

/** The hour of the daily email, or null when it is off. */
defineProps<{ hour: number | null }>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: t('reminder.title'), href: edit() }],
    },
});

/** The hour a person starts with when they turn the reminder on. */
const DEFAULT_HOUR = 8;
const hours = Array.from({ length: 24 }, (_, hour) => hour);

const page = usePage();
const email = computed(() => page.props.auth.user.email);
const isSaving = ref(false);

function formatHour(hour: number): string {
    return `${String(hour).padStart(2, '0')}:00`;
}

/** The page shows what the server has, so it only changes when this succeeds. */
function save(hour: number | null): void {
    router.patch(
        update().url,
        { hour },
        {
            preserveScroll: true,
            onStart: () => (isSaving.value = true),
            onError: (errors) => {
                toast.error(errors.hour ?? t('common.error'));
            },
            onFinish: () => (isSaving.value = false),
        },
    );
}
</script>

<template>
    <Head :title="t('reminder.title')" />

    <h1 class="sr-only">{{ t('reminder.title') }}</h1>

    <div class="space-y-6">
        <Heading
            variant="small"
            :title="t('reminder.title')"
            :description="t('reminder.description', { email })"
        />

        <Label
            for="reminder-enabled"
            class="min-h-14 gap-3 rounded-lg border px-3 py-2"
        >
            <Checkbox
                id="reminder-enabled"
                class="size-5"
                :model-value="hour !== null"
                :disabled="isSaving"
                data-test="reminder-checkbox"
                @update:model-value="
                    (value) => save(value === true ? DEFAULT_HOUR : null)
                "
            />
            {{ t('reminder.enable') }}
        </Label>

        <div v-if="hour !== null" class="grid gap-2">
            <span id="reminder-hour-label" class="text-sm font-medium">{{
                t('reminder.hour')
            }}</span>
            <Select
                :model-value="hour"
                :disabled="isSaving"
                @update:model-value="(value) => save(Number(value))"
            >
                <SelectTrigger
                    class="w-full data-[size=default]:h-11 sm:w-40"
                    aria-labelledby="reminder-hour-label reminder-hour-value"
                    data-test="reminder-hour-trigger"
                >
                    <span id="reminder-hour-value">{{ formatHour(hour) }}</span>
                </SelectTrigger>
                <SelectContent>
                    <SelectItem
                        v-for="option in hours"
                        :key="option"
                        :value="option"
                        class="min-h-11"
                        data-test="reminder-hour-option"
                    >
                        {{ formatHour(option) }}
                    </SelectItem>
                </SelectContent>
            </Select>
        </div>
    </div>
</template>
