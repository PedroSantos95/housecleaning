<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import HouseholdInvitations from '@/components/HouseholdInvitations.vue';
import HouseholdMembers from '@/components/HouseholdMembers.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useHousehold } from '@/composables/useHousehold';
import { t } from '@/lib/i18n';
import { show, update } from '@/routes/household';
import type { Invitation, ListedMember } from '@/types';

defineProps<{
    canUpdate: boolean;
    members: ListedMember[];
    invitations: Invitation[] | null;
    isFull: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: t('nav.household'), href: show() }],
    },
});

const household = useHousehold();
</script>

<template>
    <Head :title="t('nav.household')" />

    <div class="max-w-2xl space-y-10 px-4 py-6">
        <Heading :title="household.name" class="mb-0" />

        <HouseholdMembers :members="members" :can-add="canUpdate && !isFull" />

        <HouseholdInvitations
            v-if="invitations !== null"
            :invitations="invitations"
            :members="members"
            :is-full="isFull"
        />

        <Form
            v-if="canUpdate"
            v-bind="update.form(household.id)"
            :options="{ preserveScroll: true }"
            v-slot="{ errors, processing }"
            class="space-y-4"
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
                    :default-value="household.name"
                />
                <InputError :message="errors.name" />
            </div>

            <Button
                type="submit"
                :disabled="processing"
                data-test="rename-household-button"
            >
                <Spinner v-if="processing" />
                {{ t('common.save') }}
            </Button>
        </Form>
    </div>
</template>
