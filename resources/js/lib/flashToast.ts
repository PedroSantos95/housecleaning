import { router } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import { celebrate } from '@/lib/celebrations';
import { removeCompletion } from '@/lib/completions';
import { t } from '@/lib/i18n';
import type { Celebration, FlashToast } from '@/types/ui';

/** How long a message that can be undone stays. */
const UNDO_MS = 8000;

export function initializeFlashToast(): void {
    router.on('flash', (event) => {
        const flash = (event as CustomEvent).detail?.flash;
        const data = flash?.toast as FlashToast | undefined;
        const celebration = flash?.celebration as Celebration | undefined;

        const badges = flash?.badges as Celebration | undefined;

        // The points come first. A badge waits while they are a big one.
        if (celebration) {
            celebrate(celebration);
        }

        if (badges) {
            celebrate(badges);
        }

        if (!data) {
            return;
        }

        const { undo } = data;

        toast[data.type](
            data.message,
            undo
                ? {
                      duration: UNDO_MS,
                      action: {
                          label: t('completion.undo'),
                          onClick: () => removeCompletion(undo),
                      },
                      actionButtonStyle: { height: '2.75rem' },
                  }
                : undefined,
        );
    });
}
