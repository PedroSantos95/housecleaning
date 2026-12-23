<script setup lang="ts">
import { Form, Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { t } from '@/lib/i18n';
import { login, register } from '@/routes';
import { accept, dismiss } from '@/routes/invitation';
import type { Auth, InvitationRefusal } from '@/types';

type Props = {
    householdName: string | null;
    refusal: InvitationRefusal | null;
};

const props = defineProps<Props>();

defineOptions({
    layout: ({ householdName, refusal, auth }: Props & { auth: Auth }) =>
        refusal === null
            ? {
                  title: t('invitation.title', {
                      household: householdName ?? '',
                  }),
                  description: auth.user
                      ? t('invitation.member_text')
                      : t('invitation.guest_text'),
              }
            : {
                  title: t(`invitation.${refusal}_title`),
                  description: t(`invitation.${refusal}_text`),
              },
});

const page = usePage();
const isSignedIn = computed(() => Boolean(page.props.auth.user));
const title = computed(() =>
    props.refusal === null
        ? t('invitation.title', { household: props.householdName ?? '' })
        : t(`invitation.${props.refusal}_title`),
);
</script>

<template>
    <Head :title="title" />

    <div class="flex flex-col gap-3">
        <template v-if="refusal === null">
            <Form
                v-if="isSignedIn"
                v-bind="accept.form()"
                v-slot="{ processing }"
            >
                <Button
                    type="submit"
                    class="w-full"
                    :disabled="processing"
                    data-test="accept-invitation-button"
                >
                    <Spinner v-if="processing" />
                    {{ t('invitation.join') }}
                </Button>
            </Form>
            <template v-else>
                <Button as-child>
                    <Link :href="register()">{{
                        t('invitation.register')
                    }}</Link>
                </Button>
                <Button as-child variant="outline">
                    <Link :href="login()">{{ t('invitation.login') }}</Link>
                </Button>
            </template>
        </template>

        <Form v-bind="dismiss.form()" v-slot="{ processing }">
            <Button
                type="submit"
                class="w-full"
                :variant="refusal === null ? 'ghost' : 'default'"
                :disabled="processing"
            >
                {{
                    refusal === null
                        ? t('invitation.dismiss')
                        : t('invitation.leave')
                }}
            </Button>
        </Form>
    </div>
</template>
