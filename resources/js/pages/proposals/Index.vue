<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Scale } from '@lucide/vue';
import { computed, ref } from 'vue';
import EmptyPage from '@/components/EmptyPage.vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { describeOutcome, formatPoints } from '@/lib/tasks';
import { proposals as index, tasks } from '@/routes';
import { accept, decline } from '@/routes/proposal';
import type { PointsProposal } from '@/types';

const props = defineProps<{
    /** Oldest first. */
    open: PointsProposal[];
    /** The latest ones that are no longer open. */
    decided: PointsProposal[];
    /** Only the admin. */
    canDecide: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: t('nav.tasks'), href: tasks() },
            { title: t('proposal.list_title'), href: index() },
        ],
    },
});

const description = computed(() =>
    props.canDecide
        ? t('proposal.list_description_admin')
        : t('proposal.list_description'),
);
// One decision at a time, because a second request would cancel the first.
const isDeciding = ref(false);

function decide(action: typeof accept | typeof decline, id: number): void {
    router.patch(
        action(id).url,
        {},
        {
            preserveScroll: true,
            onStart: () => (isDeciding.value = true),
            onFinish: () => (isDeciding.value = false),
        },
    );
}

function labelValues(proposal: PointsProposal) {
    return {
        points: formatPoints(proposal.points),
        name: proposal.task_name,
        member: proposal.member_name,
    };
}
</script>

<template>
    <Head :title="t('proposal.list_title')" />

    <EmptyPage
        v-if="open.length === 0 && decided.length === 0"
        :title="t('proposal.list_title')"
        :description="description"
        :empty-title="t('proposal.empty_title')"
        :empty-description="t('proposal.empty_text')"
        :icon="Scale"
    />

    <div v-else class="max-w-2xl space-y-8 px-4 py-6">
        <Heading
            class="mb-8!"
            :title="t('proposal.list_title')"
            :description="description"
        />

        <section class="space-y-3" data-test="open-proposals">
            <Heading variant="small" :title="t('proposal.open')" />
            <p v-if="open.length === 0" class="text-sm text-muted-foreground">
                {{ t('proposal.open_empty') }}
            </p>
            <ul v-else class="divide-y rounded-lg border">
                <li
                    v-for="proposal in open"
                    :key="proposal.id"
                    class="space-y-3 p-3"
                    data-test="proposal"
                >
                    <div class="flex gap-2 text-sm">
                        <span
                            class="w-7 shrink-0 text-center text-xl"
                            aria-hidden="true"
                            >{{ proposal.task_emoji ?? '•' }}</span
                        >
                        <div class="min-w-0 flex-1 space-y-0.5">
                            <p class="font-medium wrap-anywhere">
                                {{ proposal.task_name }}
                            </p>
                            <p class="tabular-nums">
                                {{
                                    t('proposal.change', {
                                        from: proposal.task_points,
                                        to: formatPoints(proposal.points),
                                    })
                                }}
                            </p>
                            <p v-if="proposal.reason" class="wrap-anywhere">
                                «{{ proposal.reason }}»
                            </p>
                            <p
                                class="text-xs wrap-anywhere text-muted-foreground"
                            >
                                {{
                                    t('proposal.by', {
                                        name: proposal.member_name,
                                    })
                                }}
                            </p>
                        </div>
                    </div>
                    <div v-if="canDecide" class="grid grid-cols-2 gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            class="h-11"
                            :disabled="isDeciding"
                            :aria-label="
                                t(
                                    'proposal.decline_label',
                                    labelValues(proposal),
                                )
                            "
                            data-test="decline-proposal-button"
                            @click="decide(decline, proposal.id)"
                        >
                            {{ t('proposal.decline') }}
                        </Button>
                        <Button
                            type="button"
                            class="h-11"
                            :disabled="isDeciding"
                            :aria-label="
                                t(
                                    'proposal.accept_label',
                                    labelValues(proposal),
                                )
                            "
                            data-test="accept-proposal-button"
                            @click="decide(accept, proposal.id)"
                        >
                            {{ t('proposal.accept') }}
                        </Button>
                    </div>
                </li>
            </ul>
        </section>

        <section
            v-if="decided.length > 0"
            class="space-y-3"
            data-test="decided-proposals"
        >
            <Heading variant="small" :title="t('proposal.decided')" />
            <ul class="divide-y rounded-lg border">
                <li
                    v-for="proposal in decided"
                    :key="proposal.id"
                    class="flex gap-2 p-3 text-sm"
                    data-test="proposal"
                >
                    <span
                        class="w-7 shrink-0 text-center text-xl"
                        aria-hidden="true"
                        >{{ proposal.task_emoji ?? '•' }}</span
                    >
                    <div class="min-w-0 flex-1 space-y-0.5">
                        <p class="font-medium wrap-anywhere">
                            {{ proposal.task_name }}
                        </p>
                        <p class="tabular-nums">
                            {{ formatPoints(proposal.points) }}
                        </p>
                        <p v-if="proposal.reason" class="wrap-anywhere">
                            «{{ proposal.reason }}»
                        </p>
                        <p class="text-xs wrap-anywhere text-muted-foreground">
                            {{
                                t('proposal.by', { name: proposal.member_name })
                            }}
                        </p>
                        <p class="font-medium" data-test="outcome">
                            {{ describeOutcome(proposal) }}
                        </p>
                    </div>
                </li>
            </ul>
        </section>
    </div>
</template>
