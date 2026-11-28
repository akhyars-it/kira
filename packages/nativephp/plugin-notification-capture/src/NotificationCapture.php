<?php

namespace Nativephp\NotificationCapture;

class NotificationCapture
{
    /**
     * Open Android notification listener access settings.
     */
    public function openNotificationAccessSettings(): mixed
    {
        if (function_exists('nativephp_call')) {
            $result = nativephp_call('NotificationCapture.OpenNotificationAccessSettings', '{}');

            if ($result) {
                $decoded = json_decode($result);

                return $decoded->data ?? null;
            }
        }

        return null;
    }

    /**
     * Get the current notification-access status.
     */
    public function getStatus(): ?object
    {
        if (function_exists('nativephp_call')) {
            $result = nativephp_call('NotificationCapture.GetStatus', '{}');

            if ($result) {
                $decoded = json_decode($result);

                return $decoded->data ?? null;
            }
        }

        return null;
    }

    /**
     * Manually ingest notification text via the native bridge.
     */
    public function ingest(string $rawText, ?string $package = null): mixed
    {
        if (function_exists('nativephp_call')) {
            $result = nativephp_call('NotificationCapture.Ingest', json_encode([
                'raw_text' => $rawText,
                'package' => $package,
            ]));

            if ($result) {
                $decoded = json_decode($result);

                return $decoded->data ?? null;
            }
        }

        return null;
    }
}
