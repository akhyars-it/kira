package com.nativephp.plugins.notification_capture

import android.app.Notification
import android.content.Context
import android.service.notification.NotificationListenerService
import android.service.notification.StatusBarNotification
import android.util.Base64
import android.util.Log
import com.nativephp.mobile.bridge.PHPBridge
import java.util.concurrent.Executors

class KiraNotificationListenerService : NotificationListenerService() {

    private val worker = Executors.newSingleThreadExecutor()

    override fun onNotificationPosted(sbn: StatusBarNotification?) {
        if (sbn == null) {
            return
        }

        val appContext = applicationContext
        val extras = sbn.notification.extras
        fun read(key: String) = extras?.getCharSequence(key)?.toString()?.trim().orEmpty()

        val title = read(Notification.EXTRA_TITLE)
        // The expanded text is the whole alert; the short text is often cut off.
        val body = read(Notification.EXTRA_BIG_TEXT).ifBlank { read(Notification.EXTRA_TEXT) }
        // Samsung Wallet can name the card here. It follows the body as its own
        // sentence, so it never runs into a merchant's name.
        val subText = read(Notification.EXTRA_SUB_TEXT)
        val details = when {
            subText.isEmpty() || body.contains(subText) -> body
            body.isEmpty() -> subText
            body.last() in ".!?" -> "$body $subText"
            else -> "$body. $subText"
        }

        // Logged before any filtering, so a missed alert can still be traced.
        val diagnosticId = NativeDiagnostics.append(appContext, sbn.packageName, title, details)

        if (sbn.packageName == packageName || !isFinancialPackage(sbn.packageName)) {
            return
        }

        // Group summaries repeat their children, and ongoing notices are progress bars.
        val flags = sbn.notification.flags
        if (flags and Notification.FLAG_GROUP_SUMMARY != 0) {
            NativeDiagnostics.setStage(appContext, diagnosticId, NativeDiagnostics.GROUP_SUMMARY)
            return
        }

        if (flags and Notification.FLAG_ONGOING_EVENT != 0 || extras == null) {
            return
        }

        val combined = listOf(title, details)
            .filter { it.isNotEmpty() }
            .joinToString(" ")
            .trim()

        if (combined.isEmpty()) {
            return
        }

        val sourcePackage = sbn.packageName
        val postTime = sbn.postTime

        worker.execute {
            NativeDiagnostics.setStage(appContext, diagnosticId, NativeDiagnostics.DISPATCHED)

            try {
                ingestViaArtisan(appContext, fitCommandBuffer(combined), sourcePackage, postTime, diagnosticId)
            } catch (t: Throwable) {
                reportBridgeError(appContext, diagnosticId, describe(t), t)
            }
        }
    }

    /**
     * NativePHP builds the PHP call in a 4096-byte buffer, so very long text is cut
     * before it is encoded.
     */
    private fun fitCommandBuffer(text: String): String {
        var end = minOf(text.length, MAX_TEXT_BYTES)

        while (text.substring(0, end).toByteArray(Charsets.UTF_8).size > MAX_TEXT_BYTES) {
            end -= 50
        }

        return text.substring(0, end)
    }

    private fun ingestViaArtisan(
        context: Context,
        rawText: String,
        sourcePackage: String,
        postTime: Long,
        diagnosticId: String,
    ) {
        val payload = Base64.encodeToString(rawText.toByteArray(Charsets.UTF_8), Base64.NO_WRAP)
        val command = "kira:ingest-notification $payload --package=\"$sourcePackage\" --post-time=\"$postTime\""

        // One retry. The post time makes a repeat harmless if the first attempt did record.
        for (attempt in 1..2) {
            try {
                val result = PHPBridge.runArtisan(context, command)

                // The command always answers with JSON; anything else means it did not run.
                if (result?.contains("\"status\"") == true) {
                    Log.i(TAG, "Ingest result: $result")
                    // A successful retry clears the first attempt's error.
                    NativeDiagnostics.setStage(context, diagnosticId, NativeDiagnostics.DISPATCHED)
                    return
                }

                // PHP failures come back as text or null rather than as exceptions.
                val reason = result?.trim()?.ifEmpty { "empty output" } ?: "PHP runtime unavailable"
                reportBridgeError(context, diagnosticId, "attempt $attempt: $reason")
            } catch (t: Throwable) {
                reportBridgeError(context, diagnosticId, "attempt $attempt: ${describe(t)}", t)
            }

            if (attempt == 1) {
                try {
                    Thread.sleep(RETRY_DELAY_MS)
                } catch (interrupted: InterruptedException) {
                    Thread.currentThread().interrupt()
                    return
                }
            }
        }
    }

    private fun describe(t: Throwable) = "${t.javaClass.name}: ${t.message ?: "no message"}"

    private fun reportBridgeError(context: Context, diagnosticId: String, reason: String, cause: Throwable? = null) {
        Log.e(TAG, "Ingest failed, $reason", cause)
        NativeDiagnostics.setStage(context, diagnosticId, "bridge_error: ${reason.take(MAX_ERROR_LENGTH)}")
    }

    companion object {
        private const val TAG = "KiraNotificationListener"
        private const val MAX_TEXT_BYTES = 2400
        private const val RETRY_DELAY_MS = 1500L
        private const val MAX_ERROR_LENGTH = 300

        // Kept in step with MalaysianNotificationParserService::sourceForPackage().
        private val ALLOWED_PACKAGES = setOf(
            "my.com.tngdigital.ewallet",
            "com.maybank2u.life",
            "com.cimbmalaysia",
            "com.bankislam.bimbmobile",
            "com.samsung.android.spay",
        )

        private val PACKAGE_KEYWORDS = listOf(
            "maybank", "tngdigital", "cimb", "gxbank", "pbebank", "rhbgroup", "hongleong",
            "ambank", "alliancebank", "rytbank", "myboost", "grabtaxi", "bimb", "bankislam",
        )

        // Too short to match anywhere in a name, so they must start a segment.
        private val SEGMENT_PREFIXES = listOf("m2u", "hlb")

        private val SYSTEM_PREFIXES = listOf(
            "android.", "com.android.", "com.google.", "com.samsung.", "com.sec.",
            "com.miui.", "com.huawei.", "com.coloros.", "com.vivo.",
        )

        fun isFinancialPackage(name: String): Boolean {
            val lower = name.lowercase()

            // Checked before the system prefixes, which would exclude Samsung's wallet.
            if (lower in ALLOWED_PACKAGES || lower.contains("samsung.android.spay")) {
                return true
            }

            if (lower == "android" || SYSTEM_PREFIXES.any { lower.startsWith(it) } || lower.contains("launcher")) {
                return false
            }

            val segments = lower.split('.', '_')

            return PACKAGE_KEYWORDS.any { lower.contains(it) } ||
                segments.any { segment -> segment == "mae" || SEGMENT_PREFIXES.any { segment.startsWith(it) } }
        }
    }
}
