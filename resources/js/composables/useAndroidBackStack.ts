import { showToast } from '@/Components/Kira/toast';
import { onBeforeUnmount, onMounted, onUnmounted, watch } from 'vue';

declare global {
    interface Window {
        /** Called by the Android shell. Returns false when the app should close. */
        __handleKiraBack?: () => boolean;
    }
}

const EXIT_WINDOW_MS = 2000;

interface Layer {
    id: number;
    close: () => void;
    /** Whether the Escape key may close it too. */
    dismissible: boolean;
}

const layers: Layer[] = [];
let lastLayerId = 0;
let exitArmedUntil = 0;

const pushEntry = () =>
    window.history.pushState({ kiraDepth: layers.length }, '');

/** Close the topmost layer. At the root, ask for a second press before exiting. */
export const handleBack = (): boolean => {
    const top = layers[layers.length - 1];

    if (top) {
        top.close();

        return true;
    }

    if (Date.now() < exitArmedUntil) {
        return false;
    }

    exitArmedUntil = Date.now() + EXIT_WINDOW_MS;
    showToast('Press back again to exit Kira', 'status', EXIT_WINDOW_MS);

    return true;
};

/** Register something that Back should dismiss while `isOpen` is true. */
export const useBackLayer = (
    isOpen: () => boolean,
    close: () => void,
    dismissible = true,
): void => {
    const id = ++lastLayerId;

    const remove = () => {
        const index = layers.findIndex((layer) => layer.id === id);

        if (index >= 0) {
            layers.splice(index, 1);
        }
    };

    watch(
        isOpen,
        (open) => {
            remove();

            if (open) {
                layers.push({ id, close, dismissible });
                exitArmedUntil = 0;
                pushEntry();
            }
        },
        { immediate: true },
    );

    onBeforeUnmount(remove);
};

let scrollLocks = 0;

/** Stop the page scrolling behind an overlay; safe to nest. */
export const useScrollLock = (): void => {
    onMounted(() => {
        scrollLocks += 1;
        document.body.style.overflow = 'hidden';
    });

    onUnmounted(() => {
        scrollLocks -= 1;

        if (scrollLocks === 0) {
            document.body.style.overflow = '';
        }
    });
};

/** Wire the browser history, the Android shell and the keyboard to the stack. */
export const useAndroidBackStack = (): void => {
    let rearm: number | undefined;

    const onPopState = (event: PopStateEvent) => {
        // Inertia would otherwise restore the page stored in that history entry,
        // putting stale balances back on screen.
        event.stopImmediatePropagation();
        window.clearTimeout(rearm);

        const wasAtRoot = layers.length === 0;

        if (!handleBack()) {
            return;
        }

        if (wasAtRoot) {
            // Leave the guard off so a second press can leave the page.
            rearm = window.setTimeout(pushEntry, EXIT_WINDOW_MS);
        } else {
            pushEntry();
        }
    };

    const onAndroidBack = (event: Event) => {
        if (handleBack()) {
            event.preventDefault();
        }
    };

    const onKeydown = (event: KeyboardEvent) => {
        const top = layers[layers.length - 1];

        if (event.key === 'Escape' && top?.dismissible) {
            top.close();
        }
    };

    onMounted(() => {
        window.__handleKiraBack = handleBack;
        // Capture phase runs before Inertia's own popstate listener.
        window.addEventListener('popstate', onPopState, true);
        window.addEventListener('kira:android-back', onAndroidBack);
        window.addEventListener('keydown', onKeydown);
        pushEntry();
    });

    onUnmounted(() => {
        window.clearTimeout(rearm);
        delete window.__handleKiraBack;
        window.removeEventListener('popstate', onPopState, true);
        window.removeEventListener('kira:android-back', onAndroidBack);
        window.removeEventListener('keydown', onKeydown);
    });
};
