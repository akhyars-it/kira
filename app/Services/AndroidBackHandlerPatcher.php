<?php

namespace App\Services;

use RuntimeException;

/**
 * Teaches the NativePHP Android shell to offer Back presses to the web app before it
 * navigates or exits. The shell is generated, so this is re-applied on every build.
 */
class AndroidBackHandlerPatcher
{
    public const MARKER = 'KiraBackHandler';

    /**
     * The tail of NativePHP's own back callback.
     */
    private const STOCK_FALLBACK = '/^(?<indent>[ \t]*)val web = webRenderer\?\.webView\R[ \t]*if \(web\?\.canGoBack\(\) == true\) \{\R[ \t]*web\.goBack\(\)\R[ \t]*\} else \{\R[ \t]*finish\(\)\R[ \t]*\}\R/m';

    /**
     * @throws RuntimeException when the shell no longer contains the expected callback.
     */
    public function patch(string $mainActivity): string
    {
        if (str_contains($mainActivity, self::MARKER)) {
            return $mainActivity;
        }

        $patched = preg_replace_callback(
            self::STOCK_FALLBACK,
            fn (array $match) => $this->replacement($match['indent']),
            $mainActivity,
            1,
            $count,
        );

        if ($patched === null || $count !== 1) {
            throw new RuntimeException(
                'Could not find the NativePHP back callback in MainActivity.kt. Update AndroidBackHandlerPatcher.',
            );
        }

        return $patched;
    }

    private function replacement(string $indent): string
    {
        $kotlin = <<<'KOTLIN'
        // KiraBackHandler: the web app closes its own sheets and screens first.
        val web = webRenderer?.webView
        val fallback = {
            if (web?.canGoBack() == true) {
                web.goBack()
            } else {
                finish()
            }
        }
        if (web == null) {
            fallback()
            return@addCallback
        }
        web.evaluateJavascript(
            "(function(){return window.__handleKiraBack ? String(window.__handleKiraBack()) : 'absent';})()"
        ) { result ->
            when (result) {
                "\"true\"" -> Unit
                "\"false\"" -> finish()
                else -> fallback()
            }
        }

        KOTLIN;

        return preg_replace('/^(?=.)/m', $indent, $kotlin);
    }
}
