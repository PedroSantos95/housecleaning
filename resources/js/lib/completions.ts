import { router } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import { t } from '@/lib/i18n';
import { destroy } from '@/routes/completion';

let last = Promise.resolve();

/**
 * Send requests that add or remove records one at a time, wherever they come
 * from. The answers share one session, so two at once would lose a
 * confirmation. `send` calls `finished` when its request ends.
 */
export function enqueue(send: (finished: () => void) => void): void {
    last = last.then(() => new Promise<void>(send));
}

/** Take back a record. Doing it twice is harmless, so it can be retried. */
export function removeCompletion(
    id: number,
    callbacks: { onSuccess?: () => void; onFinish?: () => void } = {},
): void {
    enqueue((finished) =>
        router.delete(destroy(id).url, {
            preserveScroll: true,
            // So that opening another page does not cancel this request.
            async: true,
            onSuccess: () => callbacks.onSuccess?.(),
            onError: (errors) => {
                toast.error(Object.values(errors)[0] ?? t('common.error'));
            },
            onNetworkError: () => {
                toast.error(t('completion.remove_network_error'));

                return false;
            },
            onFinish: () => {
                callbacks.onFinish?.();
                finished();
            },
        }),
    );
}
