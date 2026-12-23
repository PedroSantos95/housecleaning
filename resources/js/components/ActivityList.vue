<script setup lang="ts">
import Heading from '@/components/Heading.vue';
import TaskRow from '@/components/TaskRow.vue';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { getInitials } from '@/composables/useInitials';
import { t } from '@/lib/i18n';
import { memberColorClasses } from '@/lib/memberColors';
import { describeActivity } from '@/lib/tasks';
import type { ActivityRecord } from '@/types';

/** What the household did lately, newest first. */
defineProps<{ records: ActivityRecord[] }>();
</script>

<template>
    <section class="space-y-2" data-test="activity">
        <Heading variant="small" :title="t('activity.title')" />
        <p v-if="records.length === 0" class="text-sm text-muted-foreground">
            {{ t('activity.empty') }}
        </p>
        <ul v-else class="divide-y rounded-lg border">
            <TaskRow
                v-for="record in records"
                :key="record.id"
                :task="record"
                :detail="describeActivity(record)"
            >
                <!-- The row already has the name. -->
                <Avatar class="mr-1.5 size-8" aria-hidden="true">
                    <AvatarFallback
                        class="text-xs"
                        :class="memberColorClasses[record.member_color]"
                    >
                        {{
                            record.member_emoji ??
                            getInitials(record.member_name)
                        }}
                    </AvatarFallback>
                </Avatar>
            </TaskRow>
        </ul>
    </section>
</template>
