package com.rabeeuaemandi.tablet

import android.Manifest
import android.annotation.SuppressLint
import android.app.Activity
import android.app.AlertDialog
import android.app.Dialog
import android.content.ActivityNotFoundException
import android.content.Intent
import android.content.pm.PackageManager
import android.graphics.Bitmap
import android.media.AudioManager
import android.net.Uri
import android.os.Build
import android.os.Bundle
import android.os.Handler
import android.os.Looper
import android.os.Message
import android.os.PowerManager
import android.os.SystemClock
import android.print.PrintAttributes
import android.print.PrintManager
import android.provider.Settings
import android.view.Gravity
import android.view.View
import android.view.ViewGroup.LayoutParams.MATCH_PARENT
import android.view.ViewGroup.LayoutParams.WRAP_CONTENT
import android.view.WindowInsets
import android.view.WindowManager
import android.webkit.CookieManager
import android.webkit.JavascriptInterface
import android.webkit.ValueCallback
import android.webkit.WebChromeClient
import android.webkit.WebResourceError
import android.webkit.WebResourceRequest
import android.webkit.WebResourceResponse
import android.webkit.WebView
import android.webkit.WebViewClient
import android.widget.Button
import android.widget.FrameLayout
import android.widget.LinearLayout
import android.widget.TextView

/** The orders board of the admin panel, full screen. The ringing is done by [OrderService]. */
class MainActivity : Activity() {
    companion object {
        const val EXTRA_ORDER = "order"
        private const val BOARD = BuildConfig.BASE_URL + "/admin/board"
        private const val STALE_MS = 10 * 60_000L
        private const val REQ_NOTIFY = 1
        private const val REQ_FILE = 2

        /**
         * Before the page's own script: no second ring from the page (the app rings), and printing goes to Android.
         * After it: the page's buttons tell the app to ring, wait or check again at once.
         */
        private const val JS_BEFORE = """
            window.AudioContext = window.webkitAudioContext = undefined;
            window.print = function () { RabeeTablet.print(); };
        """
        private const val JS_AFTER = """
            (function () {
              if (window.__rabee) return; window.__rabee = true;
              // phones: same rules as in the site's admin.css, for when the live site does not have them yet
              var PHONE = '@media (max-width:600px){.grid>*,.two>*,.content form>*{min-width:0}.grid>.card{margin-top:0}.content input,.content select,.content textarea{max-width:100%}.anav a{text-align:center}.top{position:static;gap:8px}.top h1{font-size:1.25rem;width:100%}.top .sp{display:none}.pill-btn{padding:7px 11px;font-size:.8rem}.bars{gap:3px}.bars .b{min-width:0}.bars .b:nth-child(odd) small{visibility:hidden}.bars .b em{font-size:.48rem}.bars .b small{font-size:.62rem}}';
              // on a tablet lying down the side menu shrinks to icons, so that all four columns of the board fit
              var css = document.createElement('style');
              css.textContent = '.oc .foot,.oc .acts{flex-wrap:wrap}' + PHONE +
                '@media (min-width:901px) and (max-width:1400px){.adm{grid-template-columns:72px minmax(0,1fr)}' +
                '.side{padding:14px 8px;overflow-y:auto}.side .brand{padding:0 0 12px;justify-content:center}.side .brand>span,.anav span:not(.badge){display:none}' +
                '.anav a,.anav button{justify-content:center;position:relative;padding:12px 0}.anav .badge{position:absolute;top:2px;inset-inline-start:4px;margin:0}' +
                '.content{padding:16px 14px 30px}.top{padding:12px 14px}}';
              document.head.appendChild(css);
              var s = document.querySelector('[data-sound]');
              if (s) {
                s.title = RabeeTablet.testLabel();
                s.querySelector('span').textContent = RabeeTablet.testLabel();
                s.addEventListener('click', function () { RabeeTablet.testSound(); });
              }
              var later = document.querySelector('[data-r-later]');
              if (later) later.addEventListener('click', function () {
                RabeeTablet.later(document.querySelector('[data-r-num]').textContent.replace('#', '').trim());
              }, true);
              var f = window.fetch;
              window.fetch = function (u, o) {
                var p = f.apply(this, arguments);
                if (o && o.method === 'PATCH') p.then(function (r) {
                  if (r.status === 419 || r.status === 401) location.reload(); else RabeeTablet.check();
                }, function () {});
                return p;
              };
            })();
        """
    }

    private lateinit var root: FrameLayout
    private lateinit var web: WebView
    private lateinit var failed: View
    private var ticket: Dialog? = null
    private var pickFile: ValueCallback<Array<Uri>>? = null
    private var loadFailed = false
    private var hiddenAt = 0L
    private val ui = Handler(Looper.getMainLooper())
    private val retry = Runnable { load() }

    override fun onCreate(state: Bundle?) {
        super.onCreate(state)
        volumeControlStream = AudioManager.STREAM_ALARM
        window.addFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON)
        root = FrameLayout(this).apply { setBackgroundColor(getColor(R.color.brand)) }
        web = newWebView()
        failed = failedView()
        root.addView(web, MATCH_PARENT, MATCH_PARENT)
        root.addView(failed, MATCH_PARENT, MATCH_PARENT)
        if (Build.VERSION.SDK_INT >= 30) root.setOnApplyWindowInsetsListener { v, i ->
            val b = i.getInsets(WindowInsets.Type.systemBars() or WindowInsets.Type.displayCutout() or WindowInsets.Type.ime())
            v.setPadding(b.left, b.top, b.right, b.bottom)
            WindowInsets.CONSUMED
        }
        setContentView(root)
        OrderService.start(this)
        wakeForOrder(intent)
        load()
        askNotifications()
    }

    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        setIntent(intent)
        wakeForOrder(intent)
        if (intent.getBooleanExtra(EXTRA_ORDER, false)) load()
    }

    /** An order may light up the screen and show the board over the lock screen; nothing else may. */
    private fun wakeForOrder(i: Intent?) = overLock(i?.getBooleanExtra(EXTRA_ORDER, false) == true)

    @Suppress("DEPRECATION")
    private fun overLock(on: Boolean) {
        if (Build.VERSION.SDK_INT >= 27) {
            setShowWhenLocked(on)
            setTurnScreenOn(on)
        } else {
            val f = WindowManager.LayoutParams.FLAG_SHOW_WHEN_LOCKED or WindowManager.LayoutParams.FLAG_TURN_SCREEN_ON
            if (on) window.addFlags(f) else window.clearFlags(f)
        }
    }

    override fun onStart() {
        super.onStart()
        // coming back after a while: the page's sign-in token may be old
        if (hiddenAt != 0L && SystemClock.elapsedRealtime() - hiddenAt > STALE_MS) reloadBoard()
        hiddenAt = 0L
        OrderService.onReconnected = { reloadBoard() }
        OrderService.start(this)
    }

    override fun onStop() {
        super.onStop()
        hiddenAt = SystemClock.elapsedRealtime()
        OrderService.onReconnected = null
        CookieManager.getInstance().flush()
        // the screen going dark keeps the order on top of the lock screen only while it was opened by an order
        if (getSystemService(PowerManager::class.java).isInteractive) overLock(false)
    }

    override fun onDestroy() {
        ui.removeCallbacksAndMessages(null)
        ticket?.dismiss()
        web.destroy()
        super.onDestroy()
    }

    @Deprecated("Deprecated in Java")
    override fun onBackPressed() {
        // back never closes the app: it returns to the board, then to the home screen
        if (web.canGoBack() && web.url?.startsWith(BOARD) != true) web.goBack() else moveTaskToBack(true)
    }

    private fun load() {
        ui.removeCallbacks(retry)
        loadFailed = false
        web.loadUrl(BOARD)
    }

    /** Only the board itself: a form that is being filled in on another page must not be lost. */
    private fun reloadBoard() {
        if (web.url == null || web.url?.startsWith(BOARD) == true) load()
    }

    private fun ours(u: Uri): Boolean {
        val b = Uri.parse(BuildConfig.BASE_URL)
        return u.scheme == b.scheme && u.host == b.host && u.port == b.port
    }

    @SuppressLint("SetJavaScriptEnabled", "AddJavascriptInterface")
    private fun newWebView(): WebView = WebView(this).apply {
        settings.javaScriptEnabled = true
        settings.domStorageEnabled = true
        settings.setSupportMultipleWindows(true)
        settings.javaScriptCanOpenWindowsAutomatically = true
        settings.allowFileAccess = false
        settings.allowContentAccess = false
        // only pages of the restaurant's site open in here (see shouldOverrideUrlLoading)
        addJavascriptInterface(Bridge(this), "RabeeTablet")
        webViewClient = Client()
        webChromeClient = Chrome()
    }

    private inner class Client : WebViewClient() {
        override fun shouldOverrideUrlLoading(view: WebView, req: WebResourceRequest): Boolean {
            if (ours(req.url)) return false
            outside(req.url)
            return true
        }

        override fun onPageStarted(view: WebView, url: String, icon: Bitmap?) {
            view.evaluateJavascript(JS_BEFORE, null)
        }

        override fun onPageFinished(view: WebView, url: String) {
            view.evaluateJavascript(JS_BEFORE, null)
            view.evaluateJavascript(JS_AFTER, null)
            if (view !== web) return
            CookieManager.getInstance().flush()
            if (!loadFailed) {
                this@MainActivity.failed.visibility = View.GONE
                OrderService.start(this@MainActivity) // signed in or out: check straight away
            }
        }

        override fun onReceivedError(view: WebView, req: WebResourceRequest, error: WebResourceError) {
            if (req.isForMainFrame) failed(view)
        }

        /** The site answers with an error (for example while it is being updated). */
        override fun onReceivedHttpError(view: WebView, req: WebResourceRequest, response: WebResourceResponse) {
            if (req.isForMainFrame && response.statusCode >= 500) failed(view)
        }

        private fun failed(view: WebView) {
            if (view !== web) return
            loadFailed = true
            this@MainActivity.failed.visibility = View.VISIBLE
            ui.removeCallbacks(retry)
            ui.postDelayed(retry, 10_000)
        }
    }

    /** Phone numbers, WhatsApp and maps open in their own apps. */
    private fun outside(u: Uri) {
        if (u.scheme !in setOf("http", "https", "tel", "mailto", "geo", "whatsapp")) return
        val i = if (u.scheme == "tel") Intent(Intent.ACTION_DIAL, u) else Intent(Intent.ACTION_VIEW, u)
        try { startActivity(i) } catch (e: ActivityNotFoundException) { /* no app for it on this tablet */ }
    }

    private inner class Chrome : WebChromeClient() {
        /** The receipt opens in its own window, over the board. */
        override fun onCreateWindow(view: WebView, dialog: Boolean, gesture: Boolean, result: Message): Boolean {
            ticket?.dismiss()
            val w = newWebView()
            ticket = Dialog(this@MainActivity, R.style.AppTheme).apply {
                setContentView(w)
                setOnDismissListener { w.destroy(); if (ticket === this) ticket = null }
                show()
            }
            (result.obj as WebView.WebViewTransport).webView = w
            result.sendToTarget()
            return true
        }

        override fun onCloseWindow(window: WebView) {
            if (window !== web) ticket?.dismiss()
        }

        override fun onShowFileChooser(view: WebView, cb: ValueCallback<Array<Uri>>, params: FileChooserParams): Boolean {
            pickFile?.onReceiveValue(null)
            pickFile = cb
            try {
                @Suppress("DEPRECATION") startActivityForResult(params.createIntent(), REQ_FILE)
            } catch (e: ActivityNotFoundException) {
                pickFile = null
                return false
            }
            return true
        }
    }

    @Deprecated("Deprecated in Java")
    override fun onActivityResult(request: Int, result: Int, data: Intent?) {
        if (request == REQ_FILE) {
            pickFile?.onReceiveValue(WebChromeClient.FileChooserParams.parseResult(result, data))
            pickFile = null
        }
    }

    private inner class Bridge(private val view: WebView) {
        @JavascriptInterface fun testLabel(): String = getString(R.string.test_sound)
        @JavascriptInterface fun testSound() = OrderService.start(this@MainActivity, OrderService.ACTION_TEST)
        @JavascriptInterface fun later(number: String) = OrderService.start(this@MainActivity, OrderService.ACTION_LATER, number)
        @JavascriptInterface fun check() = OrderService.start(this@MainActivity)
        @JavascriptInterface fun print() = runOnUiThread { printPage(view) }
    }

    /** Android's print window: any receipt printer with a print service on the tablet shows up there. */
    private fun printPage(view: WebView) {
        view.evaluateJavascript("(document.querySelector('.paper')||{style:{}}).offsetWidth < 260 ? 58 : 80") { mm ->
            val width = mm.toIntOrNull() ?: 80
            val paper = PrintAttributes.MediaSize("receipt$width", "$width mm", width * 1000 * 10 / 254, 11_000)
            val name = getString(R.string.receipt)
            getSystemService(PrintManager::class.java).print(
                name, view.createPrintDocumentAdapter(name),
                PrintAttributes.Builder().setMediaSize(paper).setMinMargins(PrintAttributes.Margins.NO_MARGINS).build(),
            )
        }
    }

    // ---- permissions, asked once at first start

    private fun askNotifications() {
        if (Build.VERSION.SDK_INT >= 33 && checkSelfPermission(Manifest.permission.POST_NOTIFICATIONS) != PackageManager.PERMISSION_GRANTED) {
            requestPermissions(arrayOf(Manifest.permission.POST_NOTIFICATIONS), REQ_NOTIFY)
        } else askBattery()
    }

    override fun onRequestPermissionsResult(request: Int, permissions: Array<String>, results: IntArray) {
        if (request != REQ_NOTIFY) return
        if (results.firstOrNull() == PackageManager.PERMISSION_GRANTED) {
            OrderService.start(this)
            askBattery()
        } else if (results.isNotEmpty() && Build.VERSION.SDK_INT >= 26) {
            ask(R.string.perm_notify, { askBattery() }) {
                startActivity(Intent(Settings.ACTION_APP_NOTIFICATION_SETTINGS).putExtra(Settings.EXTRA_APP_PACKAGE, packageName))
            }
        }
    }

    @SuppressLint("BatteryLife") // the app's whole job is to stay awake for orders
    private fun askBattery() {
        if (getSystemService(PowerManager::class.java).isIgnoringBatteryOptimizations(packageName)) return
        ask(R.string.perm_battery) {
            startActivity(Intent(Settings.ACTION_REQUEST_IGNORE_BATTERY_OPTIMIZATIONS, Uri.parse("package:$packageName")))
        }
    }

    private fun ask(text: Int, no: () -> Unit = {}, yes: () -> Unit) {
        AlertDialog.Builder(this).setTitle(R.string.perm_title).setMessage(text)
            .setPositiveButton(R.string.go_on) { _, _ -> try { yes() } catch (e: ActivityNotFoundException) { no() } }
            .setNegativeButton(R.string.not_now) { _, _ -> no() }
            .show()
    }

    private fun failedView(): View = LinearLayout(this).apply {
        orientation = LinearLayout.VERTICAL
        gravity = Gravity.CENTER
        setBackgroundColor(getColor(R.color.cream))
        visibility = View.GONE
        addView(TextView(context).apply {
            setText(R.string.load_failed)
            textSize = 20f
            gravity = Gravity.CENTER
            setTextColor(getColor(R.color.brand))
            setPadding(48, 0, 48, 32)
        }, WRAP_CONTENT, WRAP_CONTENT)
        addView(Button(context).apply {
            setText(R.string.retry)
            setOnClickListener { load() }
        }, WRAP_CONTENT, WRAP_CONTENT)
    }
}
