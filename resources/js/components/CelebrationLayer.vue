<script setup lang="ts">
import { computed } from 'vue';
import { playing } from '@/lib/celebrations';
import { memberColorClasses, memberColors } from '@/lib/memberColors';

/**
 * Shows what `celebrate()` gets, over the page. It takes no taps and no focus.
 * Only `transform` and `opacity` move, which keeps it smooth on a phone.
 */
const PIECES = 24;

// Around a circle, at three distances, so that it looks scattered.
const confetti = Array.from({ length: PIECES }, (_piece, index) => {
    const angle = (index / PIECES) * 2 * Math.PI;
    const distance = 6 + (index % 3) * 2.5;

    return {
        color: memberColorClasses[memberColors[index % memberColors.length]],
        style: {
            '--x': `${(Math.cos(angle) * distance).toFixed(2)}rem`,
            '--y': `${(Math.sin(angle) * distance).toFixed(2)}rem`,
            '--turn': `${180 + (index % 4) * 120}deg`,
        },
    };
});

// The message on the page already reads the points out loud.
const announcement = computed(
    () => playing.value.findLast(({ isBig }) => isBig)?.title ?? '',
);
</script>

<template>
    <div class="pointer-events-none fixed inset-0 z-50 overflow-hidden">
        <p class="sr-only" role="status">{{ announcement }}</p>
        <div
            v-for="celebration in playing"
            :key="celebration.id"
            class="absolute inset-x-4 flex justify-center"
            :class="celebration.isBig ? 'top-1/4' : 'top-1/2'"
            :style="{ '--duration': `${celebration.durationMs}ms` }"
            aria-hidden="true"
            data-test="celebration"
            :data-big="celebration.isBig"
        >
            <template v-if="celebration.isBig">
                <span
                    v-for="(piece, index) in confetti"
                    :key="index"
                    class="confetti absolute top-1/2 left-1/2 h-3 w-2 rounded-xs"
                    :class="piece.color"
                    :style="piece.style"
                />
            </template>
            <div
                class="relative flex max-w-full flex-col items-center text-center font-bold shadow-lg"
                :class="[
                    memberColorClasses[celebration.color],
                    celebration.isBig
                        ? 'big rounded-3xl px-8 py-5'
                        : 'small rounded-full px-6 py-2',
                ]"
            >
                <span
                    class="tabular-nums"
                    :class="celebration.isBig ? 'text-5xl' : 'text-3xl'"
                    data-test="celebration-highlight"
                    >{{ celebration.highlight }}</span
                >
                <span
                    v-if="celebration.title !== null"
                    class="max-w-full wrap-anywhere"
                    :class="celebration.isBig ? 'mt-1 text-xl' : 'text-sm'"
                    data-test="celebration-title"
                    >{{ celebration.title }}</span
                >
            </div>
        </div>
    </div>
</template>

<style scoped>
.small {
    animation: rise var(--duration) ease-out both;
}

.big {
    animation: pop var(--duration) ease-out both;
}

.confetti {
    animation: scatter var(--duration) cubic-bezier(0.1, 0.8, 0.3, 1) both;
}

@keyframes rise {
    0% {
        opacity: 0;
        transform: translateY(1rem) scale(0.5);
    }

    20% {
        opacity: 1;
        transform: translateY(0) scale(1.15);
    }

    35%,
    70% {
        opacity: 1;
        transform: translateY(0) scale(1);
    }

    100% {
        opacity: 0;
        transform: translateY(-3rem) scale(1);
    }
}

@keyframes pop {
    0% {
        opacity: 0;
        transform: scale(0.4) rotate(-6deg);
    }

    12% {
        opacity: 1;
        transform: scale(1.12) rotate(3deg);
    }

    20%,
    88% {
        opacity: 1;
        transform: none;
    }

    100% {
        opacity: 0;
        transform: scale(0.95);
    }
}

@keyframes scatter {
    0% {
        opacity: 1;
        transform: translate(-50%, -50%);
    }

    60% {
        opacity: 1;
    }

    100% {
        opacity: 0;
        transform: translate(
                calc(-50% + var(--x)),
                calc(-50% + var(--y) + 4rem)
            )
            rotate(var(--turn));
    }
}

/* The same information, standing still. */
@media (prefers-reduced-motion: reduce) {
    .small,
    .big {
        animation: none;
    }

    .confetti {
        display: none;
    }
}
</style>
