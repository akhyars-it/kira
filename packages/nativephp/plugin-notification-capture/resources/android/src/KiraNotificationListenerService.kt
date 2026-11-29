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
        if (sbn == null || sbn.packageName == packageName || !isFinancialPackage(sbn.packageName)) {
            return
        }

        // Group summaries repeat their children, and ongoing notices are progress bars.
        val flags = sbn.notification.flags
        if (flags and (Notification.FLAG_GROUP_SUMMARY or Notification.FLAG_ONGOING_EVENT) != 0) {
            return
        }

        val extras = sbn.notification.extras ?: return
        fun read(key: String) = extras.getCharSequence(key)?.toString()?.trim().orEmpty()

        val title = read(Notification.EXTRA_TITLE)
        // The expanded text is the whole alert; the short text is often cut off.
        val body = read(Notification.EXTRA_BIG_TEXT)
            .ifBlank { read(Notification.EXTRA_TEXT) }
            .ifBlank { read(Notification.EXTRA_SUB_TEXT) }
        val combined = listOf(title, body)
            .filter { it.isNotEmpty() }
            .joinToString(" ")
            .trim()

        if (combined.isEmpty()) {
            return
        }

        val sourcePackage = sbn.packageName
        val postTime = sbn.postTime
        val appContext = applicationContext

        worker.execute {
            ingestViaArtisan(appContext, fitCommandBuffer(combined), sourcePackage, postTime)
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

    private fun ingestViaArtisan(context: Context, rawText: String, sourcePackage: String, postTime: Long) {
        val payload = Base64.encodeToString(rawText.toByteArray(Charsets.UTF_8), Base64.NO_WRAP)
        val command = "kira:ingest-notification $payload --package=\"$sourcePackage\" --post-time=\"$postTime\""

        // One retry. The post time makes a repeat harmless if the first attempt did record.
        for (attempt in 1..2) {
            try {
                val result = PHPBridge.runArtisan(context, command)

                // The command always answers with JSON; anything else means it did not run.
                if (result?.contains("\"status\"") == true) {
                    Log.i(TAG, "Ingest result: $result")
                    return
                }

                Log.w(TAG, "Ingest attempt $attempt did not run: ${result ?: "PHP unavailable"}")
            } catch (t: Throwable) {
                Log.e(TAG, "Ingest attempt $attempt failed", t)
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

    companion object {
        private const val TAG = "KiraNotificationListener"
        private const val MAX_TEXT_BYTES = 2400
        private const val RETRY_DELAY_MS = 1500L

        // Kept in step with MalaysianNotificationParserService::sourceForPackage().
        private val ALLOWED_PACKAGES = setOf(
            "my.com.tngdigital.ewallet",
            "com.maybank2u.life",
            "com.cimbmalaysia",
        )

        private val PACKAGE_KEYWORDS = listOf(
            "maybank", "tngdigital", "cimb", "gxbank", "pbebank", "rhbgroup", "hongleong",
            "ambank", "alliancebank", "rytbank", "myboost", "grabtaxi",
        )

        // Too short to match anywhere in a name, so they must start a segment.
        private val SEGMENT_PREFIXES = listOf("m2u", "hlb")

        private val SYSTEM_PREFIXES = listOf(
            "android.", "com.android.", "com.google.", "com.samsung.", "com.sec.",
            "com.miui.", "com.huawei.", "com.coloros.", "com.vivo.",
        )

        fun isFinancialPackage(name: String): Boolean {
            val lower = name.lowercase()

            if (lower in ALLOWED_PACKAGES) {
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
