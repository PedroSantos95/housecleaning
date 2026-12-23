<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import MemberColorPicker from '@/components/MemberColorPicker.vue';
import { Button } from '@/components/ui/button';
import {
    DialogClose,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { t } from '@/lib/i18n';
import { update } from '@/routes/member';
import type { Member } from '@/types';

/** The name, emoji and colour of a member, inside a dialog. */
defineProps<{
    member: Member;
    /** The active members of the household. */
    members: Member[];
    /** Whether it is the signed-in member. */
    isOwn: boolean;
}>();

const emit = defineEmits<{ saved: [] }>();
</script>

<template>
    <Form
        v-bind="update.form(member.id)"
        :options="{ preserveScroll: true }"
        @success="emit('saved')"
        class="min-w-0 space-y-5"
        v-slot="{ errors, processing }"
    >
        <DialogHeader class="space-y-3">
            <DialogTitle class="px-4 wrap-anywhere sm:pl-0">{{
                t('member.edit_label', { name: member.name })
            }}</DialogTitle>
            <DialogDescription>
                {{ isOwn ? t('member.edit_text_own') : t('member.edit_text') }}
            </DialogDescription>
        </DialogHeader>

        <div class="grid gap-2">
            <Label for="member-new-name">{{ t('field.name') }}</Label>
            <Input
                id="member-new-name"
                name="name"
                type="text"
                class="h-11"
                required
                maxlength="60"
                autocomplete="off"
                :default-value="member.name"
                :aria-invalid="errors.name ? true : undefined"
            />
            <InputError :message="errors.name" />
        </div>

        <div class="grid gap-2">
            <Label for="member-emoji">{{ t('field.emoji') }}</Label>
            <Input
                id="member-emoji"
                name="emoji"
                type="text"
                class="h-11"
                autocomplete="off"
                aria-describedby="member-emoji-hint"
                :default-value="member.emoji ?? ''"
                :aria-invalid="errors.emoji ? true : undefined"
            />
            <InputError :message="errors.emoji" />
            <p id="member-emoji-hint" class="text-sm text-muted-foreground">
                {{ t('member.emoji_hint') }}
            </p>
        </div>

        <fieldset class="min-w-0" aria-describedby="member-color-hint">
            <legend class="mb-2 text-sm leading-none font-medium">
                {{ t('member.color') }}
            </legend>
            <MemberColorPicker :member="member" :members="members" />
            <InputError class="mt-2" :message="errors.color" />
            <p
                id="member-color-hint"
                class="mt-2 text-sm text-muted-foreground"
            >
                {{ t('member.color_hint') }}
            </p>
        </fieldset>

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
                data-test="save-member-button"
            >
                <Spinner v-if="processing" />
                {{ t('common.save') }}
            </Button>
        </DialogFooter>
    </Form>
</template>
