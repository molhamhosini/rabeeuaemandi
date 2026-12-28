package com.rabeeuaemandi.tablet

import android.annotation.SuppressLint
import android.app.Notification
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.app.Service
import android.content.Context
import android.content.Intent
import android.content.pm.ServiceInfo
import android.media.AudioAttributes
import android.media.AudioManager
import android.media.MediaPlayer
import android.net.wifi.WifiManager
import android.os.Build
import android.os.Handler
import android.os.HandlerThread
import android.os.IBinder
import android.os.Looper
import android.os.PowerManager
import android.os.SystemClock
import android.webkit.WebSettings

/**
 * Runs all day: asks the site for new orders every few seconds, also with the screen off or another
 * app open, and rings until every new order is accepted, rejected or put off.
 */
class OrderService : Service() {
    companion object {
        private const val POLL_MS = 10_000L
        private const val LATER_MS = 2 * 60_000L
        private const val OFFLINE_ALERT_MS = 2 * 60_000L
        private const val STATUS_ID = 1
        private const val ORDER_ID = 2
        private const val PROBLEM_ID = 3
        private const val CH_STATUS = "status"
        private const val CH_ORDERS = "orders"
        private const val CH_PROBLEMS = "problems"
        const val ACTION_POLL = "poll"
        const val ACTION_LATER = "later"
        const val ACTION_TEST = "test"
        const val EXTRA_NUMBER = "number"

        /** Set by the visible activity: told when the site can be reached again. */
        @Volatile var onReconnected: (() -> Unit)? = null

        fun start(context: Context, action: String = ACTION_POLL, number: String? = null) {
            val i = Intent(context, OrderService::class.java).setAction(action).putExtra(EXTRA_NUMBER, number)
            if (Build.VERSION.SDK_INT >= 26) context.startForegroundService(i) else context.startService(i)
        }
    }

    private val main = Handler(Looper.getMainLooper())
    private lateinit var thread: HandlerThread
    private lateinit var worker: Handler
    private lateinit var notes: NotificationManager
    private lateinit var userAgent: String
    private lateinit var wake: PowerManager.WakeLock
    private lateinit var wifi: WifiManager.WifiLock

    private var player: MediaPlayer? = null
    private val quietUntil = HashMap<String, Long>() // order number -> stays quiet until then
    private var last: PollResult.Orders? = null
    private var announced = emptySet<String>()
    private var failingSince = 0L
    private var wasSignedIn = false
    private var problemShown = false
    private var status = 0

    private val tick = object : Runnable {
        override fun run() {
            worker.removeCallbacks(this)
            val r = OrderFeed.poll(userAgent, getString(R.string.aed))
            main.post { handle(r) }
            worker.postDelayed(this, POLL_MS)
        }
    }

    override fun onBind(intent: Intent?): IBinder? = null

    @SuppressLint("WakelockTimeout") // held on purpose: the tablet has to hear orders all day
    override fun onCreate() {
        super.onCreate()
        notes = getSystemService(NotificationManager::class.java)
        channels()
        setStatus(R.string.st_starting)
        userAgent = WebSettings.getDefaultUserAgent(this)
        wake = getSystemService(PowerManager::class.java).newWakeLock(PowerManager.PARTIAL_WAKE_LOCK, "rabee:orders").apply { acquire() }
        @Suppress("DEPRECATION")
        wifi = (applicationContext.getSystemService(Context.WIFI_SERVICE) as WifiManager)
            .createWifiLock(WifiManager.WIFI_MODE_FULL_HIGH_PERF, "rabee:orders").apply { acquire() }
        thread = HandlerThread("orders").apply { start() }
        worker = Handler(thread.looper)
        worker.post(tick)
    }

    override fun onStartCommand(intent: Intent?, flags: Int, startId: Int): Int {
        // every startForegroundService call has to be answered, also when already running
        foreground(statusNotification())
        when (intent?.action) {
            ACTION_LATER -> {
                val until = SystemClock.elapsedRealtime() + LATER_MS
                val n = intent.getStringExtra(EXTRA_NUMBER)
                if (n != null) quietUntil[n] = until else last?.orders?.forEach { quietUntil[it.number] = until }
                last?.let { handle(it) }
            }
            ACTION_TEST -> testSound()
            ACTION_POLL -> worker.post(tick)
        }
        return START_STICKY
    }

    override fun onDestroy() {
        worker.removeCallbacksAndMessages(null)
        thread.quitSafely()
        main.removeCallbacksAndMessages(null)
        stopRing()
        wake.release()
        wifi.release()
        super.onDestroy()
    }

    private fun handle(r: PollResult) {
        when (r) {
            is PollResult.Orders -> {
                val back = failingSince != 0L
                failingSince = 0L
                wasSignedIn = true
                clearProblem()
                setStatus(R.string.st_ok)
                last = r
                orders(r)
                if (back) onReconnected?.invoke()
            }
            PollResult.SignedOut -> {
                failingSince = 0L
                quiet()
                setStatus(R.string.st_signed_out)
                if (wasSignedIn) problem(R.string.st_signed_out, R.string.signed_out_text)
                wasSignedIn = false
            }
            PollResult.Offline -> {
                val now = SystemClock.elapsedRealtime()
                if (failingSince == 0L) failingSince = now
                setStatus(R.string.st_offline)
                if (now - failingSince >= OFFLINE_ALERT_MS && !problemShown) problem(R.string.offline_title, R.string.offline_text)
            }
        }
    }

    private fun orders(r: PollResult.Orders) {
        val now = SystemClock.elapsedRealtime()
        quietUntil.keys.retainAll(r.orders.map { it.number }.toSet())
        val due = r.orders.filter { (quietUntil[it.number] ?: 0L) <= now }
        if (due.isEmpty() && r.total <= r.orders.size) return quiet()

        val numbers = (due.map { it.number } + if (r.total > r.orders.size) listOf("+${r.total}") else emptyList()).toSet()
        if (!announced.containsAll(numbers)) {
            notes.notify(ORDER_ID, orderNotification(r, due))
        }
        announced = numbers
        startRing()
    }

    private fun quiet() {
        stopRing()
        announced = emptySet()
        notes.cancel(ORDER_ID)
    }

    // ---- sound: the alarm volume, so a tablet on silent still rings

    private fun startRing() {
        if (player != null) return
        val audio = getSystemService(AudioManager::class.java)
        if (audio.getStreamVolume(AudioManager.STREAM_ALARM) <= audio.getStreamMaxVolume(AudioManager.STREAM_ALARM) / 4) {
            try {
                audio.setStreamVolume(AudioManager.STREAM_ALARM, audio.getStreamMaxVolume(AudioManager.STREAM_ALARM) * 3 / 4, 0)
            } catch (e: SecurityException) { /* "do not disturb" does not let apps change it */ }
        }
        player = newPlayer()?.apply { isLooping = true; start() }
    }

    private fun stopRing() {
        player?.release()
        player = null
    }

    private fun testSound() {
        if (player != null) return
        startRing()
        player?.isLooping = false
        player?.setOnCompletionListener { stopRing() }
    }

    private fun newPlayer(): MediaPlayer? = MediaPlayer.create(
        this, R.raw.ring,
        AudioAttributes.Builder().setUsage(AudioAttributes.USAGE_ALARM).setContentType(AudioAttributes.CONTENT_TYPE_SONIFICATION).build(),
        getSystemService(AudioManager::class.java).generateAudioSessionId(),
    )

    // ---- notifications

    private fun channels() {
        if (Build.VERSION.SDK_INT < 26) return
        notes.createNotificationChannels(listOf(
            NotificationChannel(CH_STATUS, getString(R.string.ch_status), NotificationManager.IMPORTANCE_LOW),
            // the service plays the ring itself, so that it repeats until the order is answered
            NotificationChannel(CH_ORDERS, getString(R.string.ch_orders), NotificationManager.IMPORTANCE_HIGH).apply {
                setSound(null, null)
                enableVibration(true)
                lockscreenVisibility = Notification.VISIBILITY_PUBLIC
            },
            NotificationChannel(CH_PROBLEMS, getString(R.string.ch_problems), NotificationManager.IMPORTANCE_HIGH),
        ))
    }

    @Suppress("DEPRECATION")
    private fun builder(channel: String): Notification.Builder =
        (if (Build.VERSION.SDK_INT >= 26) Notification.Builder(this, channel)
        else Notification.Builder(this).setPriority(if (channel == CH_STATUS) Notification.PRIORITY_LOW else Notification.PRIORITY_MAX))
            .setSmallIcon(R.drawable.ic_bell).setColor(getColor(R.color.brand))

    private fun openBoard(order: Boolean): PendingIntent = PendingIntent.getActivity(
        this, if (order) 1 else 0,
        Intent(this, MainActivity::class.java).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK).putExtra(MainActivity.EXTRA_ORDER, order),
        PendingIntent.FLAG_IMMUTABLE or PendingIntent.FLAG_UPDATE_CURRENT,
    )

    @Suppress("DEPRECATION")
    private fun action(label: Int, action: String): Notification.Action = Notification.Action.Builder(
        R.drawable.ic_bell, getString(label),
        PendingIntent.getService(this, action.hashCode(), Intent(this, OrderService::class.java).setAction(action), PendingIntent.FLAG_IMMUTABLE),
    ).build()

    private fun statusNotification() = builder(CH_STATUS)
        .setContentTitle(getString(R.string.app_name)).setContentText(getString(status))
        .setOngoing(true).setShowWhen(false).setContentIntent(openBoard(false))
        .addAction(action(R.string.test_sound, ACTION_TEST))
        .build()

    private fun setStatus(text: Int) {
        if (status == text) return
        status = text
        foreground(statusNotification())
    }

    private fun foreground(n: Notification) {
        if (Build.VERSION.SDK_INT >= 34) startForeground(STATUS_ID, n, ServiceInfo.FOREGROUND_SERVICE_TYPE_SPECIAL_USE)
        else startForeground(STATUS_ID, n)
    }

    private fun orderNotification(r: PollResult.Orders, due: List<NewOrder>): Notification {
        val o = due.lastOrNull()
        val title = if (r.total == 1 && o != null) getString(R.string.new_order, "\u2066#${o.number}\u2069") else getString(R.string.new_orders, r.total)
        val open = openBoard(true)
        @Suppress("DEPRECATION")
        return builder(CH_ORDERS)
            .setContentTitle(title)
            .setContentText(o?.summary?.lineSequence()?.first().orEmpty())
            .setStyle(Notification.BigTextStyle().bigText(o?.summary.orEmpty()))
            .setCategory(Notification.CATEGORY_ALARM)
            .setVisibility(Notification.VISIBILITY_PUBLIC)
            .setOngoing(true)
            .setContentIntent(open)
            .setFullScreenIntent(open, true) // lights up the screen when it is off
            .addAction(Notification.Action.Builder(R.drawable.ic_bell, getString(R.string.open), open).build())
            .addAction(action(R.string.later, ACTION_LATER))
            .build()
    }

    private fun problem(title: Int, text: Int) {
        problemShown = true
        notes.notify(PROBLEM_ID, builder(CH_PROBLEMS).setContentTitle(getString(title)).setContentText(getString(text))
            .setStyle(Notification.BigTextStyle().bigText(getString(text)))
            .setContentIntent(openBoard(false)).setAutoCancel(true).build())
    }

    private fun clearProblem() {
        if (problemShown) notes.cancel(PROBLEM_ID)
        problemShown = false
    }
}
