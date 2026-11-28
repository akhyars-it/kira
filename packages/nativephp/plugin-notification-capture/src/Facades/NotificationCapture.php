<?php

namespace Nativephp\NotificationCapture\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static mixed openNotificationAccessSettings()
 * @method static object|null getStatus()
 * @method static mixed ingest(string $rawText, ?string $package = null)
 *
 * @see \Nativephp\NotificationCapture\NotificationCapture
 */
class NotificationCapture extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \Nativephp\NotificationCapture\NotificationCapture::class;
    }
}
