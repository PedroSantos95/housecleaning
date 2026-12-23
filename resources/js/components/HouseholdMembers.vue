<script setup lang="ts">
import { Form, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { getInitials } from '@/composables/useInitials';
import { t } from '@/lib/i18n';
import { memberColorClasses } from '@/lib/memberColors';
import { destroy } from '@/routes/member';
import type { Member } from '@/types';

type RemovableMember = Member & { canRemove: boolean };

defineProps<{
    members: RemovableMember[];
}>();

const page = usePage();
const isOpen = ref(false);
// Kept while the dialog closes, so its text does not vanish first.
const removing = ref<RemovableMember | null>(null);

function askToRemove(member: RemovableMember): void {
    removing.value = member;
    isOpen.value = true;
}
</script>

<template>
    <section class="space-y-3">
        <Heading variant="small" :title="t('household.members')" />

        <ul class="divide-y rounded-lg border" data-test="members">
            <li
                v-for="member in members"
                :key="member.id"
                class="flex min-h-16 items-center gap-3 px-3 py-2"
            >
                <Avatar class="size-10">
                    <AvatarFallback :class="memberColorClasses[member.color]">
                        {{ member.emoji ?? getInitials(member.name) }}
                    </AvatarFallback>
                </Avatar>
                <div class="min-w-0 flex-1 text-sm">
                    <p class="truncate font-medium">
                        {{ member.name }}
                        <span
                            v-if="member.id === page.props.auth.member?.id"
                            class="font-normal text-muted-foreground"
                            >{{ t('member.you') }}</span
                        >
                    </p>
                    <p class="text-muted-foreground">
                        {{
                            member.role === 'admin'
                                ? t('member.admin')
                                : t('member.member')
                        }}
                    </p>
                </div>
                <Button
                    v-if="member.canRemove"
                    variant="ghost"
                    :aria-label="
                        t('member.remove_label', { name: member.name })
                    "
                    @click="askToRemove(member)"
                >
                    {{ t('member.remove') }}
                </Button>
            </li>
        </ul>

        <Dialog v-model:open="isOpen">
            <DialogContent v-if="removing">
                <Form
                    v-bind="destroy.form(removing.id)"
                    :options="{ preserveScroll: true }"
                    @success="isOpen = false"
                    class="space-y-6"
                    v-slot="{ processing }"
                >
                    <DialogHeader class="space-y-3">
                        <DialogTitle>{{
                            t('member.remove_title', { name: removing.name })
                        }}</DialogTitle>
                        <DialogDescription>
                            {{ t('member.remove_text') }}
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter class="gap-2">
                        <DialogClose as-child>
                            <Button type="button" variant="secondary">
                                {{ t('common.cancel') }}
                            </Button>
                        </DialogClose>
                        <Button
                            type="submit"
                            variant="destructive"
                            :disabled="processing"
                            data-test="confirm-remove-member-button"
                        >
                            {{ t('member.remove') }}
                        </Button>
                    </DialogFooter>
                </Form>
            </DialogContent>
        </Dialog>
    </section>
</template>
