<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { toast } from 'vue-sonner';
import Heading from '@/components/Heading.vue';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { t } from '@/lib/i18n';
import { overdueBonus } from '@/routes/household';
import type { OverdueBonus } from '@/types';

/** The rule that overdue tasks are worth more. Only the admin changes it. */
const props = defineProps<{
    householdId: number;
    bonus: OverdueBonus;
    canUpdate: boolean;
}>();

const isSaving = ref(false);

/** The box shows what the server has, so it only changes when this succeeds. */
function save(enabled: boolean): void {
    router.patch(
        overdueBonus(props.householdId).url,
        { enabled },
        {
            preserveScroll: true,
            onStart: () => (isSaving.value = true),
            onError: () => {
                toast.error(t('common.error'));
            },
            onFinish: () => (isSaving.value = false),
        },
    );
}
</script>

<template>
    <section class="space-y-3" data-test="overdue-bonus">
        <Heading
            variant="small"
            :title="t('bonus.title')"
            :description="
                t('bonus.description', {
                    daily: bonus.dailyPercent,
                    max: bonus.maxPercent,
                })
            "
        />
        <Label
            v-if="canUpdate"
            for="overdue-bonus"
            class="min-h-14 gap-3 rounded-lg border px-3 py-2"
        >
            <Checkbox
                id="overdue-bonus"
                class="size-5"
                :model-value="bonus.enabled"
                :disabled="isSaving"
                data-test="overdue-bonus-checkbox"
                @update:model-value="(value) => save(value === true)"
            />
            {{ t('bonus.enable') }}
        </Label>
    </section>
</template>
