<script setup lang="ts">
import { Form, usePage } from '@inertiajs/vue3';
import { Check, Copy, Link2, Share2 } from '@lucide/vue';
import { useClipboard, useShare } from '@vueuse/core';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useHousehold } from '@/composables/useHousehold';
import { dayOf, formatDay, timeOf } from '@/lib/dates';
import { t } from '@/lib/i18n';
import { destroy, store } from '@/routes/invitation';
import type { Invitation } from '@/types';

defineProps<{
    invitations: Invitation[];
    isFull: boolean;
}>();

const page = usePage();
const household = useHousehold();
// The server only sends the link in the answer that creates it.
const link = computed(() => page.flash.invitationUrl);

// `legacy` also copies where the clipboard needs HTTPS and there is none.
const { copy, copied } = useClipboard({ legacy: true });
const { share, isSupported: canShare } = useShare();

async function shareLink(url: string): Promise<void> {
    try {
        await share({
            text: t('invitation.share_text', {
                household: household.value.name,
            }),
            url,
        });
    } catch {
        // The person closed the share sheet.
    }
}

function expiry(invitation: Invitation): { day: string; time: string } {
    const { timezone } = household.value;

    return {
        day: formatDay(dayOf(invitation.expires_at, timezone)),
        time: timeOf(invitation.expires_at, timezone),
    };
}
</script>

<template>
    <section class="space-y-3">
        <Heading
            variant="small"
            :title="t('invitation.section_title')"
            :description="t('invitation.section_description')"
        />

        <p v-if="isFull" class="text-sm">
            {{ t('invitation.household_full') }}
        </p>
        <Form
            v-else
            v-bind="store.form()"
            :options="{ preserveScroll: true }"
            v-slot="{ processing }"
        >
            <Button
                type="submit"
                class="w-full sm:w-auto"
                :disabled="processing"
                data-test="create-invitation-button"
            >
                <Spinner v-if="processing" />
                {{ t('invitation.create') }}
            </Button>
        </Form>

        <div
            v-if="link"
            class="space-y-3 rounded-lg border bg-muted/50 p-3"
            role="status"
            data-test="invitation-link"
        >
            <div class="grid gap-2">
                <Label for="invitation-link">{{ t('invitation.link') }}</Label>
                <Input
                    id="invitation-link"
                    :model-value="link"
                    readonly
                    class="bg-background"
                    @focus="$event.target.select()"
                />
                <p class="text-sm text-muted-foreground">
                    {{ t('invitation.link_hint') }}
                </p>
            </div>
            <div class="flex gap-2">
                <Button
                    type="button"
                    class="flex-1 sm:flex-none"
                    @click="copy(link)"
                >
                    <Check v-if="copied" />
                    <Copy v-else />
                    {{ copied ? t('invitation.copied') : t('invitation.copy') }}
                </Button>
                <Button
                    v-if="canShare"
                    type="button"
                    variant="outline"
                    class="flex-1 sm:flex-none"
                    @click="shareLink(link)"
                >
                    <Share2 />
                    {{ t('invitation.share') }}
                </Button>
            </div>
        </div>

        <ul
            v-if="invitations.length > 0"
            class="divide-y rounded-lg border"
            data-test="invitations"
        >
            <li
                v-for="invitation in invitations"
                :key="invitation.id"
                class="flex min-h-16 items-center gap-3 px-3 py-2"
            >
                <Link2 class="mx-2.5 size-5 shrink-0 text-muted-foreground" />
                <div class="min-w-0 flex-1 text-sm">
                    <p class="font-medium">{{ t('invitation.pending') }}</p>
                    <p class="text-muted-foreground">
                        {{ t('invitation.expires', expiry(invitation)) }}
                    </p>
                </div>
                <Form
                    v-bind="destroy.form(invitation.id)"
                    :options="{ preserveScroll: true }"
                    v-slot="{ processing }"
                >
                    <Button
                        type="submit"
                        variant="ghost"
                        :disabled="processing"
                        :aria-label="
                            t('invitation.revoke_label', expiry(invitation))
                        "
                    >
                        {{ t('invitation.revoke') }}
                    </Button>
                </Form>
            </li>
        </ul>
    </section>
</template>
