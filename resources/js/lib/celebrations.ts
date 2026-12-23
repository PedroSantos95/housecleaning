import { shallowRef } from 'vue';
import type { Celebration } from '@/types/ui';

/** How long one stays. One for a task ends before 1.5 seconds. */
export const CELEBRATION_MS = 1200;
export const BIG_CELEBRATION_MS = 2500;

export type PlayingCelebration = Celebration & {
    id: number;
    durationMs: number;
};

/** What `CelebrationLayer.vue` shows now, oldest first. */
export const playing = shallowRef<PlayingCelebration[]>([]);

/** Big ones that wait for the one on the screen. */
const waiting: Celebration[] = [];

let lastId = 0;

/**
 * Celebrate something on whatever page is open. A small one does not wait for
 * the ones before or end them, so quick taps each get theirs. Big ones have a
 * text to read in the same place, so they play one after the other.
 */
export function celebrate(celebration: Celebration): void {
    if (celebration.isBig && playing.value.some(({ isBig }) => isBig)) {
        waiting.push(celebration);
    } else {
        play(celebration);
    }
}

function play(celebration: Celebration): void {
    const id = ++lastId;
    const durationMs = celebration.isBig ? BIG_CELEBRATION_MS : CELEBRATION_MS;

    playing.value = [...playing.value, { ...celebration, id, durationMs }];
    // A timer and not the end of the animation, which reduced motion removes.
    setTimeout(() => {
        playing.value = playing.value.filter((other) => other.id !== id);
        const next = celebration.isBig ? waiting.shift() : undefined;

        if (next) {
            play(next);
        }
    }, durationMs);
}
