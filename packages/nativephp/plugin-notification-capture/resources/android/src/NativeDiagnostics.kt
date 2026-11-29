package com.nativephp.plugins.notification_capture

import android.content.Context
import android.util.Log
import org.json.JSONArray
import org.json.JSONObject
import java.text.SimpleDateFormat
import java.util.Date
import java.util.Locale
import java.util.UUID

/**
 * A short record of what the listener received and did with it, kept in
 * SharedPreferences so it survives even when PHP cannot start.
 *
 * Writing it must never get in the way of a capture, so every failure is only logged.
 */
object NativeDiagnostics {

    const val FILTERED_OUT = "filtered_out"
    const val GROUP_SUMMARY = "group_summary"
    const val DISPATCHED = "dispatched_to_php"

    private const val TAG = "KiraNativeDiag"
    private const val PREFERENCES = "kira_native_diag"
    private const val KEY = "entries"
    private const val LIMIT = 25
    private const val TITLE_LIMIT = 80
    private const val TEXT_LIMIT = 120

    // Six digits on their own: not part of a longer number or a decimal amount.
    private val SIX_DIGIT_CODE = Regex("(?<![\\d.,])\\d{6}(?![.,]?\\d)")
    private val CODE_WORDING = Regex("\\b(OTP|TAC|verification code|security code)\\b", RegexOption.IGNORE_CASE)
    private val ANY_CODE = Regex("(?<![\\d.,])\\d{4,8}(?![.,]?\\d)")

    /** Newest first. Returns the id used to update the entry's stage. */
    @Synchronized
    fun append(context: Context, packageName: String, title: String, text: String): String {
        val id = UUID.randomUUID().toString()

        safely {
            val hasCode = CODE_WORDING.containsMatchIn("$title $text")
            // Mask before cutting, so half a code can never be left at the end.
            fun clean(value: String, limit: Int): String {
                var masked = SIX_DIGIT_CODE.replace(value, "••••••")
                if (hasCode) {
                    masked = ANY_CODE.replace(masked, "••••")
                }
                return masked.take(limit)
            }

            val now = Date()
            val entry = JSONObject()
                .put("id", id)
                .put("date", SimpleDateFormat("yyyy-MM-dd", Locale.US).format(now))
                .put("time", SimpleDateFormat("HH:mm:ss", Locale.US).format(now))
                .put("package_name", packageName)
                .put("title", clean(title, TITLE_LIMIT))
                .put("text", clean(text, TEXT_LIMIT))
                .put("stage", FILTERED_OUT)

            val previous = load(context)
            val newest = previous.optJSONObject(0)
            // Progress and media notices repost the same words every second. Keeping
            // one copy stops them pushing everything else off the list.
            val repeats = newest != null &&
                listOf("package_name", "title", "text").all { newest.optString(it) == entry.optString(it) } &&
                newest.optString("stage") != DISPATCHED &&
                !newest.optString("stage").startsWith("bridge_error")

            val next = JSONArray().put(entry)
            for (index in (if (repeats) 1 else 0) until previous.length()) {
                if (next.length() >= LIMIT) {
                    break
                }
                next.put(previous.getJSONObject(index))
            }

            save(context, next)
        }

        return id
    }

    @Synchronized
    fun setStage(context: Context, id: String, stage: String) {
        safely {
            val entries = load(context)

            for (index in 0 until entries.length()) {
                val entry = entries.getJSONObject(index)

                if (entry.optString("id") == id) {
                    entry.put("stage", stage)
                    save(context, entries)
                    break
                }
            }
        }
    }

    @Synchronized
    fun all(context: Context): List<Map<String, Any>> {
        var result: List<Map<String, Any>> = emptyList()

        safely {
            val entries = load(context)

            result = (0 until entries.length()).map { index ->
                val entry = entries.getJSONObject(index)

                listOf("id", "date", "time", "package_name", "title", "text", "stage")
                    .associateWith { entry.optString(it) }
            }
        }

        return result
    }

    @Synchronized
    fun clear(context: Context) {
        safely {
            preferences(context).edit().remove(KEY).commit()
        }
    }

    private fun preferences(context: Context) =
        context.applicationContext.getSharedPreferences(PREFERENCES, Context.MODE_PRIVATE)

    private fun load(context: Context): JSONArray =
        JSONArray(preferences(context).getString(KEY, "[]"))

    // commit() rather than apply(): a native PHP crash must not lose the last entry.
    private fun save(context: Context, entries: JSONArray) {
        preferences(context).edit().putString(KEY, entries.toString()).commit()
    }

    private inline fun safely(block: () -> Unit) {
        try {
            block()
        } catch (t: Throwable) {
            Log.w(TAG, "Diagnostic log failed", t)
        }
    }
}
