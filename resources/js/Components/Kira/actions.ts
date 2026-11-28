import {
    getNotificationCaptureStatus,
    openNotificationAccessSettings,
} from '@/native/notificationCapture';
import type { Account, AccountGroup, Commitment } from '@/types/kira';
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';

/** Id of the commitment being paid; one lock for every "pay" button. */
export const payingCommitmentId = ref<number | null>(null);

export const payCommitment = (commitment: Commitment): void => {
    if (payingCommitmentId.value !== null) {
        return;
    }

    payingCommitmentId.value = commitment.id;

    router.post(
        `/commitments/${commitment.id}/pay`,
        {},
        {
            preserveScroll: true,
            // Hold the lock briefly so a double tap cannot pay the same bill twice.
            onFinish: () =>
                window.setTimeout(
                    () => (payingCommitmentId.value = null),
                    1200,
                ),
        },
    );
};

export type CaptureStatus = 'checking' | 'enabled' | 'disabled' | 'unknown';

export const captureStatus = ref<CaptureStatus>('checking');

export const refreshCaptureStatus = async (): Promise<void> => {
    try {
        const result = await getNotificationCaptureStatus();
        captureStatus.value = result?.notification_access
            ? 'enabled'
            : 'disabled';
    } catch {
        captureStatus.value = 'unknown';
    }
};

export const openCaptureSettings = async (): Promise<string> => {
    try {
        await openNotificationAccessSettings();

        return 'Enable Kira in Notification access, then return to the app.';
    } catch {
        return 'Open Settings → Notifications → Device & app notifications → Kira, then allow notification access.';
    }
};

/**
 * Save the order of one stack. Every account is sent, spending first, so the two
 * groups never share positions.
 */
export const saveAccountOrder = (
    group: AccountGroup,
    ids: number[],
    accounts: Account[],
    onError: () => void,
): void => {
    const idsOf = (wanted: AccountGroup) =>
        wanted === group
            ? ids
            : accounts
                  .filter((account) => account.account_group === wanted)
                  .map((account) => account.id);

    router.post(
        '/accounts/reorder',
        { ids: [...idsOf('spending'), ...idsOf('savings')] },
        { preserveScroll: true, onError },
    );
};
