<?php

namespace App\Console\Commands;

use App\Services\AndroidBackHandlerPatcher;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Native\Mobile\Concerns\PlatformFileOperations;
use Native\Mobile\Concerns\RunsAndroid;
use RuntimeException;
use Symfony\Component\Process\Process as SymfonyProcess;

class BuildAndroidDebugCommand extends Command
{
    use PlatformFileOperations;
    use RunsAndroid;

    /**
     * @var string
     */
    protected $signature = 'kira:build-android-debug {--fresh : Force a full rebuild}';

    /**
     * @var string
     */
    protected $description = 'Prepare NativePHP Android project and assemble a debug APK without requiring a connected device';

    protected string $buildType = 'debug';

    public function handle(): int
    {
        // Prefer env so prepareAndroidBuild()/updateAppId() never fall back to com.nativephp.mobile.
        $appId = (string) (env('NATIVEPHP_APP_ID') ?: config('nativephp.app_id') ?: 'com.amirul.kira');
        $versionName = (string) (env('NATIVEPHP_APP_VERSION') ?: config('nativephp.version') ?: '2.6.4');
        $versionCode = (int) (env('NATIVEPHP_APP_VERSION_CODE') ?: config('nativephp.version_code') ?: 14);
        $minSdk = (int) (env('NATIVEPHP_ANDROID_MIN_SDK') ?: config('nativephp.android.min_sdk') ?: 29);

        config([
            'nativephp.app_id' => $appId,
            'nativephp.version' => $versionName,
            'nativephp.version_code' => $versionCode,
            'nativephp.android.min_sdk' => $minSdk,
        ]);

        if ($appId === '' || $appId === 'com.nativephp.mobile') {
            $this->error('NATIVEPHP_APP_ID must be set to a unique id (expected com.amirul.kira).');

            return self::FAILURE;
        }

        // S20 FE launched on API 29; NativePHP plugins require at least 29.
        if ($minSdk < 29 || $minSdk > 33) {
            $this->error("NATIVEPHP_ANDROID_MIN_SDK is {$minSdk}; use 29–33 for Galaxy S20 FE (29 recommended).");

            return self::FAILURE;
        }

        $this->androidLogPath = base_path('nativephp/android-build.log');
        @file_put_contents($this->androidLogPath, '');

        $this->components->info('Preparing Android debug APK (no device required)');
        $this->components->warn('Note: `native:build` is iOS-only in NativePHP Mobile v4; this assembles the Android debug APK equivalent of `native:run android --build=debug`.');
        $this->components->twoColumnDetail('NATIVEPHP_APP_ID', $appId);

        $fresh = (bool) $this->option('fresh');

        // Inject applicationId before prepare so NativePHP's updateAppId() writes com.amirul.kira.
        $this->applyExplicitAndroidDefaults($appId, $versionName, $versionCode, $minSdk);

        $this->prepareAndroidBuild(cleanCache: $fresh, excludeDevDependencies: false, reuseUnchanged: ! $fresh);

        // Re-assert after prepare in case templates reset placeholders.
        $this->applyExplicitAndroidDefaults($appId, $versionName, $versionCode, $minSdk);

        if (! $this->compileAndroidPlugins()) {
            $this->error('Android plugin compilation failed. See '.$this->androidLogPath);

            return self::FAILURE;
        }

        $this->dedupeNotificationListenerService();

        if (! $this->applyAndroidBackHandler()) {
            return self::FAILURE;
        }

        $androidPath = base_path('nativephp/android');
        $process = SymfonyProcess::fromShellCommandline('./gradlew assembleDebug', $androidPath);
        $process->setTimeout(null);
        $process->run(function (string $type, string $output): void {
            $this->output->write($output);
            file_put_contents($this->androidLogPath, $output, FILE_APPEND);
        });

        if (! $process->isSuccessful()) {
            $this->error('Gradle assembleDebug failed. See '.$this->androidLogPath);

            return self::FAILURE;
        }

        $apk = base_path('nativephp/android/app/build/outputs/apk/debug/app-debug.apk');

        if (! is_file($apk)) {
            $this->error('APK not found at expected path: '.$apk);

            return self::FAILURE;
        }

        $this->components->twoColumnDetail('APK', $apk);
        $this->components->twoColumnDetail('Size', round(filesize($apk) / 1024 / 1024, 2).' MB');
        $this->components->twoColumnDetail('applicationId', $appId);
        $this->components->twoColumnDetail('versionName', $versionName);
        $this->components->twoColumnDetail('SHA-256', hash_file('sha256', $apk));
        $this->newLine();
        $this->info('Sideload with: adb install -r '.$apk);

        return self::SUCCESS;
    }

    protected function applyExplicitAndroidDefaults(
        string $appId,
        string $versionName,
        int $versionCode,
        int $minSdk,
    ): void {
        $gradlePath = base_path('nativephp/android/app/build.gradle.kts');

        if (! File::exists($gradlePath)) {
            $this->error('Missing '.$gradlePath);

            return;
        }

        $contents = File::get($gradlePath);

        $contents = preg_replace(
            '/applicationId\s*=\s*".*?"/',
            'applicationId = "'.$appId.'"',
            $contents,
        ) ?? $contents;

        $contents = preg_replace(
            '/versionName\s*=\s*".*?"/',
            'versionName = "'.$versionName.'"',
            $contents,
        ) ?? $contents;

        $contents = preg_replace(
            '/versionCode\s*=\s*\d+/',
            'versionCode = '.$versionCode,
            $contents,
        ) ?? $contents;

        $contents = preg_replace(
            '/minSdk\s*=\s*\d+/',
            'minSdk = '.$minSdk,
            $contents,
        ) ?? $contents;

        if (! str_contains($contents, 'abiFilters.add("arm64-v8a")')) {
            $contents = preg_replace(
                '/ndk\s*\{\s*/',
                "ndk {\n            abiFilters.add(\"arm64-v8a\")\n            ",
                $contents,
                1,
            ) ?? $contents;
        }

        File::put($gradlePath, $contents);

        $this->logToFile("Applied explicit Android defaults: applicationId={$appId}, versionName={$versionName}, versionCode={$versionCode}, minSdk={$minSdk}, abiFilters=arm64-v8a");
        $this->components->twoColumnDetail('Gradle applicationId', $appId);
        $this->components->twoColumnDetail('Gradle versionName', $versionName);
        $this->components->twoColumnDetail('Gradle minSdk', (string) $minSdk);
    }

    protected function applyAndroidBackHandler(): bool
    {
        $path = base_path('nativephp/android/app/src/main/java/com/nativephp/mobile/ui/MainActivity.kt');

        if (! File::exists($path)) {
            $this->error('Missing '.$path);

            return false;
        }

        try {
            File::put($path, app(AndroidBackHandlerPatcher::class)->patch(File::get($path)));
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return false;
        }

        $this->logToFile('Applied the Kira Android back handler to MainActivity.kt');
        $this->components->twoColumnDetail('Android back handler', 'applied');

        return true;
    }

    protected function dedupeNotificationListenerService(): void
    {
        $manifestPath = base_path('nativephp/android/app/src/main/AndroidManifest.xml');

        if (! File::exists($manifestPath)) {
            return;
        }

        $contents = File::get($manifestPath);
        $serviceName = 'com.nativephp.plugins.notification_capture.KiraNotificationListenerService';

        $pattern = '/<service\b[^>]*android:name="'.preg_quote($serviceName, '/').'"[\s\S]*?<\/service>/';

        if (! preg_match_all($pattern, $contents, $matches)) {
            return;
        }

        if (count($matches[0]) <= 1) {
            return;
        }

        $first = $matches[0][0];
        $contents = preg_replace($pattern, '', $contents) ?? $contents;
        $contents = preg_replace(
            '/(<!-- NativePHP Plugin Components -->)/',
            "$1\n        {$first}",
            $contents,
            1,
        ) ?? $contents;

        File::put($manifestPath, $contents);
        $this->logToFile('Removed duplicate KiraNotificationListenerService declarations from AndroidManifest.xml');
        $this->warn('Removed duplicate KiraNotificationListenerService entries from the Android manifest.');
    }

    protected function watching(): bool
    {
        return false;
    }

    protected function shouldRunVite(): bool
    {
        return false;
    }
}
