<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { t } from '@/lib/i18n';
import { logout } from '@/routes';
import { store } from '@/routes/household';

defineOptions({
    layout: {
        title: t('household.create_title'),
        description: t('household.create_description'),
    },
});
</script>

<template>
    <Head :title="t('household.create_title')" />

    <Form
        v-bind="store.form()"
        v-slot="{ errors, processing }"
        class="flex flex-col gap-6"
    >
        <div class="grid gap-2">
            <Label for="name">{{ t('field.household_name') }}</Label>
            <Input
                id="name"
                name="name"
                type="text"
                required
                maxlength="60"
                autocomplete="off"
                v-focus
                :placeholder="t('field.household_name_placeholder')"
            />
            <InputError :message="errors.name" />
        </div>

        <Button
            type="submit"
            class="w-full"
            :disabled="processing"
            data-test="create-household-button"
        >
            <Spinner v-if="processing" />
            {{ t('household.create_submit') }}
        </Button>

        <TextLink :href="logout()" as="button" class="mx-auto block text-sm">
            {{ t('nav.logout') }}
        </TextLink>
    </Form>
</template>
