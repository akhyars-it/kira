<?php

namespace Nativephp\NotificationCapture;

use Illuminate\Support\ServiceProvider;
use Nativephp\NotificationCapture\Commands\CopyAssetsCommand;

class NotificationCaptureServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(NotificationCapture::class, function () {
            return new NotificationCapture;
        });
    }

    public function boot(): void
    {
        // Register plugin hook commands
        if ($this->app->runningInConsole()) {
            $this->commands([
                CopyAssetsCommand::class,
            ]);
        }
    }
}
