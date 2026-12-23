<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
} from '@/components/ui/select';
import { chooseDoneBy, useDoneBy } from '@/composables/useDoneBy';
import { t } from '@/lib/i18n';
import { memberColorClasses } from '@/lib/memberColors';
import type { MemberChoice } from '@/types';

/**
 * Who did the tasks that the admin marks on this page. It stays in view while
 * the list scrolls, because the choice lasts until it is changed. It shows
 * nothing when there is nobody else to choose.
 */
const props = defineProps<{ members: MemberChoice[] }>();

const page = usePage();
const doneBy = useDoneBy(() => props.members);
const ownId = computed(() => page.props.auth.member?.id);
const current = computed(
    () =>
        doneBy.value ??
        props.members.find((member) => member.id === ownId.value),
);

function nameOf(member: MemberChoice): string {
    return member.id === ownId.value
        ? `${member.name} ${t('member.you')}`
        : member.name;
}
</script>

<template>
    <div
        v-if="current && members.length > 1"
        class="sticky top-(--safe-top) z-20 -mx-4 flex items-center gap-3 border-b bg-background px-4 py-2"
        data-test="done-by"
    >
        <span id="done-by-label" class="shrink-0 text-sm font-medium">{{
            t('completion.who')
        }}</span>
        <Select
            :model-value="current.id"
            @update:model-value="(id) => chooseDoneBy(Number(id))"
        >
            <SelectTrigger
                class="min-w-0 flex-1 data-[size=default]:h-11"
                :class="{ 'border-primary ring-1 ring-primary': doneBy }"
                aria-labelledby="done-by-label done-by-name"
                data-test="done-by-trigger"
            >
                <span class="flex min-w-0 items-center gap-2">
                    <span
                        class="size-4 shrink-0 rounded-full"
                        :class="memberColorClasses[current.color]"
                        aria-hidden="true"
                    />
                    <span id="done-by-name" class="truncate">{{
                        nameOf(current)
                    }}</span>
                </span>
            </SelectTrigger>
            <SelectContent>
                <SelectItem
                    v-for="member in members"
                    :key="member.id"
                    :value="member.id"
                    class="min-h-11"
                    data-test="done-by-option"
                >
                    <span class="flex items-center gap-2">
                        <span
                            class="size-4 shrink-0 rounded-full"
                            :class="memberColorClasses[member.color]"
                            aria-hidden="true"
                        />
                        <span class="wrap-anywhere">{{ nameOf(member) }}</span>
                    </span>
                </SelectItem>
            </SelectContent>
        </Select>
    </div>
</template>
