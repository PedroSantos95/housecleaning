<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import type { ButtonVariants } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { formatMonth } from '@/lib/dates';
import { t } from '@/lib/i18n';
import { update } from '@/routes/prize';
import type { MonthPrize } from '@/types';

/** Opens a dialog where the admin writes the prize of a month. */
defineOptions({ inheritAttrs: false });

defineProps<{
    prize: MonthPrize;
    variant?: ButtonVariants['variant'];
}>();

const isOpen = ref(false);
</script>

<template>
    <Dialog v-model:open="isOpen">
        <DialogTrigger as-child>
            <Button v-bind="$attrs" type="button" :variant="variant">
                <slot />
            </Button>
        </DialogTrigger>
        <DialogContent>
            <Form
                v-bind="update.form(prize.month)"
                :options="{ preserveScroll: true }"
                @success="isOpen = false"
                class="space-y-6"
                v-slot="{ errors, processing }"
            >
                <DialogHeader class="space-y-3">
                    <DialogTitle>{{ t('prize.dialog_title') }}</DialogTitle>
                    <DialogDescription>{{
                        t('prize.dialog_text', {
                            month: formatMonth(prize.month).toLowerCase(),
                        })
                    }}</DialogDescription>
                </DialogHeader>
                <div class="grid gap-2">
                    <Label for="prize-description">{{
                        t('prize.field')
                    }}</Label>
                    <!-- No maxlength: it would cut a pasted text in silence,
                    and it counts an emoji as two. -->
                    <Input
                        id="prize-description"
                        name="description"
                        type="text"
                        class="h-11"
                        required
                        autocomplete="off"
                        :placeholder="t('prize.placeholder')"
                        :default-value="prize.description ?? ''"
                        :aria-invalid="errors.description ? true : undefined"
                    />
                    <InputError :message="errors.description" />
                </div>
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button type="button" variant="secondary" class="h-11">
                            {{ t('common.cancel') }}
                        </Button>
                    </DialogClose>
                    <Button
                        type="submit"
                        class="h-11"
                        :disabled="processing"
                        data-test="save-prize-button"
                    >
                        <Spinner v-if="processing" />
                        {{ t('common.save') }}
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
