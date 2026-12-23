import { usePage } from '@inertiajs/vue3';
import type { ComputedRef } from 'vue';
import { computed } from 'vue';
import type { Household } from '@/types';

/** The current household, for pages that only open with one. */
export function useHousehold(): ComputedRef<Household> {
    const page = usePage();

    return computed(() => {
        const { household } = page.props.auth;

        if (household === null) {
            throw new Error('This page needs a household.');
        }

        return household;
    });
}
