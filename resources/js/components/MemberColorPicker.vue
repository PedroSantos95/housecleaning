<script setup lang="ts">
import { Check } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { getInitials } from '@/composables/useInitials';
import { t } from '@/lib/i18n';
import {
    memberColorClasses,
    memberColorLabels,
    memberColors,
} from '@/lib/memberColors';
import type { Member, MemberColor } from '@/types';

/**
 * The palette, for a form. A colour of another member shows who has it and
 * cannot be chosen.
 */
const props = defineProps<{
    member: Member;
    /** The active members of the household. */
    members: Member[];
}>();

const chosen = ref<MemberColor>(props.member.color);
const owners = computed(
    () =>
        new Map(
            props.members
                .filter(({ id }) => id !== props.member.id)
                .map((other) => [other.color, other]),
        ),
);

// Someone else took the colour while the form was open. A disabled choice is
// not sent, so saving again would leave it out without saying so.
watch(owners, () => {
    if (owners.value.has(chosen.value)) {
        chosen.value = props.member.color;
    }
});

function describe(color: MemberColor): string {
    const owner = owners.value.get(color);
    const label = t(memberColorLabels[color]);

    return owner
        ? t('member.color_option_taken', { color: label, name: owner.name })
        : label;
}
</script>

<template>
    <div class="grid grid-cols-5 gap-x-1 gap-y-2">
        <label
            v-for="color in memberColors"
            :key="color"
            class="flex min-w-0 flex-col items-center gap-1 rounded-md py-1 text-xs has-focus-visible:ring-[3px] has-focus-visible:ring-ring/50"
            :class="
                owners.has(color)
                    ? 'cursor-not-allowed text-muted-foreground'
                    : 'cursor-pointer'
            "
            :title="describe(color)"
            data-test="color-option"
        >
            <input
                v-model="chosen"
                type="radio"
                name="color"
                class="sr-only"
                :value="color"
                :disabled="owners.has(color)"
                :aria-label="describe(color)"
            />
            <span
                class="flex size-10 items-center justify-center rounded-full text-sm"
                :class="[
                    memberColorClasses[color],
                    {
                        'opacity-40': owners.has(color),
                        'ring-2 ring-foreground ring-offset-2 ring-offset-background':
                            chosen === color,
                    },
                ]"
                aria-hidden="true"
            >
                <Check v-if="chosen === color" class="size-5" />
                <template v-else-if="owners.has(color)">{{
                    owners.get(color)?.emoji ??
                    getInitials(owners.get(color)?.name)
                }}</template>
            </span>
            <span
                class="max-w-full truncate"
                :class="{ 'line-through': owners.has(color) }"
                aria-hidden="true"
                >{{ t(memberColorLabels[color]) }}</span
            >
        </label>
    </div>
</template>
