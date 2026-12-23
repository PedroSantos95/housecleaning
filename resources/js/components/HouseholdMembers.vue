<script setup lang="ts">
import { Form, router, usePage } from '@inertiajs/vue3';
import { EllipsisVertical, Link2, Pencil, UserMinus } from '@lucide/vue';
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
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
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { getInitials } from '@/composables/useInitials';
import { t } from '@/lib/i18n';
import { memberColorClasses } from '@/lib/memberColors';
import { destroy, invite, store, update } from '@/routes/member';
import type { ListedMember } from '@/types';

defineProps<{
    members: ListedMember[];
    canAdd: boolean;
}>();

const page = usePage();
const isRenameOpen = ref(false);
const isRemoveOpen = ref(false);
// Kept while a dialog closes, so its text does not vanish first.
const selected = ref<ListedMember | null>(null);

function askForName(member: ListedMember): void {
    selected.value = member;
    isRenameOpen.value = true;
}

function askToRemove(member: ListedMember): void {
    selected.value = member;
    isRemoveOpen.value = true;
}

function createInvitation(member: ListedMember): void {
    router.post(invite(member.id).url, {}, { preserveScroll: true });
}

function describe(member: ListedMember): string {
    if (!member.hasAccount) {
        return t('member.no_account');
    }

    return member.role === 'admin' ? t('member.admin') : t('member.member');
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
                        {{ describe(member) }}
                    </p>
                </div>
                <DropdownMenu v-if="member.canUpdate">
                    <DropdownMenuTrigger as-child>
                        <Button
                            variant="ghost"
                            size="icon"
                            class="size-11"
                            :aria-label="
                                t('member.actions', { name: member.name })
                            "
                        >
                            <EllipsisVertical />
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end">
                        <DropdownMenuItem
                            class="min-h-11"
                            @select="askForName(member)"
                        >
                            <Pencil />
                            {{ t('member.rename') }}
                        </DropdownMenuItem>
                        <DropdownMenuItem
                            v-if="!member.hasAccount"
                            class="min-h-11"
                            @select="createInvitation(member)"
                        >
                            <Link2 />
                            {{ t('member.invite') }}
                        </DropdownMenuItem>
                        <DropdownMenuItem
                            v-if="member.canRemove"
                            class="min-h-11"
                            variant="destructive"
                            @select="askToRemove(member)"
                        >
                            <UserMinus />
                            {{ t('member.remove') }}
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </li>
        </ul>

        <Form
            v-if="canAdd"
            v-bind="store.form()"
            :options="{ preserveScroll: true }"
            reset-on-success
            class="grid gap-2"
            v-slot="{ errors, processing }"
        >
            <Label for="member-name">{{ t('member.add_label') }}</Label>
            <div class="flex gap-2">
                <Input
                    id="member-name"
                    name="name"
                    type="text"
                    required
                    maxlength="60"
                    autocomplete="off"
                    :placeholder="t('member.name_placeholder')"
                />
                <Button
                    type="submit"
                    :disabled="processing"
                    data-test="add-member-button"
                >
                    <Spinner v-if="processing" />
                    {{ t('member.add') }}
                </Button>
            </div>
            <InputError :message="errors.name" />
            <p class="text-sm text-muted-foreground">
                {{ t('member.add_hint') }}
            </p>
        </Form>

        <Dialog v-model:open="isRenameOpen">
            <DialogContent v-if="selected">
                <Form
                    v-bind="update.form(selected.id)"
                    :options="{ preserveScroll: true }"
                    @success="isRenameOpen = false"
                    class="space-y-6"
                    v-slot="{ errors, processing }"
                >
                    <DialogHeader class="space-y-3">
                        <DialogTitle>{{
                            t('member.rename_title', { name: selected.name })
                        }}</DialogTitle>
                        <DialogDescription>
                            {{ t('member.rename_text') }}
                        </DialogDescription>
                    </DialogHeader>
                    <div class="grid gap-2">
                        <Label for="member-new-name">{{
                            t('field.name')
                        }}</Label>
                        <Input
                            id="member-new-name"
                            name="name"
                            type="text"
                            required
                            maxlength="60"
                            autocomplete="off"
                            :default-value="selected.name"
                        />
                        <InputError :message="errors.name" />
                    </div>
                    <DialogFooter class="gap-2">
                        <DialogClose as-child>
                            <Button type="button" variant="secondary">
                                {{ t('common.cancel') }}
                            </Button>
                        </DialogClose>
                        <Button
                            type="submit"
                            :disabled="processing"
                            data-test="confirm-rename-member-button"
                        >
                            {{ t('common.save') }}
                        </Button>
                    </DialogFooter>
                </Form>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="isRemoveOpen">
            <DialogContent v-if="selected">
                <Form
                    v-bind="destroy.form(selected.id)"
                    :options="{ preserveScroll: true }"
                    @success="isRemoveOpen = false"
                    class="space-y-6"
                    v-slot="{ processing }"
                >
                    <DialogHeader class="space-y-3">
                        <DialogTitle>{{
                            t('member.remove_title', { name: selected.name })
                        }}</DialogTitle>
                        <DialogDescription>
                            {{
                                selected.hasAccount
                                    ? t('member.remove_text')
                                    : t('member.remove_text_no_account')
                            }}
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
