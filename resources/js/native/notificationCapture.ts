const baseUrl = '/_native/api/call'

async function bridgeCall(method: string, params: Record<string, unknown> = {}) {
  const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''

  const response = await fetch(baseUrl, {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
      'X-CSRF-TOKEN': csrf,
    },
    body: JSON.stringify({ method, params }),
  })

  const result = await response.json()

  if (result.status === 'error') {
    throw new Error(result.message || 'Native call failed')
  }

  const nativeResponse = result.data
  if (nativeResponse && nativeResponse.data !== undefined) {
    return nativeResponse.data
  }

  return nativeResponse
}

export async function openNotificationAccessSettings() {
  return bridgeCall('NotificationCapture.OpenNotificationAccessSettings')
}

export async function getNotificationCaptureStatus() {
  return bridgeCall('NotificationCapture.GetStatus')
}

export async function clearNativeDiagnostics() {
  return bridgeCall('NotificationCapture.ClearDiagnostics')
}
