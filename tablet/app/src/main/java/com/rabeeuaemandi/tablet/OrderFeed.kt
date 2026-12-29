package com.rabeeuaemandi.tablet

import android.webkit.CookieManager
import org.json.JSONObject
import java.net.HttpURLConnection
import java.net.URL

/** One new order as the notification shows it. */
data class NewOrder(val number: String, val summary: String)

sealed interface PollResult {
    /** [total] can be larger than the list: the site sends the five oldest new orders. */
    data class Orders(val total: Int, val orders: List<NewOrder>) : PollResult
    data object SignedOut : PollResult
    data object Offline : PollResult
}

/** Asks the admin panel for new orders, with the same sign-in as the page inside the app. */
object OrderFeed {
    fun poll(userAgent: String, currency: String): PollResult {
        val cookies = CookieManager.getInstance()
        val url = BuildConfig.BASE_URL + "/admin/poll"
        val cookie = cookies.getCookie(url) ?: return PollResult.SignedOut
        var conn: HttpURLConnection? = null
        try {
            conn = (URL(url).openConnection() as HttpURLConnection).apply {
                connectTimeout = 10_000
                readTimeout = 15_000
                instanceFollowRedirects = false
                useCaches = false
                setRequestProperty("Accept", "application/json")
                setRequestProperty("Cookie", cookie)
                setRequestProperty("User-Agent", userAgent)
            }
            val code = conn.responseCode
            // the "remember me" sign-in may open a fresh session: the page has to share it
            conn.headerFields.filterKeys { it.equals("Set-Cookie", true) }.values.flatten()
                .forEach { cookies.setCookie(BuildConfig.BASE_URL, it) }
            if (code == 401 || code in 300..399) return PollResult.SignedOut
            if (code != 200) return PollResult.Offline
            val json = JSONObject(conn.inputStream.bufferedReader().use { it.readText() })
            val list = json.getJSONArray("orders")
            return PollResult.Orders(json.getInt("new"), (0 until list.length()).map { i ->
                val o = list.getJSONObject(i)
                val items = o.getJSONArray("items")
                NewOrder(
                    o.getString("number"),
                    listOf(o.getString("branch"), o.getString("fulfillment"), o.getString("total") + " " + currency).joinToString(" · ") +
                        "\n" + (0 until items.length()).joinToString("\n") { items.getString(it) },
                )
            })
        } catch (e: Exception) {
            return PollResult.Offline
        } finally {
            conn?.disconnect()
        }
    }
}
