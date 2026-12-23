<script setup lang="ts">
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

type Props = {
    className?: HTMLAttributes['class'];
};

defineProps<Props>();
</script>

<template>
    <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 24 24"
        aria-hidden="true"
        :class="className"
        v-bind="$attrs"
    >
        <path
            fill="currentColor"
            fill-rule="evenodd"
            clip-rule="evenodd"
            d="M11.3 2.3a1 1 0 0 1 1.4 0l9 8.6a1 1 0 0 1-.7 1.7h-1V20a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-7.4H3a1 1 0 0 1-.7-1.7l9-8.6Zm4.9 9.1a1 1 0 0 1 0 1.4l-4.5 4.5a1 1 0 0 1-1.4 0l-2.5-2.5a1 1 0 1 1 1.4-1.4l1.8 1.8 3.8-3.8a1 1 0 0 1 1.4 0Z"
        />
    </svg>
</template>
