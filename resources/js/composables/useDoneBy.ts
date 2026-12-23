import { usePage } from '@inertiajs/vue3';
import type { ComputedRef } from 'vue';
import { computed, ref } from 'vue';
import type { MemberChoice } from '@/types';

// Outside the function, so that it lasts from one task to the next and from
// Hoje to Tarefas. Opening the app again starts with the admin's own name.
const chosenId = ref<number | null>(null);

/**
 * The person the admin records for, or null when it is the admin. Someone who
 * is no longer in `members`, or was chosen by another account, does not count.
 */
export function useDoneBy(
    members: () => MemberChoice[],
): ComputedRef<MemberChoice | null> {
    const page = usePage();

    return computed(
        () =>
            members().find(
                (member) =>
                    member.id === chosenId.value &&
                    member.id !== page.props.auth.member?.id,
            ) ?? null,
    );
}

export function chooseDoneBy(id: number): void {
    chosenId.value = id;
}
