import { ref } from 'vue';

export interface ToastMessage {
    kind: 'status' | 'error';
    message: string;
}

export const toast = ref<ToastMessage | null>(null);

let timer: number | undefined;

export const dismissToast = (): void => {
    window.clearTimeout(timer);
    toast.value = null;
};

export const showToast = (
    message: string,
    kind: ToastMessage['kind'] = 'status',
    duration = 4000,
): void => {
    window.clearTimeout(timer);
    toast.value = { kind, message };
    timer = window.setTimeout(dismissToast, duration);
};
