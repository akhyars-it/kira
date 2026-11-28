<?php

namespace Tests\Feature\Kira;

use App\Services\AndroidBackHandlerPatcher;
use RuntimeException;
use Tests\TestCase;

class AndroidBackHandlerPatcherTest extends TestCase
{
    /**
     * The template NativePHP copies into a fresh Android project.
     */
    private function stockMainActivity(): string
    {
        return file_get_contents(base_path(
            'vendor/nativephp/mobile/resources/androidstudio/app/src/main/java/com/nativephp/mobile/ui/MainActivity.kt',
        ));
    }

    public function test_patched_shell_asks_the_web_app_before_finishing(): void
    {
        $patched = app(AndroidBackHandlerPatcher::class)->patch($this->stockMainActivity());

        $this->assertStringContainsString('window.__handleKiraBack', $patched);
        $this->assertStringContainsString('"\\"false\\"" -> finish()', $patched);
    }

    public function test_patching_twice_changes_nothing_more(): void
    {
        $patcher = app(AndroidBackHandlerPatcher::class);
        $once = $patcher->patch($this->stockMainActivity());

        $this->assertSame($once, $patcher->patch($once));
    }

    public function test_fails_loudly_when_the_back_callback_is_not_found(): void
    {
        $this->expectException(RuntimeException::class);

        app(AndroidBackHandlerPatcher::class)->patch('class MainActivity {}');
    }
}
