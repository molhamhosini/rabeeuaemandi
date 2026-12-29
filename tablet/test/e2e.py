"""Runs the tablet app in an emulator against a local copy of the site: sign in, get an order with the
screen off, accept it, put one off, start after a reboot, lose the connection. Used by .github/workflows/tablet-apk.yml."""
import itertools, json, os, re, signal, subprocess, sys, time, urllib.request
import websocket  # pip install websocket-client

PKG = 'com.rabeeuaemandi.tablet'
SITE = 'http://127.0.0.1:8000'
WEB = os.path.join(os.path.dirname(__file__), '../../website')
OUT = sys.argv[1]
os.makedirs(OUT, exist_ok=True)
ids = itertools.count(1)


def adb(*a):
    return subprocess.run(['adb', *a], capture_output=True, text=True, timeout=60).stdout


def sh(cmd):
    return adb('shell', cmd)


def shot(name):
    with open(f'{OUT}/{name}.png', 'wb') as f:
        f.write(subprocess.run(['adb', 'exec-out', 'screencap', '-p'], capture_output=True).stdout)


def wait(what, cond, secs=40):
    end = time.time() + secs
    while time.time() < end:
        try:
            v = cond()
        except Exception as e:
            v = None; print('  ..', type(e).__name__, e)
        if v:
            print('OK  ', what, flush=True)
            return v
        time.sleep(1)
    shot('failed')
    print(sh('dumpsys notification --noredact | grep -E "NotificationRecord|android.title=|android.text="'))
    print(adb('logcat', '-d', '-t', '300', '*:W'))
    sys.exit(f'FAILED: {what}')


def js(code, match='/admin'):
    pid = sh(f'pidof {PKG}').strip()
    adb('forward', 'tcp:9333', f'localabstract:webview_devtools_remote_{pid}')
    pages = json.load(urllib.request.urlopen('http://127.0.0.1:9333/json', timeout=10))
    page = next(p for p in pages if match in p['url'])
    ws = websocket.create_connection(page['webSocketDebuggerUrl'], timeout=15, suppress_origin=True)
    n = next(ids)
    ws.send(json.dumps({'id': n, 'method': 'Runtime.evaluate', 'params': {'expression': code, 'returnByValue': True, 'userGesture': True}}))
    while True:
        m = json.loads(ws.recv())
        if m.get('id') == n:
            ws.close()
            assert 'exceptionDetails' not in m['result'], m
            return m['result']['result'].get('value')


def notes():
    """Active notifications of the app: {id: text}"""
    out = {}
    for block in sh('dumpsys notification --noredact').split('NotificationRecord(')[1:]:
        if f'pkg={PKG}' in block[:200] and 'android.title=' in block:
            i = int(re.search(r' id=(\d+)', block).group(1))
            out.setdefault(i, ' | '.join(re.findall(r'android\.(?:title|text)=\S+ \((.*?)\)\n', block)))
    return out


def ringing():
    return any('USAGE_ALARM' in l and 'state:started' in l for l in sh('dumpsys audio').splitlines())


def order(name):
    menu = json.load(urllib.request.urlopen(SITE + '/api/v1/menu'))
    found = re.search(r'"id":(\d+)[^{}]*"[^"]*":"مندي لحم', json.dumps(menu, ensure_ascii=False, separators=(',', ':')))
    item = int(os.environ['ITEM_ID']) if 'ITEM_ID' in os.environ else int(found.group(1))
    body = {'branch_id': 1, 'customer_name': name, 'customer_phone': '0501234567', 'fulfillment': 'pickup',
            'payment_method': 'whatsapp', 'items': [{'item_id': item, 'quantity': 2}]}
    r = urllib.request.Request(SITE + '/api/v1/orders', json.dumps(body).encode(), {'Content-Type': 'application/json', 'Accept': 'application/json'})
    try:
        return json.load(urllib.request.urlopen(r))
    except urllib.error.HTTPError as e:
        sys.exit(f'order refused: {e.code} {e.read()[:500]}')


def statuses():
    return subprocess.run(['php', 'artisan', 'tinker', '--execute', 'echo App\\Models\\Order::orderBy("id")->pluck("status")->implode(",");'],
                          cwd=WEB, capture_output=True, text=True).stdout.strip().split(',')


sh(f'pm grant {PKG} android.permission.POST_NOTIFICATIONS')
sh(f'dumpsys deviceidle whitelist +{PKG}')
sh(f'am start -n {PKG}/.MainActivity')

wait('sign-in page opens', lambda: js("!!document.querySelector('[name=password]')"), 90)
wait('status says sign-in is needed', lambda: 'يلزم تسجيل الدخول' in notes().get(1, ''))
time.sleep(3); shot('1-login')
js("document.querySelector('[name=email]').value='admin@rabeeuaemandi.com';document.querySelector('[name=password]').value='tablet-test';document.querySelector('form').submit()")
wait('board opens', lambda: js("!!document.querySelector('[data-board]')"))
wait('status says connected', lambda: 'متصل' in notes().get(1, ''))
assert not ringing(), 'rings without an order'
assert js("(b=>b.scrollWidth<=b.clientWidth)(document.querySelector('.board'))"), 'a column of the board is cut off'
time.sleep(2); shot('2-board-empty')

# the same app on a phone: no page is wider than the screen
sh('wm size 1080x2340'); sh('wm density 480'); time.sleep(3)
for page in ('', '/board', '/orders'):
    js(f"location.href='{'/admin' + page}'")
    wait(f'phone: /admin{page} fits', lambda: js(f"location.pathname==='/admin{page}'&&document.readyState==='complete'&&screen.width<500&&document.documentElement.scrollWidth<=screen.width"), 20)
    time.sleep(1); shot('phone' + page.replace('/', '-'))
js("location.href='/admin/board'")
sh('wm size reset'); sh('wm density reset'); time.sleep(3)
wait('back on the tablet board', lambda: js("!!document.querySelector('[data-board]')"), 20)

# an order while the screen is off and the app is in the background
sh('input keyevent KEYCODE_HOME'); time.sleep(1); sh('input keyevent KEYCODE_SLEEP'); time.sleep(3)
assert 'mWakefulness=Awake' not in sh('dumpsys power'), 'screen should be off'
order('أحمد')
t = time.time()
wait('order notification', lambda: 'طلب جديد' in notes().get(2, ''), 25)
wait('it rings', ringing, 5)
print(f'     after {time.time() - t:.0f} s')
wait('screen turned on', lambda: 'mWakefulness=Awake' in sh('dumpsys power'), 10)
wait('order window on the board', lambda: js("document.querySelector('[data-ring]').classList.contains('open')"))
wait('buttons stay inside the order card', lambda: js("[...document.querySelectorAll('.oc')].length>0&&[...document.querySelectorAll('.oc')].every(c=>{const r=c.getBoundingClientRect();return [...c.querySelectorAll('button')].every(b=>{const q=b.getBoundingClientRect();return q.left>=r.left&&q.right<=r.right})})"), 20)
time.sleep(1); shot('3-order-rings')
js("document.querySelector('[data-r-accept]').click()")
wait('silent after accepting', lambda: not ringing() and 2 not in notes(), 15)
assert statuses() == ['preparing'], statuses()
time.sleep(2); shot('4-accepted')

# receipt
js("document.querySelector('[data-print]').click()")
wait('receipt opens Android print window', lambda: 'printspooler' in sh('dumpsys activity activities | grep -i resumed'), 20)
time.sleep(4); shot('5-print')
sh('input keyevent KEYCODE_BACK'); time.sleep(3)
if 'printspooler' in sh('dumpsys activity activities | grep -i resumed'):
    sh('input keyevent KEYCODE_BACK'); time.sleep(3)
wait('receipt window closed by itself', lambda: '/ticket' not in urllib.request.urlopen('http://127.0.0.1:9333/json').read().decode(), 10)
wait('back on the board', lambda: PKG in sh('dumpsys activity activities | grep -i resumed'), 10)

# another app is open: heads-up notification; then "later"
sh('input keyevent KEYCODE_HOME')
order('سالم')
wait('second order rings', lambda: ringing() and 2 in notes(), 25)
time.sleep(1); shot('6-notification')
sh(f'am start -n {PKG}/.MainActivity')
wait('window shows it', lambda: js("document.querySelector('[data-ring]').classList.contains('open')"))
js("document.querySelector('[data-r-later]').click()")
wait('silent after "later"', lambda: not ringing() and 2 not in notes(), 10)
time.sleep(25)
assert not ringing(), 'rang again before two minutes'
wait('rings again after two minutes', ringing, 130)

# the tablet restarts
sh(f'am force-stop {PKG}'); time.sleep(2)
assert not ringing()
adb('root'); time.sleep(3); adb('wait-for-device')
sh(f'am broadcast -a android.intent.action.BOOT_COMPLETED -f 32 -n {PKG}/.BootReceiver')
wait('rings after a restart without opening the app', lambda: ringing() and 2 in notes(), 40)

# the connection drops
os.kill(int(os.environ['SERVER_PID']), signal.SIGTERM); subprocess.run(['pkill', '-f', '127.0.0.1:8000'])
wait('status says offline', lambda: 'لا يوجد اتصال' in notes().get(1, ''), 40)
wait('offline alert', lambda: 3 in notes(), 150)
print('ALL PASSED')
