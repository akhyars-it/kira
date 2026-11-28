/**
 * NotificationCapture Plugin for NativePHP Mobile
 */

const baseUrl = '/_native/api/call';

async function bridgeCall(method, params = {}) {
    const response = await fetch(baseUrl, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
        },
        body: JSON.stringify({ method, params }),
    });

    const result = await response.json();

    if (result.status === 'error') {
        throw new Error(result.message || 'Native call failed');
    }

    const nativeResponse = result.data;
    if (nativeResponse && nativeResponse.data !== undefined) {
        return nativeResponse.data;
    }

    return nativeResponse;
}

export async function openNotificationAccessSettings() {
    return bridgeCall('NotificationCapture.OpenNotificationAccessSettings');
}

export async function getStatus() {
    return bridgeCall('NotificationCapture.GetStatus');
}

export async function ingest(rawText, packageName = null) {
    return bridgeCall('NotificationCapture.Ingest', {
        raw_text: rawText,
        package: packageName,
    });
}

export const notificationCapture = {
    openNotificationAccessSettings,
    getStatus,
    ingest,
};

export default notificationCapture;
